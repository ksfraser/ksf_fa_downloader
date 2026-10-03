<?php
/**
 * DirectRepoSource — single repository pointed at by the target's base_url.
 *
 * Host flavours:
 * - github.com: GitHub REST API + codeload archive URLs (FR-TGT-002).
 * - GitLab (gitlab.com or self-hosted, detected by probing the v4 project
 *   API once per instance): default branch from the project object,
 *   downloads via the `/-/archive/<ref>/<repo>-<ref>.zip` endpoint
 *   (FR-TGT-005). Public projects need no auth; a 401/403 from the API
 *   means the project is private/protected and the target must carry a
 *   `gitlab_token` credential.
 * - Anything else: legacy behaviour (default branch via `git ls-remote`,
 *   git-clone transport only, no zip URL).
 *
 * base_url is the repository URL (e.g. https://github.com/ksfraser/ksf_FA_Notes).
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
use Ksfraser\FADownloader\Util\Git;
use Ksfraser\FADownloader\Util\ModuleName;

class DirectRepoSource implements SourceInterface
{
    use UsesGitHubApiTrait;

    /** @var string repo name (last path segment of base_url) */
    private $repoName;

    /** @var bool whether the base_url is a github.com repository */
    private $isGitHub;

    /** @var string|null cached default branch */
    private $defaultBranch;

    /** @var string|null host parsed from base_url */
    private $host;

    /** @var string|null scheme://host of base_url */
    private $origin;

    /** @var string|null repository path without scheme/host/.git */
    private $repoPath;

    /** @var string host flavour: 'github' | 'gitlab' | 'git' */
    private $flavor = '';

    /** @var bool gitlab API answered 401/403 (project needs auth) */
    private $gitlabDenied = false;

    /** @var string path_with_namespace reported by the GitLab API */
    private $gitlabPathNs = '';

    /** @var array<string, mixed>|null project object from the flavour probe */
    private $gitlabProject = null;

    /**
     * @param SearchTarget          $target
     * @param HttpClientInterface  $httpClient
     * @param AuthStrategyInterface $auth
     */
    public function __construct(
        SearchTarget $target,
        HttpClientInterface $httpClient,
        AuthStrategyInterface $auth
    ) {
        $this->initGitHub($target, $httpClient, $auth);
        $this->repoName = $this->repoNameFrom($target->getBaseUrl());
        $this->isGitHub = strpos($target->getBaseUrl(), 'github.com') !== false;
        $this->defaultBranch = null;
        $this->flavor = '';
        $this->gitlabDenied = false;
        $this->gitlabPathNs = '';
        $this->parseOrigin();
    }

    /**
     * {@inheritdoc}
     */
    public function type(): string
    {
        return 'direct_repo';
    }

    /**
     * {@inheritdoc}
     */
    public function search(): array
    {
        $branch = $this->defaultBranch();
        $zipUrl = '';
        if ($this->isGitHub) {
            $zipUrl = $this->githubArchiveUrl($this->owner, $this->repoName, 'branch', $branch);
        } elseif ($this->flavor() === 'gitlab') {
            $zipUrl = $this->gitlabArchiveUrl('branch', $branch);
        }

        return [
            new ModuleInfo(
                $this->repoName,
                'Direct repository: ' . $this->target->getBaseUrl(),
                'direct_repo',
                $this->target->getBaseUrl(),
                $zipUrl,
                'branch',
                $branch
            ),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function latestRef(string $moduleName): array
    {
        if ($moduleName !== $this->repoName) {
            throw new DownloaderException(
                'Module "' . $moduleName . '" does not match direct target "' . $this->target->getName() . '".'
            );
        }

        return ['ref_type' => 'branch', 'ref_value' => $this->defaultBranch()];
    }

    /**
     * {@inheritdoc}
     */
    public function downloadUrl(string $moduleName, string $refType, string $refValue): string
    {
        if ($moduleName !== $this->repoName) {
            return '';
        }
        if ($this->isGitHub) {
            return $this->githubArchiveUrl($this->owner, $this->repoName, $refType, $refValue);
        }
        if ($this->flavor() === 'gitlab') {
            return $this->gitlabArchiveUrl($refType, $refValue);
        }

        return '';
    }

    /**
     * Resolve the default branch: GitHub API when possible, GitLab API for
     * GitLab-flavoured hosts, else git ls-remote.
     *
     * @return string
     */
    private function defaultBranch(): string
    {
        if ($this->defaultBranch !== null) {
            return $this->defaultBranch;
        }
        $branch = 'main';
        if ($this->isGitHub) {
            try {
                $data = $this->apiGet('/repos/' . $this->owner . '/' . $this->repoName);
                if (isset($data['default_branch'])) {
                    $branch = (string) $data['default_branch'];
                }
            } catch (DownloaderException $e) {
                $branch = (string) (Git::remoteDefaultBranch($this->target->getBaseUrl()) ?? 'main');
            }
        } elseif ($this->flavor() === 'gitlab') {
            $branch = $this->gitlabDefaultBranch();
        } else {
            $branch = (string) (Git::remoteDefaultBranch($this->target->getBaseUrl()) ?? 'main');
        }
        $this->defaultBranch = $branch;

        return $branch;
    }

    /**
     * Lazy, cached host flavour. Non-GitHub hosts are probed once against
     * the GitLab v4 project API; a 200 project object means GitLab, a
     * 401/403 means GitLab with a private project, anything else falls
     * back to the generic git transport.
     *
     * @return string 'github' | 'gitlab' | 'git'
     */
    private function flavor(): string
    {
        if ($this->flavor !== '') {
            return $this->flavor;
        }
        if ($this->isGitHub) {
            $this->flavor = 'github';

            return $this->flavor;
        }

        $probe = $this->origin . '/api/v4/projects/' . rawurlencode($this->repoPath);
        $result = $this->httpClient->get($probe, $this->auth->headers());
        $status = (int) $result['status'];
        if ($status === 200) {
            $data = json_decode((string) $result['body'], true);
            if (is_array($data) && isset($data['id']) && isset($data['default_branch'])) {
                $this->gitlabProject = $data;
                $this->gitlabPathNs = (string) ($data['path_with_namespace'] ?? $this->repoPath);
                $this->flavor = 'gitlab';

                return $this->flavor;
            }
        }
        if ($status === 401 || $status === 403) {
            $this->gitlabDenied = true;
            $this->flavor = 'gitlab';

            return $this->flavor;
        }

        $this->flavor = 'git';

        return $this->flavor;
    }

    /**
     * Default branch for a GitLab-flavoured target.
     *
     * @return string
     *
     * @throws DownloaderException When the API denied access (private project).
     */
    private function gitlabDefaultBranch(): string
    {
        if ($this->gitlabDenied) {
            throw new DownloaderException(
                'GitLab API for ' . $this->origin . '/' . $this->repoPath
                . ' refused anonymous access (HTTP 401/403): the project is private or '
                . 'protected. Configure a gitlab_token credential for target "'
                . $this->target->getName() . '" or use a public project.'
            );
        }

        // The flavour probe already fetched the project object.
        if (is_array($this->gitlabProject) && isset($this->gitlabProject['default_branch'])) {
            return (string) $this->gitlabProject['default_branch'];
        }

        return 'main';
    }

    /**
     * GitLab archive URL: {origin}/{path_ns}/-/archive/{ref}/{repo}-{ref}.zip
     *
     * @param string $refType  branch|tag|commit
     * @param string $refValue
     * @return string
     */
    private function gitlabArchiveUrl(string $refType, string $refValue): string
    {
        $refFlat = str_replace('/', '-', $refValue);
        $pathNs = $this->gitlabPathNs !== '' ? $this->gitlabPathNs : $this->repoPath;

        return $this->origin . '/' . $pathNs . '/-/archive/'
            . rawurlencode($refValue) . '/' . $this->repoName . '-' . $refFlat . '.zip';
    }

    /**
     * @param string $baseUrl
     * @return void
     */
    private function parseOrigin(): void
    {
        $parts = parse_url($this->target->getBaseUrl());
        $scheme = isset($parts['scheme']) ? (string) $parts['scheme'] : '';
        $this->host = isset($parts['host']) ? (string) $parts['host'] : '';
        $this->origin = $scheme !== '' && $this->host !== '' ? $scheme . '://' . $this->host : '';
        $path = isset($parts['path']) ? trim((string) $parts['path'], '/') : '';
        if (substr($path, -4) === '.git') {
            $path = substr($path, 0, -4);
        }
        $this->repoPath = $path;
    }

    /**
     * @param string $baseUrl
     * @return string
     */
    private function repoNameFrom(string $baseUrl): string
    {
        $path = parse_url($baseUrl, PHP_URL_PATH);
        $path = $path !== false && $path !== null ? trim($path, '/') : '';
        if ($path === '') {
            throw new DownloaderException(
                'direct_repo target "' . $this->target->getName() . '" needs a repository URL.'
            );
        }
        $parts = explode('/', $path);
        $repo = (string) end($parts);
        if (substr($repo, -4) === '.git') {
            $repo = substr($repo, 0, -4);
        }

        return ModuleName::sanitize($repo);
    }
}
