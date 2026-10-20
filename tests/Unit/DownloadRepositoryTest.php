<?php
/**
 * DownloadRepositoryTest — append-only history over ArrayDbAdapter.
 *
 * @package Ksfraser\FADownloader\Tests\Unit
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit;

use Ksfraser\FADownloader\Db\ArrayDbAdapter;
use Ksfraser\FADownloader\Model\DownloadRecord;
use Ksfraser\FADownloader\Repository\DownloadRepository;
use PHPUnit\Framework\TestCase;

final class DownloadRepositoryTest extends TestCase
{
    /** @var ArrayDbAdapter */
    private $db;

    protected function setUp(): void
    {
        $this->db = new ArrayDbAdapter();
        $this->db->setTable('0_ksf_downloader_downloads', []);
    }

    private function repo(): DownloadRepository
    {
        return new DownloadRepository($this->db);
    }

    private function data(
        string $module = 'ksf_FA_Alpha',
        string $status = DownloadRecord::STATUS_DOWNLOADED,
        string $refValue = 'master',
        string $error = ''
    ): array {
        return [
            'target_id' => 1,
            'module_name' => $module,
            'source_url' => 'https://github.com/ksfraser/' . $module,
            'ref_type' => 'branch',
            'ref_value' => $refValue,
            'extraction_path' => '/modules/' . $module,
            'status' => $status,
            'downloaded_at' => '2026-01-02T10:00:00+00:00',
            'last_error' => $error,
        ];
    }

    public function testRecordAppendsRowsWithSequenceIds(): void
    {
        $first = $this->repo()->record($this->data());
        $second = $this->repo()->record($this->data('ksf_FA_Beta'));

        $this->assertSame(1, $first->getId());
        $this->assertSame(2, $second->getId());
        $this->assertCount(2, $this->repo()->findAll());
    }

    public function testRecordFailurePersistsStatusAndError(): void
    {
        $record = $this->repo()->record(
            $this->data('ksf_FA_Beta', DownloadRecord::STATUS_FAILED, 'main', 'boom')
        );

        $this->assertSame(DownloadRecord::STATUS_FAILED, $record->getStatus());
        $this->assertSame('boom', $record->getLastError());
        $stored = $this->db->table('0_ksf_downloader_downloads')[0];
        $this->assertSame('boom', $stored['last_error']);
    }

    public function testLatestByModuleReturnsHighestId(): void
    {
        $this->repo()->record($this->data('ksf_FA_Alpha', DownloadRecord::STATUS_FAILED, 'old', 'x'));
        $latest = $this->repo()->record($this->data('ksf_FA_Alpha', DownloadRecord::STATUS_DOWNLOADED, 'new'));

        $found = $this->repo()->latestByModule('ksf_FA_Alpha');
        $this->assertNotNull($found);
        $this->assertSame($latest->getId(), $found->getId());
        $this->assertSame('new', $found->getRefValue());
        $this->assertNull($this->repo()->latestByModule('ksf_FA_Unknown'));
    }

    public function testFindByModuleFiltersAndSortsNewestFirst(): void
    {
        $this->repo()->record($this->data('ksf_FA_Alpha'));
        $this->repo()->record($this->data('ksf_FA_Beta'));
        $this->repo()->record($this->data('ksf_FA_Alpha'));

        $rows = $this->repo()->findByModule('ksf_FA_Alpha');
        $names = array_map(function (DownloadRecord $r) {
            return $r->getModuleName();
        }, $rows);
        $this->assertSame(['ksf_FA_Alpha', 'ksf_FA_Alpha'], $names);
        $this->assertSame(3, $rows[0]->getId());
        $this->assertSame(1, $rows[1]->getId());
    }

    public function testDistinctModuleNames(): void
    {
        $this->db->setTable('0_ksf_downloader_downloads', [
            $this->data('ksf_FA_Alpha'),
            $this->data('ksf_FA_Beta'),
            $this->data('ksf_FA_Alpha'),
        ]);

        $names = $this->repo()->distinctModuleNames();
        sort($names, SORT_STRING);
        $this->assertSame(['ksf_FA_Alpha', 'ksf_FA_Beta'], $names);
    }
}