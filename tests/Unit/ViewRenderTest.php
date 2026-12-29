<?php
/**
 * ViewRenderTest — smoke tests for the SRP UI renderers under FAMock.
 *
 * Exercises each view through its fallback path (no shared HTML package) and
 * verifies the page compose without throwing. Output is captured, not
 * asserted byte-for-byte.
 *
 * @package Ksfraser\FADownloader\Tests\Unit
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit;

use Ksfraser\FADownloader\Db\ArrayDbAdapter;
use Ksfraser\FADownloader\Model\ModuleInfo;
use Ksfraser\FADownloader\Repository\DownloadRepository;
use Ksfraser\FADownloader\Repository\TargetRepository;
use Ksfraser\FADownloader\Service\ModuleScanner;
use Ksfraser\FADownloader\Service\StatusService;
use Ksfraser\FADownloader\Source\SourceFactory;
use Ksfraser\FADownloader\Tests\Unit\Support\QueueHttpClient;
use Ksfraser\FADownloader\UI\HistoryView;
use Ksfraser\FADownloader\UI\SearchView;
use Ksfraser\FADownloader\UI\TargetsView;
use PHPUnit\Framework\TestCase;

final class ViewRenderTest extends TestCase
{
    /** @var string|null */
    private $tmp;

    /** @var ArrayDbAdapter */
    private $db;

    protected function setUp(): void
    {
        $this->tmp = rtrim(sys_get_temp_dir(), '/') . '/ksf_view_' . bin2hex(random_bytes(4));
        $this->makeModule((string) $this->tmp, 'ksf_FA_Alpha');

        $this->db = new ArrayDbAdapter();
        $this->db->setTable('0_ksf_downloader_targets', [
            [
                'id' => 1,
                'name' => 'ksf_github',
                'source_type' => 'github_user',
                'base_url' => 'https://github.com/ksfraser',
                'search_pattern' => 'ksf_FA*',
                'auth_type' => 'none',
                'auth_value' => null,
                'enabled' => '1',
            ],
        ]);
        $this->db->setTable('0_ksf_downloader_downloads', [
            [
                'id' => 1,
                'target_id' => 1,
                'module_name' => 'ksf_FA_Alpha',
                'source_url' => 'https://github.com/ksfraser/ksf_FA_Alpha',
                'ref_type' => 'branch',
                'ref_value' => 'master',
                'extraction_path' => '/modules/ksf_FA_Alpha',
                'status' => 'downloaded',
                'downloaded_at' => '2026-03-01T09:00:00+00:00',
                'last_error' => '',
            ],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->tmp !== null) {
            $this->removeRecursive((string) $this->tmp);
        }
    }

    private function targets(): TargetRepository
    {
        return new TargetRepository($this->db);
    }

    private function downloads(): DownloadRepository
    {
        return new DownloadRepository($this->db);
    }

    private function scanner(): ModuleScanner
    {
        return new ModuleScanner((string) $this->tmp);
    }

    private function sourceFactory(): SourceFactory
    {
        // Stub http client: every GET returns an empty JSON array, so search()
        # returns no modules and availableRefs() returns no tags.
        return new SourceFactory(new QueueHttpClient([['status' => 200, 'body' => '[]']]));
    }

    public function testTargetsViewRenders(): void
    {
        $view = new TargetsView($this->targets());

        $html = $this->capture(function () use ($view) {
            $view->render();
        });

        $this->assertStringContainsString('FA Module Download Targets', $html);
        $this->assertStringContainsString('ksf_github', $html);
    }

    public function testTargetsViewRendersAfterEditRoundTrip(): void
    {
        $view = new TargetsView($this->targets());
        $view->setEditing($this->targets()->findById(1));
        $view->setEditing(null);

        $html = $this->capture(function () use ($view) {
            $view->render();
        });

        // Rows must stay arrays through the edit/save round trip so the
        // FA MasterSummaryTable renderer can index them.
        $this->assertStringContainsString('ksf_github', $html);
    }

    public function testSearchViewRenders(): void
    {
        $view = new SearchView($this->targets(), $this->scanner(), $this->sourceFactory());
        $view->setTargetId(1);
        $view->setResults([
            new ModuleInfo('ksf_FA_Alpha', 'Alpha modules', 'github_user', 'https://github.com/ksfraser/ksf_FA_Alpha'),
        ]);

        $html = $this->capture(function () use ($view) {
            $view->render();
        });

        $this->assertStringContainsString('Search and Download Modules', $html);
        $this->assertStringContainsString('ksf_github', $html);
        $this->assertStringContainsString('transport_mode', $html);
    }

    public function testSearchViewPostedTransportMode(): void
    {
        $view = new SearchView($this->targets(), $this->scanner(), $this->sourceFactory());

        $this->assertSame('files', $view->postedTransportMode([]));
        $this->assertSame('shallow', $view->postedTransportMode(['transport_mode' => 'shallow']));
        $this->assertSame('full', $view->postedTransportMode(['transport_mode' => 'full']));
        $this->assertSame('files', $view->postedTransportMode(['download_ksf_FA_Alpha' => 'download']));
    }

    public function testSearchViewPostedFullHistory(): void
    {
        $view = new SearchView($this->targets(), $this->scanner(), $this->sourceFactory());

        $this->assertTrue($view->postedFullHistory(['download_ksf_FA_Alpha' => 'download', 'transport_mode' => 'full']));
        $this->assertFalse($view->postedFullHistory(['download_ksf_FA_Alpha' => 'download', 'transport_mode' => 'files']));
    }

    public function testSearchViewPostedDownload(): void
    {
        $view = new SearchView($this->targets(), $this->scanner(), $this->sourceFactory());
        $view->setResults([
            new ModuleInfo('ksf_FA_Alpha', 'Alpha modules', 'github_user', 'https://github.com/ksfraser/ksf_FA_Alpha'),
        ]);

        $module = $view->postedDownload(['download_ksf_FA_Alpha' => 'download']);
        $this->assertNotNull($module);
        $this->assertSame('ksf_FA_Alpha', $module->getName());
        $this->assertNull($view->postedDownload(['search' => '1']));
    }

    public function testHistoryViewRendersWithUpgradeResults(): void
    {
        $status = new StatusService($this->scanner(), $this->downloads());
        $view = new HistoryView($status, $this->downloads());
        $view->setUpgradeResults([
            ['module_name' => 'ksf_FA_Alpha', 'state' => 'ok', 'upgrade_available' => false],
        ]);

        $html = $this->capture(function () use ($view) {
            $view->render();
        });

        $this->assertStringContainsString('Module Status and Download History', $html);
        $this->assertStringContainsString('ksf_FA_Alpha', $html);
        $this->assertStringContainsString('Known Modules', $html);
        $this->assertStringContainsString('Recent Downloads', $html);
    }

    public function testHistoryViewPostedCheck(): void
    {
        $status = new StatusService($this->scanner(), $this->downloads());
        $view = new HistoryView($status, $this->downloads());

        $this->assertTrue($view->postedCheck(['check_upgrades' => '1']));
        $this->assertFalse($view->postedCheck(['search' => '1']));
    }

    /**
     * @param callable $fn
     * @return string
     */
    private function capture(callable $fn): string
    {
        ob_start();
        $fn();
        $html = ob_get_clean();

        return $html === false ? '' : $html;
    }

    /**
     * @param string $base
     * @param string $name
     * @return void
     */
    private function makeModule(string $base, string $name): void
    {
        mkdir($base . '/' . $name, 0775, true);
        file_put_contents($base . '/' . $name . '/hooks.php', "<?php\n");
    }

    /**
     * @param string $dir
     * @return void
     */
    private function removeRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            @unlink($dir);

            return;
        }
        foreach (scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $this->removeRecursive($dir . '/' . $entry);
        }
        @rmdir($dir);
    }
}