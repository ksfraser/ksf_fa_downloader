<?php
/**
 * DbAdapterInterface — minimal SQL surface used by the repository layer.
 *
 * Follows the two-implementation contract proven in ksfraction: an FA adapter
 * that delegates every call to FrontAccounting's procedural `db_*` functions
 * (mandatory at FA runtime) and an in-memory adapter for unit tests and
 * standalone/CLI use. No prepared statements exist in FA, so values are
 * escaped by the caller through escape().
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Contract
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Contract;

interface DbAdapterInterface
{
    /**
     * Escape a value for safe embedding into a single-quoted SQL literal.
     *
     * @param string $value Raw value
     * @return string Value safe for SQL
     */
    public function escape(string $value): string;

    /**
     * Execute a statement that returns no rows (INSERT/UPDATE/DELETE/DDL).
     *
     * @param string $sql SQL statement
     * @return void
     */
    public function query(string $sql): void;

    /**
     * Execute a SELECT and return every row as an associative array.
     *
     * @param string $sql SELECT statement
     * @return array<int, array<string, mixed>>
     */
    public function fetchAll(string $sql): array;

    /**
     * Execute a SELECT and return the first row, or null when empty.
     *
     * @param string $sql SELECT statement
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql): ?array;

    /**
     * Id of the last INSERT performed through query().
     *
     * @return int Auto-increment id (0 when unavailable)
     */
    public function lastInsertId(): int;
}