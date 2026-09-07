<?php
/**
 * GitHubUserSource — list repositories of a GitHub user/org (FR-SRCH-001).
 *
 * Hits `GET /users/<owner>/repos` (public) and filters repo names with the
 * target's search_pattern. Base URL form: `https://api.github.com/users/<owner>`
 * (or the `https://github.com/<owner>` shorthand).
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

class GitHubUserSource implements SourceInterface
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
        return 'github_user';
    }

    /**
     * {@inheritdoc}
     */
    public function search(): array
    {
        if ($this->owner === '') {
            throw new DownloaderException(
                'github_user target "' . $this->target->getName()
                . '" needs a base_url like https://api.github.com/users/<owner>.'
            );
        }
        $data = $this->apiGet('/users/' . $this->owner . '/repos?per_page=100&type=public');

        $modules = [];
        foreach ($data as $repo) {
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
                'Module "' . $moduleName . '" is not offered by target "' . $this->target->getName() . '".'
            );
        }

        return ['ref_type' => $module->getRefType(), 'ref_value' => $module->getRefValue()];
    }

    /**
     * {@inheritdoc}
     */
    public function downloadUrl(string $moduleName, string $refType, string $refValue): string
    {
        if ($this->owner === '') {
            return '';
        }

        return $this->githubArchiveUrl($this->owner, $moduleName, $refType, $refValue);
    }
}