<?php
/**
 * TargetRepositoryTest — CRUD over the in-memory ArrayDbAdapter.
 *
 * @package Ksfraser\FADownloader\Tests\Unit
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit;

use Ksfraser\FADownloader\Db\ArrayDbAdapter;
use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\Repository\TargetRepository;
use PHPUnit\Framework\TestCase;

final class TargetRepositoryTest extends TestCase
{
    /** @var ArrayDbAdapter */
    private $db;

    protected function setUp(): void
    {
        $this->db = new ArrayDbAdapter();
        $this->db->setTable('0_ksf_downloader_targets', []);
    }

    private function repo(): TargetRepository
    {
        return new TargetRepository($this->db);
    }

    private function target(
        int $id = 0,
        string $name = 'ksf_FA_Test',
        string $sourceType = 'github_user',
        string $searchPattern = 'ksf_FA*',
        string $authType = 'bearer',
        string $authValue = 'secret-token'
    ): SearchTarget {
        return new SearchTarget(
            $id,
            $name,
            $sourceType,
            'https://github.com/ksfraser/' . $name,
            $searchPattern,
            $authType,
            $authValue
        );
    }

    public function testInsertPersistsRowAndAssignsId(): void
    {
        $inserted = $this->repo()->insert($this->target());

        $this->assertSame(1, $inserted->getId());
        $this->assertCount(1, $this->repo()->findAll());

        $row = $this->db->table('0_ksf_downloader_targets')[0];
        $this->assertSame('ksf_FA_Test', $row['name']);
        $this->assertSame('github_user', $row['source_type']);
        $this->assertSame('bearer', $row['auth_type']);
        $this->assertSame('secret-token', $row['auth_value']);
    }

    public function testInsertStoresNullForEmptyOptionalColumns(): void
    {
        $this->repo()->insert($this->target(0, 'ksf_nullish', 'generic_listing', '', 'none', ''));

        $row = $this->db->table('0_ksf_downloader_targets')[0];
        $this->assertNull($row['search_pattern']);
        $this->assertNull($row['auth_value']);
    }

    public function testTableViewUsesConfiguredPrefix(): void
    {
        $this->assertSame('0_ksf_downloader_targets', $this->repo()->tableName());
    }

    public function testFindByIdAndByName(): void
    {
        $inserted = $this->repo()->insert($this->target());

        $byId = $this->repo()->findById($inserted->getId());
        $this->assertNotNull($byId);
        $this->assertSame('ksf_FA_Test', $byId->getName());

        $byName = $this->repo()->findByName('ksf_FA_Test');
        $this->assertNotNull($byName);
        $this->assertSame($byId->getId(), $byName->getId());

        $this->assertNull($this->repo()->findById(999));
    }

    public function testDuplicateNameIsRejected(): void
    {
        $this->repo()->insert($this->target());

        $this->expectException(DownloaderException::class);
        $this->repo()->insert($this->target(0, 'ksf_FA_Test'));
    }

    public function testRenameToExistingNameIsRejected(): void
    {
        $first = $this->repo()->insert($this->target(0, 'ksf_FA_One'));
        $this->repo()->insert($this->target(0, 'ksf_FA_Two'));

        $this->expectException(DownloaderException::class);
        $renamed = $this->target($first->getId(), 'ksf_FA_Two');
        $this->repo()->update($renamed);
    }

    public function testUpdatePersistsAllMutableFields(): void
    {
        $inserted = $this->repo()->insert($this->target());

        $updated = new SearchTarget(
            $inserted->getId(),
            'ksf_FA_Test',
            'generic_listing',
            'https://git.example.com/ksf_FA_Test',
            '',
            'none',
            '',
            false
        );
        $this->repo()->update($updated);

        $found = $this->repo()->findById($inserted->getId());
        $this->assertNotNull($found);
        $this->assertSame('generic_listing', $found->getSourceType());
        $this->assertSame('https://git.example.com/ksf_FA_Test', $found->getBaseUrl());
        $this->assertFalse($found->isEnabled());
    }

    public function testDeleteRemovesRow(): void
    {
        $inserted = $this->repo()->insert($this->target());

        $this->repo()->delete($inserted->getId());

        $this->assertCount(0, $this->repo()->findAll());
        $this->assertNull($this->repo()->findById($inserted->getId()));
    }
}