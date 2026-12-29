<?php
/**
 * ModuleDownloader — performs the actual download+extract into modules/.
 *
 * Pipeline (FR-DL-001..003, FR-REF-001):
 *   1. validate module name + requested ref,
 *   2. pick transport — zip archive snapshot when available, else shallow
 *      `git clone` / commit fetch. Never downloads the full history unless
 *      the caller explicitly opts in (development-only checkout),
 *   3. extract to a temp dir, strip the wrapper directory (GitHub `{repo}-{branch}`),
 *   4. move contents into <modules_dir>/<module_name>,
 *   5. write the `.ksf_fa_downloader.json` provenance marker,
 *   6. append a ksf_downloader_downloads history row (downloaded|failed).
 *
 * On any failure a 'failed' history row is recorded and the exception is
 * rethrown so the UI layer can present/record the outcome.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Service
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Service;

use Ksfraser\FADownloader\Contract\HttpClientInterface;
use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Model\DownloadRecord;
use Ksfraser\FADownloader\Model\ModuleInfo;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Repository\DownloadRepository;
use Ksfraser\FADownloader\Source\SourceFactory;
use Ksfraser\FADownloader\Util\Git;
use Ksfraser\FADownloader\Util\Log;
use Ksfraser\FADownloader\Util\MarkerFile;
use Ksfraser\FADownloader\Util\ModuleName;
use Ksfraser\FADownloader\Util\Refs;

require_once __DIR__ . '/../Util/Log.php';

class ModuleDownloader
{
    /** @var HttpClientInterface */
    private $httpClient;

    /** @var ModuleScanner */
    private $scanner;

    /** @var DownloadRepository */
    private $downloads;

    /** @var SourceFactory */
    private $sources;

    /**
     * @param HttpClientInterface $httpClient
     * @param ModuleScanner       $scanner
     * @param DownloadRepository  $downloads
     * @param SourceFactory       $sources
     */
    public function __construct(
        HttpClientInterface $httpClient,
        ModuleScanner $scanner,
        DownloadRepository $downloads,
        SourceFactory $sources
    ) {
        $this->httpClient = $httpClient;
        $this->scanner = $scanner;
        $this->downloads = $downloads;
        $this->sources = $sources;
    }

    /**
     * Download a module into the FA modules directory and record history.
     *
     * @param SearchTarget $target
     * @param ModuleInfo   $module
     * @param string       $refType       Override ref type ('', default from module)
     * @param string       $refValue      Override ref value
     * @param string|bool  $transportMode 'files' (ZIP snapshot), 'shallow' (git --depth 1), 'full' (git clone)
     * @param bool         $overwrite     When true, remove existing directory first (upgrade)
     * @return DownloadRecord
     *
     * @throws DownloaderException On any download/extraction failure.
     */
    public function download(
        SearchTarget $target,
        ModuleInfo $module,
        string $refType = '',
        string $refValue = '',
        $transportMode = 'files',
        bool $overwrite = false
    ): DownloadRecord {
        if (is_bool($transportMode)) {
            $transportMode = $transportMode ? 'full' : 'files';
        }
        $transportMode = (string)$transportMode;
        $name = ModuleName::sanitize($module->getName());

        if ($refType === '') {
            $refType = $module->getRefType();
            $refValue = $module->getRefValue();
        }
        Refs::validate($refType, $refValue);

        if (!in_array($transportMode, ['files', 'shallow', 'full'], true)) {
            throw new DownloaderException(
                'Invalid transport mode "' . $transportMode . '". Expected files|shallow|full.'
            );
        }

        $backupPath = null;
        if ($this->scanner->directoryExists($name)) {
            if (!$overwrite) {
                throw new DownloaderException(
                    'Module directory "' . $name . '" already exists in '
                    . $this->scanner->modulesDir() . '.'
                );
            }
            $backupPath = $this->backupDirectory($this->scanner->moduleDir($name));
            $this->removeRecursive($this->scanner->moduleDir($name));
        }

        $tmpDir = $this->makeTempDir();
        $finalDir = $this->scanner->moduleDir($name);
        $error = '';
        error_log('[ksf_fa_downloader] DEBUG: download() module=' . $module->getName() . ' source_url=' . $module->getSourceUrl() . ' finalDir=' . $finalDir);

        // Create the module directory up front so extractInto() can fill it.
        // PHP needs write permission to the modules directory for this to work.
        if (!is_dir($finalDir)) {
            if (!mkdir($finalDir, 0775, true)) {
                $err = error_get_last();
                $msg = $err['message'] ?? 'unknown error';
                if (function_exists('posix_strerror') && isset($err['code'])) {
                    $msg .= ' (' . posix_strerror($err['code']) . ')';
                }
                throw new DownloaderException(
                    'Cannot create module directory "' . $finalDir . '": '
                    . $msg
                    . '. PHP user: ' . (function_exists('posix_geteuid') ? posix_geteuid() : 'unknown')
                    . '. Ensure the modules directory is writable by the PHP process.'
                );
            }
        }

        try {
            $this->extractInto($target, $module, $refType, $refValue, $tmpDir, $finalDir, $transportMode);

            \Ksfraser\FADownloader\Util\ksf_fa_downloader_log('[ksf_fa_downloader] extractInto done. finalDir=' . $finalDir . ' is_dir=' . (is_dir($finalDir) ? 'yes' : 'no') . ' tmpDir=' . $tmpDir . ' tmp_exists=' . (is_dir($tmpDir) ? 'yes' : 'no'), ['source' => 'ksf_fa_downloader']);

            MarkerFile::write($finalDir, [
                'module_name' => $name,
                'source_type' => $target->getSourceType(),
                'source_url' => $module->getSourceUrl(),
                'source_target' => $target->getName(),
                'ref_type' => $refType,
                'ref_value' => $refValue,
                'transport_mode' => $transportMode,
                'downloaded_at' => date('c'),
            ]);
        } catch (DownloaderException $e) {
            // Restore the previous version from backup on upgrade failure.
            if ($backupPath !== null && is_file($backupPath)) {
                $this->restoreDirectory($backupPath, $finalDir);
            }
            $this->recordFailure($target, $module, $e->getMessage());
            throw $e;
        } finally {
            $this->removeTemp($tmpDir);
            // Remove the backup now that the upgrade succeeded.
            if ($backupPath !== null && is_file($backupPath)) {
                @unlink($backupPath);
            }
        }

        return $this->downloads->record([
            'target_id' => $target->getId(),
            'module_name' => $name,
            'source_url' => $module->getSourceUrl(),
            'ref_type' => $refType,
            'ref_value' => $refValue,
            'extraction_path' => $finalDir,
            'status' => DownloadRecord::STATUS_DOWNLOADED,
            'downloaded_at' => date('Y-m-d H:i:s'),
            'last_error' => '',
        ]);
    }

    /**
     * Record a failed download attempt (called by the controller/action layer).
     *
     * @param SearchTarget $target
     * @param ModuleInfo   $module
     * @param string       $error
     * @return DownloadRecord
     */
    public function recordFailure(SearchTarget $target, ModuleInfo $module, string $error): DownloadRecord
    {
        return $this->downloads->record([
            'target_id' => $target->getId(),
            'module_name' => $module->getName(),
            'source_url' => $module->getSourceUrl(),
            'ref_type' => $module->getRefType(),
            'ref_value' => $module->getRefValue(),
            'extraction_path' => '',
            'status' => DownloadRecord::STATUS_FAILED,
            'downloaded_at' => date('Y-m-d H:i:s'),
            'last_error' => function_exists('mb_substr') ? mb_substr($error, 0, 500) : substr($error, 0, 500),
        ]);
    }

    /**
     * Resolve the transport and fill $finalDir with the module contents.
     *
     * @param SearchTarget $target
     * @param ModuleInfo   $module
     * @param string       $refType
     * @param string       $refValue
     * @param string       $tmpDir
     * @param string       $finalDir
     * @param string       $transportMode 'files' (ZIP snapshot), 'shallow' (git --depth 1), 'full' (git clone)
     * @return void
     */
    private function extractInto(
        SearchTarget $target,
        ModuleInfo $module,
        string $refType,
        string $refValue,
        string $tmpDir,
        string $finalDir,
        string $transportMode
    ): void {
        \Ksfraser\FADownloader\Util\ksf_fa_downloader_log('[ksf_fa_downloader] extractInto: module=' . $module->getName() . ' source_type=' . $target->getSourceType() . ' source_url=' . $module->getSourceUrl() . ' transportMode=' . $transportMode . ' finalDir=' . $finalDir, ['source' => 'ksf_fa_downloader']);

        if ($transportMode === 'shallow' || $transportMode === 'full') {
            \Ksfraser\FADownloader\Util\ksf_fa_downloader_log('[ksf_fa_downloader] extractInto: using cloneInto with transportMode=' . $transportMode, ['source' => 'ksf_fa_downloader']);
            $this->cloneInto($module, $refType, $refValue, $tmpDir, $finalDir, $transportMode);

            return;
        }
        // 'files' mode: try ZIP snapshot first, fall back to shallow clone if no zip transport.
        $source = $this->sources->create($target);
        $zipUrl = $source->downloadUrl($module->getName(), $refType, $refValue);

        \Ksfraser\FADownloader\Util\ksf_fa_downloader_log('[ksf_fa_downloader] extractInto: zipUrl=' . $zipUrl, ['source' => 'ksf_fa_downloader']);

        if ($zipUrl !== '') {
            \Ksfraser\FADownloader\Util\ksf_fa_downloader_log('[ksf_fa_downloader] extractInto: extracting zip to ' . $finalDir, ['source' => 'ksf_fa_downloader']);
            $this->extractZip($zipUrl, $module->getName(), $tmpDir, $finalDir);

            return;
        }

        \Ksfraser\FADownloader\Util\ksf_fa_downloader_log('[ksf_fa_downloader] extractInto: no zip URL, falling back to shallow clone', ['source' => 'ksf_fa_downloader']);
        $this->cloneInto($module, $refType, $refValue, $tmpDir, $finalDir, 'shallow');
    }

    /**
     * git-clone transport: 'shallow' (--depth 1) or 'full' (no depth limit).
     *
     * @param ModuleInfo $module
     * @param string     $refType
     * @param string     $refValue
     * @param string     $tmpDir
     * @param string     $finalDir
     * @param string     $transportMode 'shallow' or 'full'
     * @return void
     */
    private function cloneInto(
        ModuleInfo $module,
        string $refType,
        string $refValue,
        string $tmpDir,
        string $finalDir,
        string $transportMode
    ): void {
        $repoUrl = $module->getSourceUrl();
        if ($repoUrl === '') {
            throw new DownloaderException(
                'Module "' . $module->getName() . '" has neither a zip URL nor a git URL.'
            );
        }
        $fullHistory = $transportMode === 'full';
        Git::cloneRef($repoUrl, $refType, $refValue, $tmpDir . '/repo', $fullHistory);
        if (!is_dir($finalDir)) {
            mkdir($finalDir, 0775, true);
        }
        $this->moveDirectoryContents($tmpDir . '/repo', $finalDir);
    }

    /**
     * @param string $url
     * @param string $moduleName
     * @param string $tmpDir
     * @param string $finalDir
     * @return void
     */
    private function extractZip(string $url, string $moduleName, string $tmpDir, string $finalDir): void
    {
        $zipFile = $tmpDir . '/archive.zip';
        $auth = $this->noAuthHeaders();
        $this->httpClient->download($url, $zipFile, $auth);

        $extract = $tmpDir . '/extract';
        if (!is_dir($extract)) {
            mkdir($extract, 0775, true);
        }
        $zip = new \ZipArchive();
        $open = $zip->open($zipFile);
        if ($open !== true) {
            throw new DownloaderException('Failed to open downloaded archive for ' . $moduleName . '.');
        }
        $zip->extractTo($extract);
        $zip->close();

        if (!is_dir($finalDir)) {
            mkdir($finalDir, 0775, true);
        }
        $this->stageExtracted($extract, $finalDir);
    }

    /**
     * Move a GitHub-style `{repo}-{branch}` wrapper dir, or bare files, into finalDir.
     *
     * @param string $extractDir
     * @param string $finalDir
     * @return void
     */
    private function stageExtracted(string $extractDir, string $finalDir): void
    {
        $entries = $this->topLevelEntries($extractDir);
        if (count($entries) === 1 && is_dir($extractDir . '/' . $entries[0])) {
            $this->moveDirectoryContents($extractDir . '/' . $entries[0], $finalDir);

            return;
        }
        $this->moveDirectoryContents($extractDir, $finalDir);
    }

    /**
     * @param string $dir
     * @return array<int, string> non-dot names
     */
    private function topLevelEntries(string $dir): array
    {
        $entries = scandir($dir);
        if ($entries === false) {
            return [];
        }
        $names = [];
        foreach ($entries as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $names[] = $entry;
            }
        }

        return $names;
    }

    /**
     * Move every entry of $src into $dst (mkdir first).
     *
     * @param string $src
     * @param string $dst
     * @return void
     */
    private function moveDirectoryContents(string $src, string $dst): void
    {
        if (!is_dir($dst)) {
            mkdir($dst, 0775, true);
        }
        foreach ($this->topLevelEntries($src) as $entry) {
            $from = $src . '/' . $entry;
            $to = $dst . '/' . $entry;
            if (!@rename($from, $to)) {
                $this->copyRecursive($from, $to);
                $this->removeRecursive($from);
            }
        }
    }

    /**
     * @param string $src
     * @param string $dst
     * @return void
     */
    private function copyRecursive(string $src, string $dst): void
    {
        if (is_dir($src)) {
            if (!is_dir($dst)) {
                mkdir($dst, 0775, true);
            }
            foreach ($this->topLevelEntries($src) as $entry) {
                $this->copyRecursive($src . '/' . $entry, $dst . '/' . $entry);
            }

            return;
        }
        copy($src, $dst);
    }

    /**
     * @param string $dir
     * @return void
     */
    private function removeRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            @unlink($dir);

            return;
        }
        foreach ($this->topLevelEntries($dir) as $entry) {
            $this->removeRecursive($dir . '/' . $entry);
        }
        @rmdir($dir);
    }

    /**
     * Create a tar.gz backup of a directory before an in-place upgrade.
     *
     * @param string $dir Directory to back up
     * @return string Path to the backup archive
     * @throws DownloaderException When the backup cannot be created.
     */
    private function backupDirectory(string $dir): string
    {
        $backup = rtrim(sys_get_temp_dir(), '/') . '/ksf_dl_backup_' . bin2hex(random_bytes(6)) . '.tar.gz';
        $command = 'tar czf ' . escapeshellarg($backup)
            . ' -C ' . escapeshellarg(dirname($dir))
            . ' ' . escapeshellarg(basename($dir));
        exec($command, $output, $returnVar);
        if ($returnVar !== 0 || !is_file($backup)) {
            throw new DownloaderException(
                'Failed to back up directory "' . $dir . '" before upgrade.'
            );
        }

        return $backup;
    }

    /**
     * Restore a directory from a tar.gz backup after a failed upgrade.
     *
     * @param string $backup Path to the backup archive
     * @param string $dir    Target directory to restore into
     * @return void
     * @throws DownloaderException When the restore cannot be performed.
     */
    private function restoreDirectory(string $backup, string $dir): void
    {
        $parent = dirname($dir);
        if (!is_dir($parent)) {
            mkdir($parent, 0775, true);
        }
        $command = 'tar xzf ' . escapeshellarg($backup) . ' -C ' . escapeshellarg($parent);
        exec($command, $output, $returnVar);
        if ($returnVar !== 0) {
            throw new DownloaderException(
                'Failed to restore directory "' . $dir . '" from backup.'
            );
        }
    }

    /**
     * @return string Unique temp directory
     */
    private function makeTempDir(): string
    {
        $dir = rtrim(sys_get_temp_dir(), '/') . '/ksf_dl_' . bin2hex(random_bytes(6));
        if (!mkdir($dir, 0775, true)) {
            throw new DownloaderException('Cannot create temp directory ' . $dir . '.');
        }

        return $dir;
    }

    /**
     * @param string $dir
     * @return void
     */
    private function removeTemp(string $dir): void
    {
        if (is_dir($dir)) {
            $this->removeRecursive($dir);
        }
    }

    /**
     * Zip downloads via codeload need no auth; auth headers would leak the token.
     *
     * @return array<int, string>
     */
    private function noAuthHeaders(): array
    {
        return [];
    }
}