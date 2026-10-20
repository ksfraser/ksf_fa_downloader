<?php
/**
 * DownloadRepository — persistence for `ksf_downloader_downloads` history (FR-HIST-001/002).
 *
 * Append-only log of every download attempt including failures (FR-STAT-002).
 * "Latest" per module = highest auto-increment id (chronological).
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Repository
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Repository;

use Ksfraser\FADownloader\Contract\DbAdapterInterface;
use Ksfraser\FADownloader\Model\DownloadRecord;

class DownloadRepository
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
        $this->table = $this->resolvePrefix($tablePrefix) . 'ksf_downloader_downloads';
    }

    /**
     * Append a download attempt (or failure) row.
     *
     * @param array<string, mixed> $data target_id, module_name, source_url,
     *                                   ref_type, ref_value, extraction_path,
     *                                   status, downloaded_at, last_error
     * @return DownloadRecord
     */
    public function record(array $data): DownloadRecord
    {
        $this->db->query(
            $this->insertSql($this->table, $data)
        );
        $id = (int) $this->db->lastInsertId();

        return DownloadRecord::fromRow(array_merge($data, ['id' => $id]));
    }

    /**
     * @return array<int, DownloadRecord> newest first
     */
    public function findAll(): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM `' . $this->table . '`');

        return $this->hydrate($rows);
    }

    /**
     * @param string $moduleName
     * @return array<int, DownloadRecord> newest first
     */
    public function findByModule(string $moduleName): array
    {
        $rows = $this->db->fetchAll(
            'SELECT * FROM `' . $this->table . '` WHERE `module_name` = '
            . $this->quoteValue($moduleName, [$this->db, 'escape'])
        );

        return $this->hydrate($rows);
    }

    /**
     * Most recent record for a module, or null when never downloaded.
     *
     * @param string $moduleName
     * @return DownloadRecord|null
     */
    public function latestByModule(string $moduleName): ?DownloadRecord
    {
        $records = $this->findByModule($moduleName);
        if ($records === []) {
            return null;
        }

        return $records[0];
    }

    /**
     * @return array<int, string> distinct module names seen in history
     */
    public function distinctModuleNames(): array
    {
        $names = [];
        foreach ($this->findAll() as $record) {
            $names[$record->getModuleName()] = true;
        }

        return array_keys($names);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, DownloadRecord> newest first
     */
    private function hydrate(array $rows): array
    {
        $records = [];
        foreach ($rows as $row) {
            $records[] = DownloadRecord::fromRow($row);
        }
        usort($records, function (DownloadRecord $a, DownloadRecord $b) {
            return $b->getId() <=> $a->getId();
        });

        return $records;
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