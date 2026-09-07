<?php
/**
 * ArrayDbAdapter — in-memory DbAdapterInterface for tests and standalone use.
 *
 * Not a general SQL engine: it understands the narrow, uniform dialect the
 * KSF repository layer emits (single backticked column lists, equality/IS NULL
 * WHERE clauses joined by AND, single-row INSERT/UPDATE, no ORDER BY/LIMIT).
 * Anything outside that dialect throws so a silently-wrong emulation can never
 * mask a repository bug.
 *
 * Auto-increment `id` is assigned when the INSERT does not supply one.
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Db
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Db;

use Ksfraser\FADownloader\Contract\DbAdapterInterface;
use Ksfraser\FADownloader\Exception\DownloaderException;

class ArrayDbAdapter implements DbAdapterInterface
{
    /** @var array<string, array<int, array<string, mixed>>> */
    private $tables;

    /** @var int */
    private $idSequence;

    /**
     * @param array<string, array<int, array<string, mixed>>> $tables Initial rows per table name
     */
    public function __construct(array $tables = [])
    {
        $this->tables = $tables;
        $this->idSequence = 0;
    }

    /**
     * Seed or replace the rows of a table.
     *
     * @param string                       $name Table name
     * @param array<int, array<string, mixed>> $rows Rows
     * @return void
     */
    public function setTable(string $name, array $rows): void
    {
        $this->tables[$name] = $rows;
        $this->idSequence = $this->maxId($rows);
    }

    /**
     * Return a live reference to the rows of a table (for assertions).
     *
     * @param string $name Table name
     * @return array<int, array<string, mixed>>
     */
    public function table(string $name): array
    {
        return $this->tables[$name] ?? [];
    }

    /**
     * {@inheritdoc}
     */
    public function escape(string $value): string
    {
        return addslashes($value);
    }

    /**
     * {@inheritdoc}
     */
    public function query(string $sql): void
    {
        $this->execute($sql);
    }

    /**
     * {@inheritdoc}
     */
    public function fetchAll(string $sql): array
    {
        $rows = $this->execute($sql);
        if (!is_array($rows)) {
            throw $this->unparsed('SELECT');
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
        return $this->idSequence;
    }

    /**
     * Execute a statement and return rows for SELECT, true otherwise.
     *
     * @param string $sql
     * @return array<int, array<string, mixed>>|true
     */
    private function execute(string $sql): array
    {
        $sql = trim($sql);
        $upper = strtoupper($sql);

        if (strpos($upper, 'INSERT') === 0) {
            return $this->doInsert($sql);
        }
        if (strpos($upper, 'UPDATE') === 0) {
            return $this->doUpdate($sql);
        }
        if (strpos($upper, 'DELETE') === 0) {
            return array_map(function () {
                return true;
            }, $this->doDelete($sql));
        }
        if (strpos($upper, 'SELECT') === 0) {
            return $this->doSelect($sql);
        }

        throw $this->unparsed($sql);
    }

    /**
     * @param string $sql
     * @return array<int, array<string, mixed>>
     */
    private function doInsert(string $sql): array
    {
        if (!preg_match('/^INSERT\s+INTO\s+`([^`]+)`\s+\((.+?)\)\s+VALUES\s+\((.+)\)\s*$/is', $sql, $m)) {
            throw $this->unparsed($sql);
        }
        $table = $m[1];
        $columns = $this->splitList($m[2]);
        $values = $this->splitList($m[3]);

        if (count($columns) !== count($values)) {
            throw $this->unparsed($sql);
        }

        $row = [];
        foreach ($columns as $i => $column) {
            $row[$column] = $this->decodeValue($values[$i]);
        }
        if (!array_key_exists('id', $row)) {
            $row['id'] = ++$this->idSequence;
        } else {
            $this->idSequence = max($this->idSequence, (int) $row['id']);
        }
        $this->tables[$table][] = $row;

        return [];
    }

    /**
     * @param string $sql
     * @return array<int, array<string, mixed>>
     */
    private function doUpdate(string $sql): array
    {
        if (!preg_match('/^UPDATE\s+`([^`]+)`\s+SET\s+(.+?)\s+WHERE\s+(.+)$/is', $sql, $m)) {
            throw $this->unparsed($sql);
        }
        $table = $m[1];
        $assigns = $this->splitList($m[2]);
        $where = $m[3];

        $sets = [];
        foreach ($assigns as $assign) {
            if (!preg_match('/^`([^`]+)`\s*=\s*(.+)$/s', $assign, $am)) {
                throw $this->unparsed($sql);
            }
            $sets[$am[1]] = $this->decodeValue($am[2]);
        }

        if (!isset($this->tables[$table])) {
            $this->tables[$table] = [];
        }
        foreach ($this->tables[$table] as $index => $row) {
            if ($this->matches($row, $where)) {
                $this->tables[$table][$index] = array_merge($row, $sets);
            }
        }

        return [];
    }

    /**
     * @param string $sql
     * @return array<int, array<string, mixed>>
     */
    private function doDelete(string $sql): array
    {
        if (!preg_match('/^DELETE\s+FROM\s+`([^`]+)`(?:\s+WHERE\s+(.*))?$/is', $sql, $m)) {
            throw $this->unparsed($sql);
        }
        $table = $m[1];
        $where = isset($m[2]) && $m[2] !== '' ? $m[2] : null;

        if (!isset($this->tables[$table])) {
            $this->tables[$table] = [];
        }
        $kept = [];
        foreach ($this->tables[$table] as $row) {
            if ($where !== null && $this->matches($row, $where)) {
                continue;
            }
            $kept[] = $row;
        }
        $this->tables[$table] = $kept;

        return [];
    }

    /**
     * @param string $sql
     * @return array<int, array<string, mixed>>
     */
    private function doSelect(string $sql): array
    {
        if (!preg_match('/^SELECT\s+(.+?)\s+FROM\s+`([^`]+)`(?:\s+WHERE\s+(.*))?$/is', $sql, $m)) {
            throw $this->unparsed($sql);
        }
        $columns = trim($m[1]) === '*' ? null : $this->splitList($m[1]);
        $table = $m[2];
        $where = isset($m[3]) && $m[3] !== '' ? $m[3] : null;

        if (!isset($this->tables[$table])) {
            $this->tables[$table] = [];
        }

        $rows = [];
        foreach ($this->tables[$table] as $row) {
            if ($where !== null && !$this->matches($row, $where)) {
                continue;
            }
            if ($columns === null) {
                $rows[] = $row;
                continue;
            }
            $projected = [];
            foreach ($columns as $column) {
                if (isset($row[$column]) || array_key_exists($column, $row)) {
                    $projected[$column] = $row[$column];
                }
            }
            $rows[] = $projected;
        }

        return $rows;
    }

    /**
     * Evaluate a WHERE expression against a row. Supports `col = 'v'`,
     * `col = 123` and `col IS NULL` combined with AND (also accepts `=`
     * against NULL for symmetry).
     *
     * @param array<string, mixed> $row
     * @param string               $expr
     * @return bool
     */
    private function matches(array $row, string $expr): bool
    {
        $parts = preg_split('/\s+AND\s+/i', $expr);
        if ($parts === false) {
            throw $this->unparsed($expr);
        }
        foreach ($parts as $part) {
            if (preg_match('/^`([^`]+)`\s+IS\s+NULL$/i', $part, $m)) {
                if (isset($row[$m[1]]) && $row[$m[1]] !== null) {
                    return false;
                }
                continue;
            }
            if (preg_match('/^`([^`]+)`\s*=\s*(.+)$/s', $part, $m)) {
                $wanted = $this->decodeValue($m[2]);
                $actual = isset($row[$m[1]]) && $row[$m[1]] !== null ? $row[$m[1]] : null;
                if ($wanted === null) {
                    if ($actual !== null) {
                        return false;
                    }
                } elseif ((string) $actual !== (string) $wanted) {
                    return false;
                }
                continue;
            }
            throw $this->unparsed($part);
        }

        return true;
    }

    /**
     * Split a parenthesized comma list, honouring quoted string values.
     *
     * @param string $list e.g. "`a`, `b`, 'x,y'" or "'a', 'b'"
     * @return array<int, string>
     */
    private function splitList(string $list): array
    {
        $parts = [];
        $current = '';
        $inQuote = false;
        $len = strlen($list);
        for ($i = 0; $i < $len; $i++) {
            $char = $list[$i];
            if ($char === '\\' && $inQuote && $i + 1 < $len) {
                $current .= $char . $list[++$i];
                continue;
            }
            if ($char === "'") {
                $inQuote = !$inQuote;
                $current .= $char;
                continue;
            }
            if ($char === ',' && !$inQuote) {
                $parts[] = trim($current);
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $parts[] = trim($current);

        // Column-list entries arrive backticked (`` `id`, `name` ``); strip the
        // backticks so row keys match the bare column names used in WHERE and
        // projection matching. Quoted string values ('x', with commas) are
        // left untouched.
        foreach ($parts as $i => $part) {
            if (isset($part[0]) && $part[0] === '`' && substr($part, -1) === '`') {
                $parts[$i] = substr($part, 1, -1);
            }
        }

        return $parts;
    }

    /**
     * Decode a SQL literal: quoted string (stripslashes) or unquoted scalar.
     *
     * @param string $raw
     * @return mixed
     */
    private function decodeValue(string $raw)
    {
        $raw = trim($raw);
        if (strtoupper($raw) === 'NULL') {
            return null;
        }
        if (isset($raw[0]) && $raw[0] === "'") {
            $inner = substr($raw, 1, -1);

            return stripslashes($inner);
        }
        if (is_numeric($raw)) {
            return strpos($raw, '.') === false ? (int) $raw : (float) $raw;
        }

        return $raw;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return int
     */
    private function maxId(array $rows): int
    {
        $max = 0;
        foreach ($rows as $row) {
            if (isset($row['id'])) {
                $max = max($max, (int) $row['id']);
            }
        }

        return $max;
    }

    /**
     * @param string $sql
     * @return DownloaderException
     */
    private function unparsed(string $sql): DownloaderException
    {
        return new DownloaderException(
            'ArrayDbAdapter cannot parse SQL (outside its supported dialect): ' . $sql
        );
    }
}