<?php
/**
 * CliMysqliDbAdapterTest — CLI adapter contract over a live mysqli server.
 *
 * Guards the adapter contract that SqlHelperTrait depends on: escape() must
 * return a BARE escaped value (the repository layer adds the surrounding
 * quotes). A quoted return value produced `WHERE x = 'O''Brien'''` syntax
 * errors on the cron path (bin/check-upgrades.php), which unit tests over
 * ArrayDbAdapter cannot catch.
 *
 * Requires a live MariaDB/MySQL. This test is NOT part of the default suite:
 * it lives in the dedicated integration suite (phpunit.integration.xml) so a
 * green unit run never hides a test that needs a real server.
 *
 * Create a scratch database and run it with:
 *   mysql -e "CREATE DATABASE fa_downloader_test"
 *   FA_DL_TEST_DB_HOST=127.0.0.1 FA_DL_TEST_DB_PORT=3306 \
 *   FA_DL_TEST_DB_USER=root FA_DL_TEST_DB_PASS= \
 *   FA_DL_TEST_DB_NAME=fa_downloader_test \
 *   vendor/bin/phpunit -c phpunit.integration.xml
 *
 * The scratch database must be disposable: the test creates and empties the
 * `0_ksf_downloader_downloads` table in it.
 *
 * @package Ksfraser\FADownloader\Tests\Integration
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Integration;

use Ksfraser\FADownloader\Db\CliMysqliDbAdapter;
use Ksfraser\FADownloader\Repository\DownloadRepository;
use PHPUnit\Framework\TestCase;

/**
 * @group integration
 * @group requires-db
 */
final class CliMysqliDbAdapterTest extends TestCase
{
    /** @var CliMysqliDbAdapter|null */
    private $db;

    /** @var string */
    private $dbName;

    protected function setUp(): void
    {
        $host = getenv('FA_DL_TEST_DB_HOST');
        $user = getenv('FA_DL_TEST_DB_USER');
        $pass = getenv('FA_DL_TEST_DB_PASS');
        $this->dbName = (string) getenv('FA_DL_TEST_DB_NAME');
        $port = (int) (getenv('FA_DL_TEST_DB_PORT') ?: 3306);

        if ($host === '' || $user === '' || $this->dbName === '') {
            $this->markTestSkipped(
                'Live mysqli adapter test needs FA_DL_TEST_DB_HOST, FA_DL_TEST_DB_USER, '
                . 'FA_DL_TEST_DB_PASS and FA_DL_TEST_DB_NAME pointing at a disposable '
                . 'scratch database. Run with: phpunit -c phpunit.integration.xml'
            );
        }

        $this->db = new CliMysqliDbAdapter($host, $user, (string) $pass, $this->dbName, $port);
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `0_ksf_downloader_downloads` (
              `id` INT(11) NOT NULL AUTO_INCREMENT,
              `target_id` INT(11) NULL DEFAULT NULL,
              `module_name` VARCHAR(128) NOT NULL,
              `source_url` VARCHAR(512) NOT NULL,
              `ref_type` VARCHAR(10) NULL DEFAULT NULL,
              `ref_value` VARCHAR(255) NULL DEFAULT NULL,
              `extraction_path` VARCHAR(512) NULL DEFAULT NULL,
              `status` VARCHAR(20) NOT NULL DEFAULT \'downloaded\',
              `downloaded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `last_error` VARCHAR(512) NULL DEFAULT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_fa_downloads_module` (`module_name`),
              KEY `idx_fa_downloads_target` (`target_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8'
        );
        $this->db->query('DELETE FROM `0_ksf_downloader_downloads`');
    }

    public function testEscapeReturnsBareEscapedValue(): void
    {
        $escaped = $this->db->escape("O'Brien");

        $this->assertSame("O\\'Brien", $escaped);
        $this->assertStringStartsNotWith("'", $escaped);
        $this->assertStringEndsNotWith("'", $escaped);
    }

    public function testFindByModuleRoundTripsNameWithQuote(): void
    {
        $repo = new DownloadRepository($this->db, '0_');

        $recorded = $repo->record([
            'target_id' => null,
            'module_name' => "ksf_FA_O'Brien",
            'source_url' => 'https://example.test/repo',
            'ref_type' => 'branch',
            'ref_value' => 'master',
            'extraction_path' => '/modules/x',
            'status' => 'downloaded',
            'downloaded_at' => '2026-01-02 10:00:00',
            'last_error' => '',
        ]);

        $latest = $repo->latestByModule("ksf_FA_O'Brien");

        $this->assertNotNull($latest);
        $this->assertSame("ksf_FA_O'Brien", $latest->getModuleName());
        $this->assertSame($recorded->getId(), $latest->getId());
    }
}
