<?php
/**
 * GenericListingSource — arbitrary JSON/list endpoint (FR-SRCH-003).
 *
 * Accepts any URL that yields module listings: a JSON array of names/objects,
 * a JSON object with an array under `repositories|results|items|data`, or a
 * plain-text list (one name / URL per line, `#` comments). No ref semantics —
 * latestRef() reports '' so upgrade checks are skipped for these modules.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Source
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Source;

use Ksfraser\FADownloader\Contract\AuthStrategyInterface;
use Ksfraser\FADownloader\Contract\HttpClientInterface;
use Ksfraser\FADownloader\Contract\SourceInterface;
use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Exception\HttpException;
use Ksfraser\FADownloader\Model\ModuleInfo;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Util\ModuleName;

class GenericListingSource implements SourceInterface
{
    /** @var SearchTarget */
    private $target;

    /** @var HttpClientInterface */
    private $httpClient;

    /** @var AuthStrategyInterface */
    private $auth;

    /** @var array<int, ModuleInfo>|null */
    private $cache;

    /**
     * @param SearchTarget          $target
     * @param HttpClientInterface   $httpClient
     * @param AuthStrategyInterface $auth
     */
    public function __construct(
        SearchTarget $target,
        HttpClientInterface $httpClient,
        AuthStrategyInterface $auth
    ) {
        $this->target = $target;
        $this->httpClient = $httpClient;
        $this->auth = $auth;
        $this->cache = null;
    }

    /**
     * {@inheritdoc}
     */
    public function type(): string
    {
        return 'generic_listing';
    }

    /**
     * {@inheritdoc}
     */
    public function search(): array
    {
        if ($this->cache === null) {
            $this->cache = $this->fetch();
        }

        return $this->cache;
    }

    /**
     * {@inheritdoc}
     */
    public function latestRef(string $moduleName): array
    {
        return ['ref_type' => '', 'ref_value' => ''];
    }

    /**
     * Generic listings carry no ref semantics.
     *
     * @param string $moduleName
     * @return array<int, array{ref_type: string, ref_value: string}>
     */
    public function availableRefs(string $moduleName): array
    {
        return [];
    }

    /**
     * {@inheritdoc}
     */
    public function downloadUrl(string $moduleName, string $refType, string $refValue): string
    {
        $module = null;
        foreach ($this->search() as $candidate) {
            if (strcasecmp($candidate->getName(), $moduleName) === 0) {
                $module = $candidate;
                break;
            }
        }
        if ($module === null) {
            throw new DownloaderException(
                'Module "' . $moduleName . '" is not listed by target "' . $this->target->getName() . '".'
            );
        }

        return $module->getDownloadUrl();
    }

    /**
     * @return array<int, ModuleInfo>
     */
    private function fetch(): array
    {
        $result = $this->httpClient->get($this->target->getBaseUrl(), $this->auth->headers());
        if ((int) $result['status'] >= 400) {
            throw new HttpException(
                'Listing source ' . $this->target->getBaseUrl() . ' returned HTTP '
                . (int) $result['status'] . '.',
                (int) $result['status']
            );
        }

        $entries = $this->decodeEntries((string) $result['body']);

        $modules = [];
        foreach ($entries as $entry) {
            $module = $this->moduleFromEntry($entry);
            if ($module !== null && $this->matchesPattern($module->getName())) {
                $modules[] = $module;
            }
        }

        return $modules;
    }

    /**
     * @param string $body
     * @return array<int, array{name:string, description:string, url:string}>
     */
    private function decodeEntries(string $body): array
    {
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            if ($this->isList($decoded)) {
                return array_map([$this, 'entryFromScalar'], $decoded);
            }
            foreach (['repositories', 'results', 'items', 'data'] as $key) {
                if (isset($decoded[$key]) && is_array($decoded[$key]) && $this->isList($decoded[$key])) {
                    return array_map([$this, 'entryFromMap'], $decoded[$key]);
                }
            }

            return [$this->entryFromMap($decoded)];
        }

        $entries = [];
        foreach (explode("\n", $body) as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0) {
                continue;
            }
            $entries[] = $this->entryFromScalar($line);
        }

        return $entries;
    }

    /**
     * @param array<int|string, mixed> $value
     * @return bool
     */
    private function isList(array $value): bool
    {
        if ($value === []) {
            return true;
        }

        return array_keys($value) === range(0, count($value) - 1);
    }

    /**
     * @param mixed $scalar
     * @return array{name:string, description:string, url:string}
     */
    private function entryFromScalar($scalar): array
    {
        $value = trim((string) $scalar);
        $url = strpos($value, '://') !== false ? $value : '';
        $name = $this->deriveName($value);

        return ['name' => $name, 'description' => '', 'url' => $url];
    }

    /**
     * @param array<string, mixed> $map
     * @return array{name:string, description:string, url:string}
     */
    private function entryFromMap(array $map): array
    {
        $url = (string) ($map['url'] ?? $map['html_url'] ?? '');
        $name = (string) ($map['name'] ?? '');
        if ($name === '' && $url !== '') {
            $name = $this->deriveName($url);
        }

        return [
            'name' => $name,
            'description' => (string) ($map['description'] ?? ''),
            'url' => $url,
        ];
    }

    /**
     * @param string $value
     * @return string
     */
    private function deriveName(string $value): string
    {
        if (strpos($value, '://') !== false) {
            $path = parse_url($value, PHP_URL_PATH);
            $value = $path !== false && $path !== null ? trim($path, '/') : '';
        }
        $value = trim($value, '/');
        $parts = explode('/', $value);

        return end($parts) !== false && trim((string) end($parts)) !== '' ? (string) end($parts) : '';
    }

    /**
     * @param string $moduleName
     * @return bool
     */
    private function matchesPattern(string $moduleName): bool
    {
        $pattern = $this->target->getSearchPattern();
        if ($pattern === '') {
            return true;
        }

        return fnmatch($pattern, $moduleName);
    }

    /**
     * @param array{name:string, description:string, url:string} $entry
     * @return ModuleInfo|null
     */
    private function moduleFromEntry(array $entry): ?ModuleInfo
    {
        try {
            $name = ModuleName::sanitize($entry['name']);
        } catch (DownloaderException $e) {
            return null;
        }

        return new ModuleInfo(
            $name,
            $entry['description'],
            $this->target->getSourceType(),
            $entry['url'],
            $this->archiveUrlFor($entry['url']),
            '',
            ''
        );
    }

    /**
     * GitHub repo URLs are converted to a codeload archive URL; anything else
     * is passed through as-is (checked as a zip/direct file by the downloader).
     *
     * @param string $url
     * @return string
     */
    private function archiveUrlFor(string $url): string
    {
        if (preg_match('~^https?://github\.com/([^/]+)/([^/]+?)(/.*)?$~', $url, $m)) {
            return 'https://github.com/' . $m[1] . '/' . $m[2] . '/archive/refs/heads/main.zip';
        }

        return $url;
    }
}