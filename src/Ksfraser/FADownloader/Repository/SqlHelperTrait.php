<?php
/**
 * SqlHelperTrait — shared SQL literal building for the repository layer.
 *
 * Keeps the generated SQL to the narrow dialect ArrayDbAdapter understands
 * (backticked identifiers, quoted literals, equality/IS NULL WHERE clauses).
 * Trait (not inheritance) per KSF conventions.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Repository
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Repository;

trait SqlHelperTrait
{
    /**
     * Quote a value for a SQL literal: string, int, bool, null.
     *
     * @param mixed $value
     * @param callable $escape Escaper (adapter escape)
     * @return string SQL literal
     */
    protected function quoteValue($value, callable $escape): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return (string) $value;
        }

        return "'" . $escape((string) $value) . "'";
    }

    /**
     * Build a single-row INSERT preserving the given column order.
     *
     * @param string $table Table name (already prefixed)
     * @param array<string, mixed> $data column => value
     * @return string SQL
     */
    protected function insertSql(string $table, array $data): string
    {
        $columns = [];
        $values = [];
        foreach ($data as $column => $value) {
            $columns[] = '`' . $column . '`';
            $values[] = $this->quoteValue($value, [$this->db, 'escape']);
        }

        return 'INSERT INTO `' . $table . '` (' . implode(', ', $columns)
            . ') VALUES (' . implode(', ', $values) . ')';
    }

    /**
     * Build an UPDATE with equality WHERE conditions.
     *
     * @param string $table Table name (already prefixed)
     * @param array<string, mixed> $data column => value
     * @param array<string, mixed> $where equality conditions
     * @return string SQL
     */
    protected function updateSql(string $table, array $data, array $where): string
    {
        $sets = [];
        foreach ($data as $column => $value) {
            $sets[] = '`' . $column . '` = ' . $this->quoteValue($value, [$this->db, 'escape']);
        }

        return 'UPDATE `' . $table . '` SET ' . implode(', ', $sets)
            . ' WHERE ' . $this->whereSql($where);
    }

    /**
     * @param string $table Table name (already prefixed)
     * @param array<string, mixed> $where equality conditions
     * @return string SQL
     */
    protected function deleteSql(string $table, array $where): string
    {
        return 'DELETE FROM `' . $table . '` WHERE ' . $this->whereSql($where);
    }

    /**
     * @param array<string, mixed> $where equality conditions
     * @return string WHERE clause
     */
    protected function whereSql(array $where): string
    {
        $parts = [];
        foreach ($where as $column => $value) {
            $parts[] = '`' . $column . '` = ' . $this->quoteValue($value, [$this->db, 'escape']);
        }

        return implode(' AND ', $parts);
    }
}