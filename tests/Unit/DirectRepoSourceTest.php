<?php
/**
 * DirectRepoSourceTest — GitLab flavour detection and archive URLs
 * (FR-TGT-005).
 *
 * A non-GitHub repository URL is probed once against the GitLab v4 project
 * API: a 200 project object enables the `/-/archive/<ref>/...zip` transport,
 * a 401/403 fails with a credential hint, anything else falls back to the
 * legacy git-clone behaviour.
 *
 * @package Ksfraser\FADownloader\Tests\Unit
 * @BABOK Related: FR-TGT-005
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit;

use Ksfraser\FADownloader\Auth\NoneAuth;
use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Source\DirectRepoSource;
use Ksfraser\FADownloader\Source\SourceFactory;
use Ksfraser\FADownloader\Tests\Unit\Support\QueueHttpClient;
use Ksfraser\FADownloader\Auth\AuthFactory;
use Ksfraser\FADownloader\Auth\GitLabAuth;
use Ksfraser\FADownloader\Tests\Unit\Support\StubHttpClient;
use PHPUnit\Framework\TestCase;

final class DirectRepoSourceTest extends TestCase
{
    /**
     * @param string $baseUrl
     * @return SearchTarget
     */
    private function target(string $baseUrl): SearchTarget
    {
        return new SearchTarget(1, 'direct', 'direct_repo', $baseUrl, '', 'none', '', true);
    }

    /**
     * @param string $baseUrl
     * @param QueueHttpClient $http
     * @return DirectRepoSource
     */
    private function source(string $baseUrl, QueueHttpClient $http): DirectRepoSource
    {
        return new DirectRepoSource($this->target($baseUrl), $http, new NoneAuth());
    }

    public function testGitlabPublicProjectUsesArchiveUrls(): void
    {
        $http = new QueueHttpClient([
            [
                'status' => 200,
                'body' => json_encode([
                    'id' => 42,
                    'path_with_namespace' => 'grp/proj',
                    'default_branch' => 'develop',
                ]),
            ],
        ]);

        $source = $this->source('https://git.ksf.example.com/grp/proj', $http);
        $results = $source->search();

        $this->assertCount(1, $results);
        $module = $results[0];
        $this->assertSame('proj', $module->getName());
        $this->assertSame('branch', $module->getRefType());
        $this->assertSame('develop', $module->getRefValue());
        $this->assertSame(
            'https://git.ksf.example.com/grp/proj/-/archive/develop/proj-develop.zip',
            $module->getDownloadUrl()
        );
        $this->assertSame(
            ['ref_type' => 'branch', 'ref_value' => 'develop'],
            $source->latestRef('proj')
        );
        $this->assertSame(
            'https://git.ksf.example.com/grp/proj/-/archive/v1.0.0/proj-v1.0.0.zip',
            $source->downloadUrl('proj', 'tag', 'v1.0.0')
        );
        $this->assertSame('', $source->downloadUrl('other', 'branch', 'main'));
        $this->assertSame(
            ['https://git.ksf.example.com/api/v4/projects/grp%2Fproj'],
            $http->requestedUrls
        );
    }

    public function testGitlabNestedGroupAndGitSuffix(): void
    {
        $http = new QueueHttpClient([
            [
                'status' => 200,
                'body' => json_encode([
                    'id' => 7,
                    'path_with_namespace' => 'a/b/proj',
                    'default_branch' => 'main',
                ]),
            ],
        ]);

        $source = $this->source('https://git.ksf.example.com/a/b/proj.git', $http);
        $results = $source->search();

        $this->assertSame(
            'https://git.ksf.example.com/a/b/proj/-/archive/main/proj-main.zip',
            $results[0]->getDownloadUrl()
        );
        $this->assertSame(
            ['https://git.ksf.example.com/api/v4/projects/a%2Fb%2Fproj'],
            $http->requestedUrls
        );
    }

    public function testGitlabBranchWithSlashIsUrlEncoded(): void
    {
        $http = new QueueHttpClient([
            [
                'status' => 200,
                'body' => json_encode(['id' => 1, 'default_branch' => 'main']),
            ],
        ]);

        $source = $this->source('https://git.ksf.example.com/grp/proj', $http);

        $this->assertSame(
            'https://git.ksf.example.com/grp/proj/-/archive/feature%2Fx/proj-feature-x.zip',
            $source->downloadUrl('proj', 'branch', 'feature/x')
        );
    }

    public function testGitlabDeniedAccessThrowsWithCredentialHint(): void
    {
        $http = new QueueHttpClient([['status' => 401, 'body' => '']]);

        $source = $this->source('https://git.ksf.example.com/private/proj', $http);

        $this->expectException(DownloaderException::class);
        $this->expectExceptionMessageMatches('/gitlab_token/');
        $source->search();
    }

    public function testUnknownHostFallsBackToGitTransport(): void
    {
        $http = new QueueHttpClient([['status' => 404, 'body' => '']]);

        $source = $this->source('https://files.example.com/repo', $http);

        // No zip transport; the download path would use the git clone URL.
        $this->assertSame('', $source->downloadUrl('repo', 'branch', 'main'));
        $this->assertSame(
            ['https://files.example.com/api/v4/projects/repo'],
            $http->requestedUrls
        );
    }

    public function testGitHubHostKeepsExistingBehaviour(): void
    {
        $http = new QueueHttpClient([
            [
                'status' => 200,
                'body' => json_encode(['default_branch' => 'master']),
            ],
        ]);

        $source = $this->source('https://github.com/ksfraser/ksf_FA_Notes', $http);
        $results = $source->search();

        $this->assertSame(
            'https://github.com/ksfraser/ksf_FA_Notes/archive/refs/heads/master.zip',
            $results[0]->getDownloadUrl()
        );
        $this->assertSame(
            ['https://api.github.com/repos/ksfraser/ksf_FA_Notes'],
            $http->requestedUrls
        );
    }

    public function testSourceFactoryCreatesDirectRepoSourceForGitlabUrl(): void
    {
        $factory = new SourceFactory(new StubHttpClient(), new AuthFactory());

        $this->assertInstanceOf(
            DirectRepoSource::class,
            $factory->create($this->target('https://git.ksf.example.com/grp/proj'))
        );
    }

    public function testGitLabAuthEmitsPrivateTokenHeader(): void
    {
        $this->assertSame(['PRIVATE-TOKEN: abc123'], (new GitLabAuth('abc123'))->headers());
        $this->assertSame([], (new GitLabAuth(''))->headers());

        $factory = new AuthFactory();
        $target = new SearchTarget(
            1,
            'gitlab',
            'direct_repo',
            'https://git.ksf.example.com/grp/proj',
            '',
            'gitlab_token',
            '',
            true
        );
        $this->assertInstanceOf(GitLabAuth::class, $factory->create($target));
    }
}
