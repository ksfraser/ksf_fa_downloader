<?php
/**
 * UpgradeCheckServiceTest — freshness engine against scripted sources.
 *
 * @package Ksfraser\FADownloader\Tests\Unit
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit;

use Ksfraser\FADownloader\Db\ArrayDbAdapter;
use Ksfraser\FADownloader\Model\ModuleInfo;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Repository\DownloadRepository;
use Ksfraser\FADownloader\Repository\TargetRepository;
use Ksfraser\FADownloader\Service\ModuleScanner;
use Ksfraser\FADownloader\Service\UpgradeCheckService;
use Ksfraser\FADownloader\Tests\Unit\Support\FakeSource;
use Ksfraser\FADownloader\Tests\Unit\Support\FakeSourceFactory;
use Ksfraser\FADownloader\Util\MarkerFile;
use PHPUnit\Framework\TestCase;

final class UpgradeCheckServiceTest extends TestCase
{
    /** @var string|null */
    private $tmp;

    protected function setUp(): void
    {
        $base = rtrim(sys_get_temp_dir(), '/') . '/ksf_upgrade_' . bin2hex(random_bytes(4));
        $this->makeModule($base, 'ksf_FA_Alpha', 'branch', 'master');
        $this->makeModule($base, 'ksf_FA_Beta', 'branch', 'beta-main');
        $this->makeModule($base, 'ksf_FA_Unchanged', 'branch', 'main');
        $this->tmp = $base;
    }

    protected function tearDown(): void
    {
        if ($this->tmp !== null) {
            $this->removeRecursive($this->tmp);
        }
    }

    /**
     * @param array<int, SearchTarget> $targets
     * @param FakeSourceFactory        $factory
     * @return UpgradeCheckService
     */
    private function service(array $targets, FakeSourceFactory $factory): UpgradeCheckService
    {
        $db = new ArrayDbAdapter();
        $db->setTable('0_ksf_downloader_targets', []);
        $targetRepo = new TargetRepository($db);
        foreach ($targets as $target) {
            $targetRepo->insert($target);
        }

        return new UpgradeCheckService(
            new ModuleScanner((string) $this->tmp),
            new DownloadRepository($db),
            $targetRepo,
            $factory
        );
    }

    private function target(
        int $id,
        string $name,
        string $sourceType = 'github_user',
        bool $enabled = true
    ): SearchTarget {
        return new SearchTarget($id, $name, $sourceType, 'https://github.com/ksfraser', 'ksf_FA*', 'none', '', $enabled);
    }

    private function module(string $name, string $refType = 'branch', string $refValue = ''): ModuleInfo
    {
        return new ModuleInfo(
            $name,
            'Description for ' . $name,
            'github_user',
            'https://github.com/ksfraser/' . $name,
            '',
            $refType,
            $refValue
        );
    }

    public function testLatestIndexCollatesEnabledSourcesAndCaches(): void
    {
        $source = new FakeSource([
            $this->module('ksf_FA_Alpha', 'branch', 'master'),
            $this->module('ksf_FA_Beta', 'branch', 'main'),
        ]);
        $service = $this->service([$this->target(1, 'ksf_github')], new FakeSourceFactory(['*' => $source]));

        $index = $service->latestIndex();
        $this->assertSame('master', $index['ksf_FA_Alpha']['ref_value']);
        $this->assertSame('main', $index['ksf_FA_Beta']['ref_value']);
        $this->assertSame('github_user', $index['ksf_FA_Alpha']['source_type']);

        // Second call returns the cached index without re-querying the source.
        $this->assertSame($index, $service->latestIndex());
    }

    public function testDisabledTargetsAreSkipped(): void
    {
        $on = new FakeSource([$this->module('ksf_FA_Alpha')]);
        $off = new FakeSource([$this->module('ksf_FA_Gamma')]);
        $service = $this->service(
            [$this->target(1, 'ksf_on'), $this->target(2, 'ksf_off', 'github_search', false)],
            new FakeSourceFactory(['ksf_on' => $on, 'ksf_off' => $off])
        );

        $index = $service->latestIndex();
        $this->assertArrayHasKey('ksf_FA_Alpha', $index);
        $this->assertArrayNotHasKey('ksf_FA_Gamma', $index);
    }

    public function testCheckReportsUpgradeWhenRefsDiffer(): void
    {
        $source = new FakeSource([
            $this->module('ksf_FA_Beta', 'branch', 'main'),
        ]);
        $service = $this->service([$this->target(1, 'ksf_github')], new FakeSourceFactory(['*' => $source]));

        $result = $service->check('ksf_FA_Beta');
        $this->assertSame('ok', $result['state']);
        $this->assertTrue($result['upgrade_available']);
        $this->assertSame('beta-main', $result['installed_ref_value']);
        $this->assertSame('main', $result['latest_ref_value']);
    }

    public function testCheckReportsUpToDateWhenRefsMatch(): void
    {
        $source = new FakeSource([
            $this->module('ksf_FA_Unchanged', 'branch', 'main'),
        ]);
        $service = $this->service([$this->target(1, 'ksf_github')], new FakeSourceFactory(['*' => $source]));

        $result = $service->check('ksf_FA_Unchanged');
        $this->assertSame('ok', $result['state']);
        $this->assertFalse($result['upgrade_available']);
    }

    public function testCheckNotCheckableWhenSourceHasNoRefSemantics(): void
    {
        $source = new FakeSource([
            $this->module('ksf_FA_Alpha', '', ''),
        ]);
        $service = $this->service([$this->target(1, 'ksf_github')], new FakeSourceFactory(['*' => $source]));

        $result = $service->check('ksf_FA_Alpha');
        $this->assertSame('not_checkable', $result['state']);
        $this->assertNull($result['upgrade_available']);
    }

    public function testCheckAllCoversInstalledAndHistoryModules(): void
    {
        $source = new FakeSource([
            $this->module('ksf_FA_Alpha', 'branch', 'master'),
            $this->module('ksf_FA_Beta', 'branch', 'main'),
            $this->module('ksf_FA_Unchanged', 'branch', 'main'),
        ]);
        $service = $this->service([$this->target(1, 'ksf_github')], new FakeSourceFactory(['*' => $source]));

        $results = $service->checkAll();
        $this->assertCount(3, $results);
        $states = [];
        foreach ($results as $result) {
            $states[$result['module_name']] = $result['state'];
        }
        $this->assertSame('ok', $states['ksf_FA_Alpha']);
        $this->assertSame('ok', $states['ksf_FA_Beta']);
        $this->assertSame('ok', $states['ksf_FA_Unchanged']);
    }

    /**
     * @param string $base
     * @param string $name
     * @param string $refType
     * @param string $refValue
     * @return void
     */
    private function makeModule(string $base, string $name, string $refType, string $refValue): void
    {
        mkdir($base . '/' . $name, 0775, true);
        file_put_contents($base . '/' . $name . '/hooks.php', "<?php\n");
        MarkerFile::write($base . '/' . $name, [
            'module_name' => $name,
            'source_url' => 'https://github.com/ksfraser/' . $name,
            'ref_type' => $refType,
            'ref_value' => $refValue,
        ]);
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