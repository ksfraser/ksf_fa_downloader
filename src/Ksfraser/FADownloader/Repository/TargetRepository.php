<?php
/**
 * TargetRepository — persistence for `ksf_downloader_targets` (FR-TGT-001/002).
 *
 * CRUD over DbAdapterInterface using only the shared SQL dialect. FA runtime
 * uses FaDbAdapter; tests use ArrayDbAdapter.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Repository
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Repository;

use Ksfraser\FADownloader\Contract\DbAdapterInterface;
use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Model\SearchTarget;

class TargetRepository
{
    use SqlHelperTrait;

    /** @var DbAdapterInterface */
    private $db;

    /** @var string */
    private $table;

    /**
     * @param DbAdapterInterface $db
     * @param string|null        $tablePrefix FA TB_PREF, defaults to '0_'
     */
    public function __construct(DbAdapterInterface $db, ?string $tablePrefix = null)
    {
        $this->db = $db;
        $this->table = $this->resolvePrefix($tablePrefix) . 'ksf_downloader_targets';
    }

    /**
     * @return array<int, SearchTarget> sorted by name
     */
    public function findAll(): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM `' . $this->table . '`');
        $targets = [];
        foreach ($rows as $row) {
            $targets[] = SearchTarget::fromRow($row);
        }
        usort($targets, function (SearchTarget $a, SearchTarget $b) {
            return strcasecmp($a->getName(), $b->getName());
        });

        return $targets;
    }

    /**
     * @param int $id
     * @return SearchTarget|null
     */
    public function findById(int $id): ?SearchTarget
    {
        $row = $this->db->fetchOne(
            $this->selectWhere(['id' => $id])
        );

        return $row === null ? null : SearchTarget::fromRow($row);
    }

    /**
     * @param string $name
     * @return SearchTarget|null
     */
    public function findByName(string $name): ?SearchTarget
    {
        $row = $this->db->fetchOne(
            $this->selectWhere(['name' => $name])
        );

        return $row === null ? null : SearchTarget::fromRow($row);
    }

    /**
     * Insert a target and return the persisted model with its id.
     *
     * @param SearchTarget $target
     * @return SearchTarget
     */
    public function insert(SearchTarget $target): SearchTarget
    {
        $this->assertUniqueName($target->getName());
        $this->db->query(
            $this->insertSql($this->table, $target->toRow())
        );
        $id = (int) $this->db->lastInsertId();
        if ($id < 1) {
            // Fallback for adapters that cannot report insert ids.
            $existing = $this->findByName($target->getName());
            if ($existing !== null) {
                return $existing;
            }
            $id = $target->getId();
        }

        return new SearchTarget(
            $id,
            $target->getName(),
            $target->getSourceType(),
            $target->getBaseUrl(),
            $target->getSearchPattern(),
            $target->getAuthType(),
            $target->getAuthValue(),
            $target->isEnabled()
        );
    }

    /**
     * Replace all mutable fields of the given target.
     *
     * @param SearchTarget $target
     * @return void
     */
    public function update(SearchTarget $target): void
    {
        $this->assertUniqueName($target->getName(), $target->getId());
        $this->db->query(
            $this->updateSql($this->table, $target->toRow(), ['id' => $target->getId()])
        );
    }

    /**
     * @param int $id
     * @return void
     */
    public function delete(int $id): void
    {
        $this->db->query(
            $this->deleteSql($this->table, ['id' => $id])
        );
    }

    /**
     * Prefixed table name.
     *
     * @return string
     */
    public function tableName(): string
    {
        return $this->table;
    }

    /**
     * @param array<string, mixed> $where
     * @return string
     */
    private function selectWhere(array $where): string
    {
        return 'SELECT * FROM `' . $this->table . '` WHERE ' . $this->whereSql($where);
    }

    /**
     * Enforce the UNIQUE(name) contract described in FR-TGT-003.
     *
     * @param string   $name
     * @param int|null $excludeId
     * @return void
     */
    private function assertUniqueName(string $name, ?int $excludeId = null): void
    {
        $existing = $this->findByName($name);
        if ($existing === null) {
            return;
        }
        if ($excludeId !== null && $existing->getId() === $excludeId) {
            return;
        }
        throw new DownloaderException(
            'A download target named "' . $name . '" already exists.'
        );
    }

    /**
     * @param string|null $prefix
     * @return string
     */
    private function resolvePrefix(?string $prefix): string
    {
        if ($prefix !== null) {
            return $prefix;
        }

        return defined('TB_PREF') ? (string) TB_PREF : '0_';
    }
}