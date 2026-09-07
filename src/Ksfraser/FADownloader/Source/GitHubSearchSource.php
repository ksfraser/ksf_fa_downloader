<?php
/**
 * GitHubSearchSource — GitHub repository search API (FR-SRCH-002).
 *
 * Queries `GET /search/repositories?q=<query>` with either a fully-formed
 * base_url (e.g. `https://api.github.com/search/repositories?q=user:ksfraser`)
 * or a bare API host plus the query carried in search_pattern. Names are then
 * filtered with search_pattern too when it looks like a name pattern.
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
use Ksfraser\FADownloader\Model\ModuleInfo;
use Ksfraser\FADownloader\Model\SearchTarget;

class GitHubSearchSource implements SourceInterface
{
    use UsesGitHubApiTrait;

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
        $this->initGitHub($target, $httpClient, $auth);
    }

    /**
     * {@inheritdoc}
     */
    public function type(): string
    {
        return 'github_search';
    }

    /**
     * {@inheritdoc}
     */
    public function search(): array
    {
        $data = $this->apiGet($this->searchPath());
        $items = isset($data['items']) && is_array($data['items']) ? $data['items'] : [];

        $modules = [];
        foreach ($items as $repo) {
            if (!is_array($repo)) {
                continue;
            }
            $name = (string) ($repo['name'] ?? '');
            if (!$this->matchesPattern($name)) {
                continue;
            }
            $modules[] = $this->repoModuleInfo($repo);
        }

        return $modules;
    }

    /**
     * {@inheritdoc}
     */
    public function latestRef(string $moduleName): array
    {
        $module = $this->findSearched($moduleName);
        if ($module === null) {
            throw new DownloaderException(
                'Module "' . $moduleName . '" was not found by target "' . $this->target->getName() . '".'
            );
        }

        return ['ref_type' => $module->getRefType(), 'ref_value' => $module->getRefValue()];
    }

    /**
     * {@inheritdoc}
     */
    public function downloadUrl(string $moduleName, string $refType, string $refValue): string
    {
        $owner = $this->ownerOf($moduleName);
        if ($owner === '') {
            return '';
        }

        return $this->githubArchiveUrl($owner, $moduleName, $refType, $refValue);
    }

    /**
     * API path for the search query.
     *
     * @return string
     */
    private function searchPath(): string
    {
        $baseUrl = $this->target->getBaseUrl();
        if ($baseUrl === '') {
            throw new DownloaderException(
                'github_search target "' . $this->target->getName() . '" needs a base_url.'
            );
        }

        $parts = parse_url($baseUrl);
        if (isset($parts['query'])) {
            return '/search/repositories?' . $parts['query'];
        }

        $query = $this->target->getSearchPattern();
        if ($query === '') {
            throw new DownloaderException(
                'github_search target "' . $this->target->getName()
                . '" needs a search query in base_url, or a search_pattern.'
            );
        }

        return '/search/repositories?q=' . rawurlencode($query);
    }
}