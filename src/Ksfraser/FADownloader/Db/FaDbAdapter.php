<?php
/**
 * FaDbAdapter — FrontAccounting runtime DB adapter.
 *
 * The single mandatory implementation inside FA: every operation delegates
 * to FA's native procedural `db_*` functions (db_query, db_fetch_assoc,
 * db_insert_id, db_escape) per the KSF hard rule — never PDO, never raw
 * mysqli. This adapter is only usable once FA's database layer is loaded.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Db
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Db;

use Ksfraser\FADownloader\Contract\DbAdapterInterface;
use Ksfraser\FADownloader\Exception\DownloaderException;

class FaDbAdapter implements DbAdapterInterface
{
    /**
     * {@inheritdoc}
     */
    public function escape(string $value): string
    {
        if (!function_exists('db_escape')) {
            throw $this->notInFa();
        }

        return db_escape($value);
    }

    /**
     * {@inheritdoc}
     */
    public function query(string $sql): void
    {
        $this->assertNative();
        db_query($sql);
    }

    /**
     * {@inheritdoc}
     */
    public function fetchAll(string $sql): array
    {
        $this->assertNative();
        $result = db_query($sql);
        $rows = [];
        if ($result === false || $result === null) {
            return $rows;
        }
        while (($row = db_fetch_assoc($result)) !== false && $row !== null) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * {@inheritdoc}
     */
    public function fetchOne(string $sql): ?array
    {
        $rows = $this->fetchAll($sql);

        return $rows[0] ?? null;
    }

    /**
     * {@inheritdoc}
     */
    public function lastInsertId(): int
    {
        $this->assertNative();

        return (int) db_insert_id();
    }

    /**
     * Guard: db_query must exist (assumes native db_escape), otherwise fail.
     *
     * @return void
     */
    private function assertNative(): void
    {
        if (!function_exists('db_query')) {
            throw $this->notInFa();
        }
    }

    /**
     * @return DownloaderException
     */
    private function notInFa(): DownloaderException
    {
        return new DownloaderException(
            'FaDbAdapter runs only inside FrontAccounting (db_* layer missing).'
        );
    }
}