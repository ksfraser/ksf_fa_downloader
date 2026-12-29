<?php
/**
 * ksf_fa_downloader — front controller (module entry point).
 *
 * Single entry for the three module pages (targets / search / history). POSTs
 * are interpreted into actions against the services (CRUD targets, run a
 * source search, download a module, trigger an upgrade check); GETs render the
 * active view. Markup lives only in the UI layer, never here.
 *
 * Page URLs (FA extension layout):
 *   <base>/modules/ksf_fa_downloader/index.php?view=targets
 *   <base>/modules/ksf_fa_downloader/index.php?view=search
 *   <base>/modules/ksf_fa_downloader/index.php?view=history
 *
 * Security: the page is accessible to any logged-in session (SA_OPEN) and
 * mutating actions additionally require the FA_DL_MANAGE / FA_DL_DOWNLOAD
 * capabilities registered in hooks.php.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader
 * @since 1.1.0
 */

declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);
$page_security = 'SA_OPEN';

use Ksfraser\FADownloader\Bootstrap;
use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Model\DownloadRecord;
use Ksfraser\FADownloader\Model\ModuleInfo;
use Ksfraser\FADownloader\Model\ModuleName;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Util\MarkerFile;
use Ksfraser\FADownloader\Util\ClamAv;
use Ksfraser\FADownloader\UI\Messages;
use Ksfraser\FADownloader\Util\Log;
$page_security = 'SA_OPEN';
use function Ksfraser\FADownloader\Util\ksf_fa_downloader_log;

require_once __DIR__ . '/src/Ksfraser/FADownloader/Util/Log.php';

// Resolve FA webroot relative to this file (modules/ksf_fa_downloader -> modules -> webroot).
// Must be a relative path (not absolute) because FA reuses $path_to_root both for PHP includes
// and for HTML/CSS URL prefixes; an absolute path breaks CSS links.
// Override with FA_PATH_TO_ROOT env var for non-standard directory depths
// (e.g. public_html/accounting/modules -> ../../../).
$page_security = 'SA_OPEN';
$path_to_root = getenv('FA_PATH_TO_ROOT');
if (!is_string($path_to_root) || $path_to_root === '') {
    $path_to_root = '../../';
}
$path_to_root = rtrim($path_to_root, '/');
include_once($path_to_root . "/includes/session.inc");
// UI helpers (hidden/end_form/etc.) are not part of session.inc; FA pages
// include ui.inc explicitly after the session.
include_once($path_to_root . "/includes/ui.inc");

// Makes user_check_access() aware of extension security areas (FA_DL_*).
add_access_extensions();

$vendorAutoload = __DIR__ . '/vendor/autoload.php';
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
}

$boot = new Bootstrap();
$targetsView = $boot->targetsView();
$searchView = $boot->searchView();
$historyView = $boot->historyView();

$hasCap = function (string $code): bool {
    return !function_exists('user_check_access') || \user_check_access($code);
};

/**
 * Client-side pattern filter on top of what the source already matched.
 *
 * @param array<int, ModuleInfo> $modules
 * @param string                 $pattern
 * @return array<int, ModuleInfo>
 */
$filterResults = function (array $modules, string $pattern): array {
    if ($pattern === '') {
        return $modules;
    }
    $needle = strtolower($pattern);
    $filtered = [];
    foreach ($modules as $module) {
        if (strpos(strtolower($module->getName()), $needle) !== false
            || strpos(strtolower($module->getDescription()), $needle) !== false) {
            $filtered[] = $module;
        }
    }

    return $filtered;
};

$view = (string) ($_POST['view'] ?? ($_GET['view'] ?? 'targets'));
if (!in_array($view, ['targets', 'search', 'history'], true)) {
    $view = 'targets';
}

// ---------------------------------------------------------------------------
// GET-based edit/delete actions (regular links, no Ajax interception)
// ---------------------------------------------------------------------------
if ($view === 'targets' && isset($_GET['edit_id'])) {
    $editing = $boot->targets()->findById((int) $_GET['edit_id']);
    if ($editing !== null) {
        $targetsView->setEditing($editing);
    }
}

if ($view === 'targets' && isset($_GET['delete_id'])) {
    if (!$hasCap('FA_DL_MANAGE')) {
        Messages::error(_('You do not have permission to delete download targets.'));
    } else {
        try {
            $boot->targets()->delete((int) $_GET['delete_id']);
            $targetsView->refresh();
            Messages::notify(_('Download target deleted.'));
        } catch (DownloaderException $e) {
            Messages::error($e->getMessage());
        }
    }
}

// ---------------------------------------------------------------------------
// POST action handlers (notices are emitted before page() renders).
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($view === 'targets') {
        if (isset($_POST['save_target'])) {
            if (!$hasCap('FA_DL_MANAGE')) {
                Messages::error(_('You do not have permission to manage download targets.'));
            } else {
                try {
                    $target = indexParseTarget($_POST, $boot->targets());
                    if ($target->getId() > 0) {
                        $boot->targets()->update($target);
                        Messages::notify(sprintf(_('Download target "%s" updated.'), $target->getName()));
                    } else {
                        $boot->targets()->insert($target);
                        Messages::notify(sprintf(_('Download target "%s" added.'), $target->getName()));
                    }
                    $targetsView->setEditing(null);
                } catch (DownloaderException $e) {
                    Messages::error($e->getMessage());
                }
            }
        }
    }

    // --- ZIP file upload (local install) ---
    if ($view === 'targets' && isset($_POST['save_zip'])) {
        if (!$hasCap('FA_DL_MANAGE')) {
            Messages::error(_('You do not have permission to install modules.'));
        } elseif (!function_exists('zip_open')) {
            Messages::error(_('PHP ext-zip is required for ZIP uploads.'));
        } elseif (!isset($_FILES['zip_file']) || $_FILES['zip_file']['error'] !== UPLOAD_ERR_OK) {
            Messages::error(_('No valid ZIP file was uploaded.'));
        } else {
            $moduleName = trim((string) ($_POST['zip_module_name'] ?? ''));
            try {
                indexInstallZip($moduleName, $_FILES['zip_file']);
                Messages::notify(_('Module installed from ZIP.'));
            } catch (DownloaderException $e) {
                Messages::error($e->getMessage());
            }
        }
    }

    if ($view === 'search') {
        ksf_fa_downloader_log('[ksf_fa_downloader] POST data: ' . json_encode($_POST), ['source' => 'ksf_fa_downloader']);
        echo '<div style="color:red;">DEBUG: target_id=' . ($_POST['target_id'] ?? 'NOT_SET') . ' filter=' . ($_POST['filter'] ?? 'NOT_SET') . ' url=' . ($_POST['url'] ?? 'NOT_SET') . ' keys=' . implode(',', array_keys($_POST)) . '</div>';
        $targetId = (int) ($_POST['target_id'] ?? $_GET['target_id'] ?? 0);
        $filter = trim((string) ($_POST['filter'] ?? $_GET['filter'] ?? ''));
        $url = trim((string) ($_POST['url'] ?? $_GET['url'] ?? ''));

        ksf_fa_downloader_log('[ksf_fa_downloader] Search POST: target_id=' . $targetId . ' filter=' . $filter . ' url=' . $url . ' post_keys=' . implode(',', array_keys($_POST)), ['source' => 'ksf_fa_downloader']);

        $searchView->setTargetId($targetId);
        $searchView->setFilter($filter);

        indexHydrateSearch($searchView, $_SESSION['ksf_fa_download_search'] ?? null, $targetId);

        $isSearchRequest = isset($_POST['search']) || array_key_exists('target_id', $_POST);
        if ($isSearchRequest) {
            if (!$hasCap('FA_DL_DOWNLOAD')) {
                Messages::error(_('You do not have permission to search/download modules.'));
            } else {
                $target = $searchView->searchTarget();
                if ($target === null) {
                    Messages::error(_('Select an enabled download target.'));
                } else {
                    try {
                        $source = $boot->sourceFactory()->create($target);
                        $results = $filterResults($source->search(), $filter);
                        $_SESSION['ksf_fa_download_search'] = [
                            'target_id' => $target->getId(),
                            'modules' => indexEncodeResults($results),
                        ];
                        $searchView->setResults($results);
                    } catch (DownloaderException $e) {
                        Messages::error($e->getMessage());
                    }
                }
            }
        }

        $downloadModule = $searchView->postedDownload($_POST);
        if ($downloadModule !== null) {
            if (!$hasCap('FA_DL_DOWNLOAD')) {
                Messages::error(_('You do not have permission to download modules.'));
            } else {
                $target = $searchView->searchTarget();
                if ($target === null) {
                    Messages::error(_('The download target is missing or disabled.'));
                } else {
                    $transportMode = $searchView->postedTransportMode($_POST);

                    // Read the user-selected ref from the per-module dropdown.
                    // Dropdown value format is "ref_type|ref_value".
                    $moduleName = $downloadModule->getName();
                    $postedRef = (string) ($_POST['ref_' . $moduleName] ?? '');
                    $refType = '';
                    $refValue = '';
                    if ($postedRef !== '' && strpos($postedRef, '|') !== false) {
                        $parts = explode('|', $postedRef, 2);
                        $refType = $parts[0];
                        $refValue = $parts[1];
                    }

                    try {
                        $boot->downloader()->download(
                            $target,
                            $downloadModule,
                            $refType,
                            $refValue,
                            $transportMode,
                            true
                        );
                        $already = $boot->scanner()->isInstalled($moduleName);
                        Messages::notify(sprintf(
                            _('Module "%s" %s.'),
                            $downloadModule->getName(),
                            $already ? _('upgraded') : _('downloaded')
                        ));
                    } catch (DownloaderException $e) {
                        Messages::error($e->getMessage());
                    }
                }
            }
        }
    }

    if ($view === 'history' && $historyView->postedCheck($_POST)) {
        if (!$hasCap('FA_DL_VIEW')) {
            Messages::error(_('You do not have permission to check for upgrades.'));
        } else {
            try {
                $historyView->setUpgradeResults($boot->upgrades()->checkAll());
            } catch (DownloaderException $e) {
                Messages::error($e->getMessage());
            }
        }
    }
}

// ---------------------------------------------------------------------------
// Render
// ---------------------------------------------------------------------------
page(_('FA Module Downloader'), false, false, '', '');

switch ($view) {
    case 'search':
        $searchView->render();
        break;
    case 'history':
        $historyView->render();
        break;
    default:
        $targetsView->render();
        break;
}

end_page();

/**
 * @param array<string, mixed>                    $post
 * @param \Ksfraser\FADownloader\Repository\TargetRepository $targets
 * @return SearchTarget
 * @throws DownloaderException On invalid input.
 */
function indexParseTarget(array $post, $targets): SearchTarget
{
    $id = (int) ($post['target_id'] ?? 0);
    $name = trim((string) ($post['name'] ?? ''));
    $sourceType = (string) ($post['source_type'] ?? 'github_user');
    $baseUrl = trim((string) ($post['base_url'] ?? ''));
    $searchPattern = trim((string) ($post['search_pattern'] ?? ''));
    $authType = (string) ($post['auth_type'] ?? 'none');
    $authValue = trim((string) ($post['auth_value'] ?? ''));
    $enabled = isset($post['enabled']);

    if ($name === '') {
        throw new DownloaderException(_('A target name is required.'));
    }
    if (!in_array($sourceType, SearchTarget::SOURCE_TYPES, true)) {
        throw new DownloaderException(_('The chosen source type is not supported.'));
    }
    if (!in_array($authType, SearchTarget::AUTH_TYPES, true)) {
        throw new DownloaderException(_('The chosen auth type is not supported.'));
    }
    if ($authType === 'none') {
        $authValue = '';
    }

    // Masked token placeholder on edit: keep the stored value.
    if ($id > 0 && $authValue === '********' && $authType !== 'none') {
        $existing = $targets->findById($id);
        if ($existing !== null) {
            $authValue = $existing->getAuthValue();
        }
    }

    return new SearchTarget($id, $name, $sourceType, $baseUrl, $searchPattern, $authType, $authValue, $enabled);
}

/**
 * Rebuild the search view results from the session cache (same target).
 *
 * @param \Ksfraser\FADownloader\UI\SearchView   $searchView
 * @param array<string, mixed>|null              $cached
 * @param int                                    $targetId
 * @return void
 */
function indexHydrateSearch($searchView, ?array $cached, int $targetId): void
{
    if ($cached === null || !is_array($cached)) {
        return;
    }
    if ((int) ($cached['target_id'] ?? 0) !== $targetId || !isset($cached['modules']) || !is_array($cached['modules'])) {
        return;
    }
    $modules = [];
    foreach ($cached['modules'] as $entry) {
        $module = ModuleInfo::fromArray($entry);
        if ($module !== null) {
            $modules[] = $module;
        }
    }
    $searchView->setResults($modules);
}

/**
 * @param array<int, ModuleInfo> $results
 * @return array<int, array<string, string>>
 */
function indexEncodeResults(array $results): array
{
    $encoded = [];
    foreach ($results as $module) {
        $encoded[] = $module->toArray();
    }

    return $encoded;
}

/**
 * Install a module from an uploaded ZIP file.
 *
 * Extracts to temp dir, determines module name, moves into modules/,
 * writes the provenance marker and records history.
 *
 * @param string $moduleName
 * @param array  $file $_FILES entry for the ZIP
 * @return void
 * @throws DownloaderException On any upload/extraction failure.
 */
function indexInstallZip(string $moduleName, array $file): void
{
    global $path_to_root;

    $modulesDir = dirname(__DIR__, 1); // modules/

    $zipPath = $file['tmp_name'] ?? '';
    if ($zipPath === '' || !is_file($zipPath)) {
        throw new DownloaderException(_('Uploaded ZIP file is missing.'));
    }

    $zip = new \ZipArchive();
    $open = $zip->open($zipPath);
    if ($open !== true) {
        throw new DownloaderException(_('Failed to open uploaded ZIP archive.'));
    }

    $extract = sys_get_temp_dir() . '/ksf_zip_' . bin2hex(random_bytes(6));
    if (!mkdir($extract, 0775, true)) {
        $zip->close();
        throw new DownloaderException(_('Cannot create temporary extraction directory.'));
    }

    try {
        $zip->extractTo($extract);
        $zip->close();

        // Optional ClamAV antivirus scan of the extracted contents before
        // anything is moved into the live modules directory. Skipped entirely
        // when clamscan is not installed — uploads are not blocked by a
        // missing scanner.
        $scan = \Ksfraser\FADownloader\Util\ClamAv::scan($extract);
        if ($scan['infected']) {
            $threats = implode('; ', $scan['threats']);
            throw new DownloaderException(
                _('Uploaded ZIP failed antivirus scan: ') . $threats
            );
        }

        // Determine module name: use POSTed name, else top-level dir in ZIP.
        if ($moduleName === '') {
            $entries = scandir($extract);
            $topDirs = [];
            foreach ($entries as $e) {
                if ($e !== '.' && $e !== '..' && is_dir($extract . '/' . $e)) {
                    $topDirs[] = $e;
                }
            }
            if (count($topDirs) === 1) {
                $moduleName = $topDirs[0];
            } else {
                // Fall back to ZIP filename without extension.
                $moduleName = pathinfo($file['name'] ?? 'module', PATHINFO_FILENAME);
            }
        }

        $moduleName = ModuleName::sanitize($moduleName);
        if ($moduleName === '') {
            throw new DownloaderException(_('Invalid module name.'));
        }

        $finalDir = $modulesDir . '/' . $moduleName;
        if (is_dir($finalDir)) {
            throw new DownloaderException(
                _('Module directory "%s" already exists.', [$moduleName])
            );
        }

        // Move extracted contents into finalDir (strip single wrapper dir).
        $entries = scandir($extract);
        if (count($entries) === 2 && isset($entries[1]) && is_dir($extract . '/' . $entries[1])) {
            $src = $extract . '/' . $entries[1];
        } else {
            $src = $extract;
        }
        if (!is_dir($finalDir)) {
            mkdir($finalDir, 0775, true);
        }
        foreach (scandir($src) as $e) {
            if ($e === '.' || $e === '..') {
                continue;
            }
            rename($src . '/' . $e, $finalDir . '/' . $e);
        }

        // Write provenance marker.
        MarkerFile::write($finalDir, [
            'module_name' => $moduleName,
            'source_type' => 'local_zip',
            'source_url' => $file['name'] ?? '',
            'source_target' => 'local_upload',
            'ref_type' => '',
            'ref_value' => '',
            'transport_mode' => 'files',
            'downloaded_at' => date('c'),
        ]);

        // Record history (boot not available here; use direct DB via Bootstrap).
        $boot = new Bootstrap();
        $boot->downloads()->record([
            'target_id' => 0,
            'module_name' => $moduleName,
            'source_url' => $file['name'] ?? '',
            'ref_type' => '',
            'ref_value' => '',
            'extraction_path' => $finalDir,
            'status' => DownloadRecord::STATUS_DOWNLOADED,
            'downloaded_at' => date('Y-m-d H:i:s'),
            'last_error' => '',
        ]);
    } finally {
        if (is_dir($extract)) {
            array_map('unlink', glob($extract . '/*.*'));
            @rmdir($extract);
        }
        @unlink($zipPath);
    }
}
