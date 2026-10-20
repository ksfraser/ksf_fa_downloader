<?php
/**
 * UpgradeCheckService — version/ref freshness across configured sources.
 *
 * The engine behind the cross-module `upgrade_module` hook and the cron/CLI
 * check. For each module it compares what is currently deployed (marker ref,
 * falling back to the latest ksf_downloader_downloads row) against the freshest ref the
 * configured sources advertise for that module.
 *
 * Semantics (v1.1): "latest" is the default branch advertised by the source.
 * Comparing branch names (e.g. master vs main) is deliberate and documented —
 * a true SHA/version comparison can be layered on later without changing the
 * result shape.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Service
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Service;

use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Repository\DownloadRepository;
use Ksfraser\FADownloader\Repository\TargetRepository;
use Ksfraser\FADownloader\Source\SourceFactory;

class UpgradeCheckService
{
    /** @var ModuleScanner */
    private $scanner;

    /** @var DownloadRepository */
    private $downloads;

    /** @var TargetRepository */
    private $targets;

    /** @var SourceFactory */
    private $sources;

    /** @var array<string, array<string, string>>|null name => refreshed ref */
    private $index;

    /**
     * @param ModuleScanner      $scanner
     * @param DownloadRepository $downloads
     * @param TargetRepository   $targets
     * @param SourceFactory      $sources
     */
    public function __construct(
        ModuleScanner $scanner,
        DownloadRepository $downloads,
        TargetRepository $targets,
        SourceFactory $sources
    ) {
        $this->scanner = $scanner;
        $this->downloads = $downloads;
        $this->targets = $targets;
        $this->sources = $sources;
        $this->index = null;
    }

    /**
     * Check a single module.
     *
     * @param string $moduleName
     * @return array<string, mixed>
     */
    public function check(string $moduleName): array
    {
        $status = (new StatusService($this->scanner, $this->downloads))->statusFor($moduleName);
        $latest = $this->latestIndex()[$moduleName] ?? null;

        $checkable = $latest !== null && $latest['ref_type'] !== '';
        $installedRef = $status['installed_ref_value'];

        if (!$checkable) {
            return $this->result($status, null, $latest, 'not_checkable');
        }
        if ($installedRef === '' || $status['installed_ref_type'] === '') {
            return $this->result($status, null, $latest, 'installed_ref_unknown');
        }

        return $this->result(
            $status,
            strcasecmp((string) $installedRef, $latest['ref_value']) !== 0,
            $latest,
            'ok'
        );
    }

    /**
     * Check every installed/tracked module.
     *
     * @return array<int, array<string, mixed>>
     */
    public function checkAll(): array
    {
        $names = array_unique(array_merge(
            $this->scanner->installedNames(),
            $this->downloads->distinctModuleNames()
        ));
        sort($names, SORT_STRING);

        $results = [];
        foreach ($names as $name) {
            try {
                $results[] = $this->check($name);
            } catch (DownloaderException $e) {
                $results[] = $this->result(
                    [
                        'module_name' => $name,
                        'installed' => $this->scanner->isInstalled($name),
                        'installed_ref_type' => '',
                        'installed_ref_value' => '',
                        'source_url' => '',
                        'downloaded_at' => '',
                        'last_status' => '',
                        'last_error' => $e->getMessage(),
                    ],
                    null,
                    null,
                    'error'
                );
            }
        }

        return $results;
    }

    /**
     * Fresh ref of the newest module version across all enabled targets
     * (name => ref_type/ref_value/source_type/source_url), cached per request.
     *
     * @return array<string, array<string, string>>
     */
    public function latestIndex(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }
        $this->index = [];

        foreach ($this->targets->findAll() as $target) {
            if (!$target->isEnabled()) {
                continue;
            }
            try {
                $source = $this->sources->create($target);
                foreach ($source->search() as $module) {
                    $this->index[$module->getName()] = [
                        'ref_type' => $module->getRefType(),
                        'ref_value' => $module->getRefValue(),
                        'source_type' => $target->getSourceType(),
                        'source_url' => $module->getSourceUrl(),
                    ];
                }
            } catch (DownloaderException $e) {
                // Target unreachable during a bulk check: skip, never abort.
                continue;
            }
        }

        return $this->index;
    }

    /**
     * Assemble the standard per-module result shape.
     *
     * @param array<string, mixed>                        $status
     * @param bool|null                                   $upgradeAvailable
     * @param array<string, string>|null                  $latest
     * @param string                                      $state ok|not_checkable|installed_ref_unknown|error
     * @return array<string, mixed>
     */
    private function result(array $status, ?bool $upgradeAvailable, ?array $latest, string $state): array
    {
        return [
            'module_name' => (string) ($status['module_name'] ?? ''),
            'installed' => (bool) ($status['installed'] ?? false),
            'installed_ref_type' => (string) ($status['installed_ref_type'] ?? ''),
            'installed_ref_value' => (string) ($status['installed_ref_value'] ?? ''),
            'latest_ref_type' => $latest !== null ? $latest['ref_type'] : '',
            'latest_ref_value' => $latest !== null ? $latest['ref_value'] : '',
            'source_url' => (string) ($status['source_url'] ?? ''),
            'source_type' => $latest !== null ? $latest['source_type'] : '',
            'upgrade_available' => $upgradeAvailable,
            'state' => $state,
            'last_error' => (string) ($status['last_error'] ?? ''),
        ];
    }
}