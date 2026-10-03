<?php
/**
 * GitHubUserSourceTest — repository listing across API pages (FR-SRCH-001).
 *
 * A user with more than 100 public repos has its ksf_FA_* modules on later
 * pages of /users/<owner>/repos; the source must paginate until an empty or
 * partial page instead of reading only page 1.
 *
 * @package Ksfraser\FADownloader\Tests\Unit
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit;

use Ksfraser\FADownloader\Auth\NoneAuth;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Source\GitHubUserSource;
use Ksfraser\FADownloader\Tests\Unit\Support\QueueHttpClient;
use PHPUnit\Framework\TestCase;

final class GitHubUserSourceTest extends TestCase
{
    /**
     * Build one page of GitHub repo objects.
     *
     * @param array<int, string> $names
     * @return string JSON body
     */
    private function pageBody(array $names): string
    {
        $repos = [];
        foreach ($names as $i => $name) {
            $repos[] = [
                'id' => 1000 + $i,
                'name' => $name,
                'description' => 'repo ' . $name,
                'default_branch' => 'master',
                'owner' => ['login' => 'ksfraser'],
            ];
        }

        return json_encode($repos);
    }

    public function testSearchPaginatesBeyondFirstPage(): void
    {
        $page1 = [];
        for ($i = 1; $i <= 100; $i++) {
            $page1[] = 'unrelated-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        }
        $page2 = ['ksf_FA_Alpha', 'some_other_repo', 'ksf_FA_Beta'];

        $http = new QueueHttpClient([
            ['status' => 200, 'body' => $this->pageBody($page1)],
            ['status' => 200, 'body' => $this->pageBody($page2)],
        ]);

        $source = new GitHubUserSource(
            new SearchTarget(1, 't', 'github_user', 'https://api.github.com/users/ksfraser', 'ksf_FA_*', 'none', '', true),
            $http,
            new NoneAuth()
        );

        $results = $source->search();
        $names = [];
        foreach ($results as $module) {
            $names[] = $module->getName();
        }

        $this->assertSame(['ksf_FA_Alpha', 'ksf_FA_Beta'], $names);
        $this->assertContains(
            'https://api.github.com/users/ksfraser/repos?per_page=100&type=public&page=1',
            $http->requestedUrls
        );
        $this->assertContains(
            'https://api.github.com/users/ksfraser/repos?per_page=100&type=public&page=2',
            $http->requestedUrls
        );
        $this->assertCount(2, $http->requestedUrls);
    }

    public function testSearchStopsOnPartialPage(): void
    {
        $page1 = ['ksf_FA_Only'];

        $http = new QueueHttpClient([
            ['status' => 200, 'body' => $this->pageBody($page1)],
        ]);

        $source = new GitHubUserSource(
            new SearchTarget(1, 't', 'github_user', 'https://api.github.com/users/ksfraser', 'ksf_FA_*', 'none', '', true),
            $http,
            new NoneAuth()
        );

        $results = $source->search();

        $this->assertCount(1, $results);
        $this->assertCount(1, $http->requestedUrls);
    }
}
