<?php
/**
 * StatusService — union view of download history + installed modules on disk.
 *
 * Feeds the History UI and the UpgradeCheckService: for every module we know
 * (downloaded in ksf_downloader_downloads and/or sitting in the modules directory) the
 * service reports whether it is installed, what ref it is pinned at, and the
 * last outcome recorded in history (FR-STAT-001).
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Service
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Service;

use Ksfraser\FADownloader\Repository\DownloadRepository;

class StatusService
{
    /** @var ModuleScanner */
    private $scanner;

    /** @var DownloadRepository */
    private $downloads;

    /**
     * @param ModuleScanner      $scanner
     * @param DownloadRepository $downloads
     */
    public function __construct(ModuleScanner $scanner, DownloadRepository $downloads)
    {
        $this->scanner = $scanner;
        $this->downloads = $downloads;
    }

    /**
     * @return array<int, array<string, mixed>> One entry per known module.
     */
    public function summary(): array
    {
        $names = array_unique(array_merge(
            $this->scanner->installedNames(),
            $this->downloads->distinctModuleNames()
        ));
        sort($names, SORT_STRING);

        $summary = [];
        foreach ($names as $name) {
            $summary[] = $this->statusFor($name);
        }

        return $summary;
    }

    /**
     * @param string $moduleName
     * @return array<string, mixed>
     */
    public function statusFor(string $moduleName): array
    {
        $installed = $this->scanner->isInstalled($moduleName);
        $marker = $this->scanner->readMarker($moduleName);
        $latest = $this->downloads->latestByModule($moduleName);

        $installedRefType = $marker['ref_type'] ?? '';
        $installedRefValue = $marker['ref_value'] ?? '';
        if ($installedRefType === '' && $latest !== null) {
            $installedRefType = $latest->getRefType();
            $installedRefValue = $latest->getRefValue();
        }

        $sourceUrl = '';
        if (isset($marker['source_url']) && $marker['source_url'] !== '') {
            $sourceUrl = (string) $marker['source_url'];
        } elseif ($latest !== null) {
            $sourceUrl = $latest->getSourceUrl();
        }

        return [
            'module_name' => $moduleName,
            'installed' => $installed,
            'installed_ref_type' => $installedRefType,
            'installed_ref_value' => $installedRefValue,
            'source_url' => $sourceUrl,
            'downloaded_at' => $latest !== null ? $latest->getDownloadedAt() : '',
            'last_status' => $latest !== null ? $latest->getStatus() : '',
            'last_error' => $latest !== null ? $latest->getLastError() : '',
        ];
    }
}