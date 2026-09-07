<?php
/**
 * Bootstrap for ksf_fa_downloader unit tests.
 *
 * The runner always loads vendor/autoload.php before this file, and its
 * `files` section pulls in FAMock.php whose constant stubs define TB_PREF='0_'
 * — which is exactly the live FA prefix, so it is left as-is. The module
 * repositories resolve that prefix internally; tests exercise them against an
 * in-memory ArrayDbAdapter, never FA's `db_*`.
 */

declare(strict_types=1);

$autoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}