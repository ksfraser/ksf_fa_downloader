<?php
/**
 * CliMysqliDbAdapter — standalone CLI database adapter.
 *
 * Used ONLY by the bundled cron script (bin/check-upgrades.php) which runs
 * outside a FrontAccounting session and therefore has no `db_*` layer. It talks
 * to the FA database over mysqli (guaranteed on any FA host — FA itself is
 * mysqli-based) using credentials supplied via environment. Inside FA the
 * mandatory adapter remains FaDbAdapter (native db_*); this class never runs
 * during a web request.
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

final class CliMysqliDbAdapter implements DbAdapterInterface
{
    /** @var \mysqli */
    private $mysqli;

    /**
     * @param string $host
     * @param string $user
     * @param string $password
     * @param string $database
     * @param int    $port
     *
     * @throws DownloaderException When the connection fails.
     */
    public function __construct(string $host, string $user, string $password, string $database, int $port = 3306)
    {
        mysqli_report(MYSQLI_REPORT_OFF);
        $this->mysqli = mysqli_connect($host, $user, $password, $database, $port);
        if ($this->mysqli === false) {
            throw new DownloaderException(
                'CLI database connection failed: ' . (string) mysqli_connect_error()
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function escape(string $value): string
    {
        // Contract: bare escaped value; the repository layer (SqlHelperTrait)
        // adds the surrounding quotes itself.
        return (string) mysqli_real_escape_string($this->mysqli, $value);
    }

    /**
     * {@inheritdoc}
     */
    public function query(string $sql): void
    {
        $this->run($sql);
    }

    /**
     * {@inheritdoc}
     */
    public function fetchAll(string $sql): array
    {
        $result = $this->run($sql);
        $rows = [];
        while (($row = mysqli_fetch_assoc($result)) !== null && $row !== false) {
            $rows[] = $row;
        }
        $result->free();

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
        return (int) mysqli_insert_id($this->mysqli);
    }

    /**
     * @param string $sql
     * @return \mysqli_result|bool
     *
     * @throws DownloaderException On a server-side error.
     */
    private function run(string $sql)
    {
        $result = mysqli_query($this->mysqli, $sql);
        if ($result === false) {
            throw new DownloaderException(
                'CLI database error: ' . (string) mysqli_error($this->mysqli)
            );
        }

        return $result;
    }
}