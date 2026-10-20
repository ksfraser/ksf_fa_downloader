<?php
/**
 * StatusServiceTest — union of modules-dir scan + download history.
 *
 * Uses a scratch modules directory with marker-bearing modules and an
 * in-memory ArrayDbAdapter for ksf_downloader_downloads.
 *
 * @package Ksfraser\FADownloader\Tests\Unit
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit;

use Ksfraser\FADownloader\Db\ArrayDbAdapter;
use Ksfraser\FADownloader\Repository\DownloadRepository;
use Ksfraser\FADownloader\Service\ModuleScanner;
use Ksfraser\FADownloader\Service\StatusService;
use Ksfraser\FADownloader\Util\MarkerFile;
use PHPUnit\Framework\TestCase;

final class StatusServiceTest extends TestCase
{
    /** @var string|null */
    private $tmp;

    protected function setUp(): void
    {
        $base = rtrim(sys_get_temp_dir(), '/') . '/ksf_status_' . bin2hex(random_bytes(4));
        $this->makeModule($base, 'ksf_FA_Alpha');
        MarkerFile::write($base . '/ksf_FA_Alpha', [
            'module_name' => 'ksf_FA_Alpha',
            'source_url' => 'https://github.com/ksfraser/ksf_FA_Alpha',
            'ref_type' => 'branch',
            'ref_value' => 'master',
        ]);
        // Installed but with no marker file.
        $this->makeModule($base, 'ksf_FA_NoMarker');
        $this->tmp = $base;
    }

    protected function tearDown(): void
    {
        if ($this->tmp !== null) {
            $this->removeRecursive($this->tmp);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $downloadRows
     * @return StatusService
     */
    private function service(array $downloadRows = []): StatusService
    {
        $db = new ArrayDbAdapter();
        $db->setTable('0_ksf_downloader_downloads', $downloadRows);

        return new StatusService(
            new ModuleScanner((string) $this->tmp),
            new DownloadRepository($db)
        );
    }

    private function downloadRow(string $module, int $id, string $status = 'downloaded'): array
    {
        return [
            'id' => $id,
            'target_id' => 1,
            'module_name' => $module,
            'source_url' => 'https://github.com/ksfraser/' . $module,
            'ref_type' => 'branch',
            'ref_value' => 'main',
            'extraction_path' => '/modules/' . $module,
            'status' => $status,
            'downloaded_at' => '2026-02-01T08:00:00+00:00',
            'last_error' => $status === 'failed' ? 'oops' : '',
        ];
    }

    public function testMarkerBackedModuleStatus(): void
    {
        $status = $this->service()->statusFor('ksf_FA_Alpha');

        $this->assertTrue($status['installed']);
        $this->assertSame('branch', $status['installed_ref_type']);
        $this->assertSame('master', $status['installed_ref_value']);
        $this->assertSame('https://github.com/ksfraser/ksf_FA_Alpha', $status['source_url']);
    }

    public function testInstalledModuleWithoutMarkerHasNoRef(): void
    {
        $status = $this->service()->statusFor('ksf_FA_NoMarker');

        $this->assertTrue($status['installed']);
        $this->assertSame('', $status['installed_ref_type']);
        $this->assertSame('', $status['installed_ref_value']);
    }

    public function testHistoryFillsRefFallbackWhenNoMarker(): void
    {
        $rows = [$this->downloadRow('ksf_FA_NoMarker', 7, 'downloaded')];
        $status = $this->service($rows)->statusFor('ksf_FA_NoMarker');

        $this->assertTrue($status['installed']);
        $this->assertSame('branch', $status['installed_ref_type']);
        $this->assertSame('main', $status['installed_ref_value']);
    }

    public function testSummaryUnionsDiskAndHistory(): void
    {
        $rows = [
            $this->downloadRow('ksf_FA_Beta', 9, 'failed'),
            $this->downloadRow('ksf_FA_NoMarker', 10, 'downloaded'),
        ];
        $summary = $this->service($rows)->summary();

        $byName = [];
        foreach ($summary as $row) {
            $byName[$row['module_name']] = $row;
        }

        $this->assertArrayHasKey('ksf_FA_Alpha', $byName);
        $this->assertArrayHasKey('ksf_FA_NoMarker', $byName);
        $this->assertArrayHasKey('ksf_FA_Beta', $byName);

        $beta = $byName['ksf_FA_Beta'];
        $this->assertFalse($beta['installed']);
        $this->assertSame('failed', $beta['last_status']);
        $this->assertSame('oops', $beta['last_error']);
        $this->assertSame('main', $beta['installed_ref_value']);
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