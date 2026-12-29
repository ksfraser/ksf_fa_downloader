<?php
/**
 * ZipDirSource — flat directory of pre-built zip archives (FR-TGT-004).
 *
 * The target's base_url is an http(s) directory that serves one zip per
 * module, named `<module name>.zip`. There is no discovery endpoint, so the
 * target's search_pattern carries the exact module name(s), comma- or
 * whitespace-separated. No ref semantics exist for flat files: latestRef()
 * is empty and the upgrade checker degrades to its not-checkable state.
 *
 * No HTTP calls are made at construction or search time; the archive is
 * fetched by the downloader through downloadUrl().
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Source
 * @since 1.2.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Source;

use Ksfraser\FADownloader\Contract\AuthStrategyInterface;
use Ksfraser\FADownloader\Contract\HttpClientInterface;
use Ksfraser\FADownloader\Contract\SourceInterface;
use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Model\ModuleInfo;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Util\ModuleName;

class ZipDirSource implements SourceInterface
{
    /** @var SearchTarget */
    private $target;

    /** @var string base_url normalised to end with exactly one slash */
    private $baseDir;

    /** @var array<string, string> module name => zip URL */
    private $archives;

    /**
     * @param SearchTarget          $target
     * @param HttpClientInterface   $httpClient Unused (kept for source uniformity)
     * @param AuthStrategyInterface $auth       Unused (kept for source uniformity)
     *
     * @throws DownloaderException When base_url is not an http(s) URL.
     */
    public function __construct(
        SearchTarget $target,
        HttpClientInterface $httpClient,
        AuthStrategyInterface $auth
    ) {
        $parts = parse_url($target->getBaseUrl());
        if (!is_array($parts)
            || !in_array(isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '', ['http', 'https'], true)
            || empty($parts['host'])
        ) {
            throw new DownloaderException(
                'zip_dir target "' . $target->getName() . '" needs an http(s) base URL directory.'
            );
        }

        $this->target = $target;
        $this->baseDir = rtrim($target->getBaseUrl(), '/') . '/';
        $this->archives = $this->buildArchives();
    }

    /**
     * @return string
     */
    public function type(): string
    {
        return 'zip_dir';
    }

    /**
     * @return array<int, ModuleInfo> One entry per exact name in the pattern.
     */
    public function search(): array
    {
        $modules = [];
        foreach ($this->archives as $name => $url) {
            $modules[] = new ModuleInfo(
                $name,
                'Zip directory module: ' . $this->baseDir,
                'zip_dir',
                $this->baseDir,
                $url,
                '',
                ''
            );
        }

        return $modules;
    }

    /**
     * Flat files carry no ref semantics.
     *
     * @param string $moduleName
     * @return array{ref_type: string, ref_value: string}
     */
    public function latestRef(string $moduleName): array
    {
        return ['ref_type' => '', 'ref_value' => ''];
    }

    /**
     * Flat files carry no ref semantics.
     *
     * @param string $moduleName
     * @return array<int, array{ref_type: string, ref_value: string}>
     */
    public function availableRefs(string $moduleName): array
    {
        return [];
    }

    /**
     * @param string $moduleName
     * @param string $refType
     * @param string $refValue
     * @return string Zip URL, or '' for a name this target does not serve.
     */
    public function downloadUrl(string $moduleName, string $refType, string $refValue): string
    {
        return $this->archives[$moduleName] ?? '';
    }

    /**
     * Build the name => zip URL map from the target's search_pattern.
     *
     * @return array<string, string>
     *
     * @throws DownloaderException When a listed name is not a plain module name.
     */
    private function buildArchives(): array
    {
        $archives = [];
        $pattern = $this->target->getSearchPattern();
        if (trim($pattern) === '') {
            return $archives;
        }

        $names = preg_split('/[\s,]+/', trim($pattern)) ?: [];
        foreach ($names as $name) {
            if ($name === '') {
                continue;
            }
            $name = ModuleName::sanitize($name);
            $archives[$name] = $this->baseDir . rawurlencode($name) . '.zip';
        }

        return $archives;
    }
}
