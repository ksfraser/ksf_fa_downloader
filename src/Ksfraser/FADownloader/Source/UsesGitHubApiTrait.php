<?php
/**
 * UsesGitHubApiTrait — shared behaviour for GitHub-backed sources.
 *
 * Handles API base/owner parsing, authenticated GETs, GitHub search-result
 * item -> ModuleInfo conversion, and codeload archive URL construction.
 * Search results are cached per instance so latestRef()/downloadUrl() do not
 * re-hit the API for every module. Trait (not inheritance) per conventions.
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
use Ksfraser\FADownloader\Exception\HttpException;
use Ksfraser\FADownloader\Model\ModuleInfo;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Util\ModuleName;

trait UsesGitHubApiTrait
{
    /** @var HttpClientInterface */
    protected $httpClient;

    /** @var AuthStrategyInterface */
    protected $auth;

    /** @var SearchTarget */
    protected $target;

    /** @var string */
    protected $apiBase;

    /** @var string */
    protected $owner;

    /** @var array<int, ModuleInfo>|null */
    private $githubCache;

    /** @var array<string, string> name => owner */
    private $repoOwners;

    /**
     * Initialise the GitHub helpers.
     *
     * @param SearchTarget          $target
     * @param HttpClientInterface   $httpClient
     * @param AuthStrategyInterface $auth
     * @return void
     */
    protected function initGitHub(
        SearchTarget $target,
        HttpClientInterface $httpClient,
        AuthStrategyInterface $auth
    ): void {
        $this->target = $target;
        $this->httpClient = $httpClient;
        $this->auth = $auth;
        $this->githubCache = null;
        $this->repoOwners = [];

        [$this->apiBase, $this->owner] = $this->parseEndpoint($target->getBaseUrl());
    }

    /**
     * Authenticated GET to the GitHub API, decoding JSON.
     *
     * @param string $path API path without host (e.g. /users/ksfraser/repos)
     * @return array<int|string, mixed> Decoded JSON
     *
     * @throws HttpException On non-200 or undecodable response.
     */
    protected function apiGet(string $path): array
    {
        $headers = array_merge($this->auth->headers(), ['Accept: application/vnd.github+json']);
        $result = $this->httpClient->get($this->apiBase . $path, $headers);
        $status = (int) $result['status'];
        if ($status !== 200) {
            throw new HttpException(
                'GitHub API returned HTTP ' . $status . ' for ' . $path,
                $status
            );
        }
        $data = json_decode((string) $result['body'], true);
        if (!is_array($data)) {
            throw new HttpException('GitHub API returned invalid JSON for ' . $path, $status);
        }

        return $data;
    }

    /**
     * Convert one GitHub repository object into a ModuleInfo.
     *
     * @param array<string, mixed> $repo GitHub repo object
     * @return ModuleInfo
     */
    protected function repoModuleInfo(array $repo): ModuleInfo
    {
        $name = ModuleName::sanitize((string) ($repo['name'] ?? ''));
        $owner = (string) ($repo['owner']['login'] ?? $this->owner);
        $branch = (string) ($repo['default_branch'] ?? 'main');
        $this->repoOwners[$name] = $owner;

        return new ModuleInfo(
            $name,
            (string) ($repo['description'] ?? ''),
            $this->target->getSourceType(),
            'https://github.com/' . $owner . '/' . $name,
            $this->githubArchiveUrl($owner, $name, 'branch', $branch),
            'branch',
            $branch
        );
    }

    /**
     * Fetch all tags for a repo, returned as ref arrays.
     *
     * @param string $owner
     * @param string $repo
     * @return array<int, array{ref_type: string, ref_value: string}>
     */
    protected function fetchTags(string $owner, string $repo): array
    {
        $refs = [];
        try {
            $tags = $this->apiGet('/repos/' . $owner . '/' . $repo . '/tags');
            foreach ($tags as $tag) {
                $tagName = (string) ($tag['name'] ?? '');
                if ($tagName !== '') {
                    $refs[] = ['ref_type' => 'tag', 'ref_value' => $tagName];
                }
            }
        } catch (\Throwable $e) {
            // Tags unavailable (rate limit, private repo, etc.): return empty.
        }

        return $refs;
    }

    /**
     * All refs available for a module (tags + default branch), fetched on demand.
     *
     * @param string $moduleName
     * @return array<int, array{ref_type: string, ref_value: string}>
     */
    public function availableRefs(string $moduleName): array
    {
        $module = $this->findSearched($moduleName);
        if ($module === null) {
            return [];
        }

        $owner = $this->ownerOf($moduleName);
        $tagRefs = $this->fetchTags($owner, $moduleName);

        // Always offer the default branch as a ref option.
        $defaultBranch = $module->getRefValue();
        if ($defaultBranch !== '') {
            $tagRefs[] = ['ref_type' => 'branch', 'ref_value' => $defaultBranch];
        }

        return $tagRefs;
    }

    /**
     * Codeload archive URL for a repo/ref combination.
     *
     * @param string $owner
     * @param string $repo
     * @param string $refType  branch|tag|commit
     * @param string $refValue
     * @return string
     */
    protected function githubArchiveUrl(string $owner, string $repo, string $refType, string $refValue): string
    {
        $segment = $refValue;
        if ($refType === 'branch') {
            $segment = 'refs/heads/' . $refValue;
        } elseif ($refType === 'tag') {
            $segment = 'refs/tags/' . $refValue;
        }

        return 'https://github.com/' . $owner . '/' . $repo . '/archive/' . $segment . '.zip';
    }

    /**
     * Owner recorded for a searched repo.
     *
     * @param string $moduleName
     * @return string
     */
    protected function ownerOf(string $moduleName): string
    {
        return $this->repoOwners[$moduleName] ?? $this->owner;
    }

    /**
     * Apply the target's search_pattern filter (fnmatch '*'/'?' semantics).
     *
     * @param string $name
     * @return bool
     */
    protected function matchesPattern(string $name): bool
    {
        $pattern = $this->target->getSearchPattern();
        if ($pattern === '') {
            return true;
        }

        return fnmatch($pattern, $name);
    }

    /**
     * Call search() once and index by module name.
     *
     * @return array<int, ModuleInfo>
     */
    protected function searchedIndex(): array
    {
        if ($this->githubCache === null) {
            $this->githubCache = $this->search();
        }

        return $this->githubCache;
    }

    /**
     * Locate a searched module, running search() once if needed.
     *
     * @param string $moduleName
     * @return ModuleInfo|null
     */
    protected function findSearched(string $moduleName): ?ModuleInfo
    {
        foreach ($this->searchedIndex() as $module) {
            if (strcasecmp($module->getName(), $moduleName) === 0) {
                return $module;
            }
        }

        return null;
    }

    /**
     * Parse api base + owner out of a configured base URL or plain slug.
     *
     * Accepts `https://api.github.com/users/<owner>`, `https://github.com/<owner>`,
     * or a plain owner slug like `ksfraser`.
     *
     * @param string $baseUrl
     * @return array{0: string, 1: string} [apiBase, owner]
     */
    private function parseEndpoint(string $baseUrl): array
    {
        $apiBase = 'https://api.github.com';
        $owner = '';

        if ($baseUrl === '') {
            return [$apiBase, $owner];
        }

        $parts = parse_url($baseUrl);
        $host = isset($parts['host']) ? (string) $parts['host'] : '';
        $path = isset($parts['path']) ? trim((string) $parts['path'], '/') : '';

        if ($host === 'api.github.com') {
            if (preg_match('~^users/([^/]+)$~', $path, $m)) {
                $owner = $m[1];
            }
        } else {
            if ($path !== '') {
                $owner = explode('/', $path)[0];
            }
        }

        return [$apiBase, $owner];
    }
}