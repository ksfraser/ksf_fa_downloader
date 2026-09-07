<?php
/**
 * DirectRepoSource — a single pinned repository (FR-SRCH-004).
 *
 * base_url is the repository URL (e.g. https://github.com/ksfraser/ksf_FA_Notes).
 * For GitHub repos the default branch is resolved via the API and zip
 * downloads are available; for any other host git is used and downloadUrl()
 * returns '' so the downloader falls back to git transport (Util\Git).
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
        $this->repoName = $this->repoNameFrom($target->getBaseUrl());
        $this->isGitHub = strpos($target->getBaseUrl(), 'github.com') !== false;
        $this->defaultBranch = null;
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

        return [
            new ModuleInfo(
                $this->repoName,
                'Direct repository: ' . $this->target->getBaseUrl(),
                'direct_repo',
                $this->target->getBaseUrl(),
                $this->isGitHub
                    ? $this->githubArchiveUrl($this->owner, $this->repoName, 'branch', $branch)
                    : '',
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
        if (!$this->isGitHub) {
            return '';
        }
        if ($moduleName !== $this->repoName) {
            return '';
        }

        return $this->githubArchiveUrl($this->owner, $this->repoName, $refType, $refValue);
    }

    /**
     * Resolve the default branch: GitHub API when possible, else git ls-remote.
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
        } else {
            $branch = (string) (Git::remoteDefaultBranch($this->target->getBaseUrl()) ?? 'main');
        }
        $this->defaultBranch = $branch;

        return $branch;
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

        return ModuleName::sanitize((string) end($parts));
    }
}