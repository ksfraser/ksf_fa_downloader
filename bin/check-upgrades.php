#!/usr/bin/env php
<?php
/**
 * check-upgrades.php — cron/CLI freshness check for downloaded FA modules.
 *
 * Standalone runner for UpgradeCheckService (the same engine behind the
 * web "Check for Upgrades" button and the cross-module `upgrade_module` hook).
 * It connects straight to the FA database because no FrontAccounting session
 * exists on the CLI (the module's FA runtime adapter keeps using native db_*).
 *
 * Environment (all optional except the database name):
 *   FA_DB_HOST       default localhost
 *   FA_DB_PORT       default 3306
 *   FA_DB_USER       default root
 *   FA_DB_PASS       default '' (empty)
 *   FA_DB_NAME       required
 *   FA_DB_PREFIX     default '0_'
 *   FA_MODULES_DIR   default <repo>/../.. (resolved from Bootstrap)
 *
 * Exit code 0 = ok, 1 = at least one module check errored (cron alerting).
 *
 * Usage:
 *   FA_DB_NAME=ksf_fa php bin/check-upgrades.php
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader
 * @since 1.1.0
 */

declare(strict_types=1);

use Ksfraser\FADownloader\Bootstrap;
use Ksfraser\FADownloader\Db\CliMysqliDbAdapter;

require_once __DIR__ . '/../vendor/autoload.php';

$env = function (string $name, string $default = ''): string {
    $value = getenv($name);

    return is_string($value) && $value !== '' ? $value : $default;
};

if (!defined('TB_PREF')) {
    define('TB_PREF', $env('FA_DB_PREFIX', '0_'));
}

$adapter = new CliMysqliDbAdapter(
    $env('FA_DB_HOST', 'localhost'),
    $env('FA_DB_USER', 'root'),
    $env('FA_DB_PASS', ''),
    $env('FA_DB_NAME'),
    (int) $env('FA_DB_PORT', '3306')
);

$boot = new Bootstrap($env('FA_MODULES_DIR', Bootstrap::modulesDir()), $adapter);

$width = function (string $s, int $w): string {
    $s = (string) $s;
    if (strlen($s) >= $w) {
        return $s;
    }

    return $s . str_repeat(' ', $w - strlen($s));
};

echo "\nFA module upgrade check  (db: " . $env('FA_DB_NAME') . ", modules: "
    . $boot->scanner()->modulesDir() . ")\n\n";
printf("%s  %-9s  %-8s  %-20s  %-20s  %s\n",
    $width('MODULE', 28), 'INSTALLED', 'UPGRADE', 'INSTALLED REF', 'LATEST REF', 'NOTE');
echo str_repeat('-', 110) . "\n";

$errored = false;
foreach ($boot->upgrades()->checkAll() as $result) {
    $name = (string) ($result['module_name'] ?? '');
    $installed = !empty($result['installed']) ? 'yes' : 'no';
    $upgrade = $result['upgrade_available'];
    $upgradeLabel = $upgrade === null ? '-' : ($upgrade ? 'YES' : 'no');
    $installedRef = ($result['installed_ref_value'] ?? '') !== ''
        ? (string) ($result['installed_ref_type'] ?? '') . ' ' . (string) ($result['installed_ref_value'] ?? '')
        : '-';
    $latestRef = ($result['latest_ref_value'] ?? '') !== ''
        ? (string) ($result['latest_ref_type'] ?? '') . ' ' . (string) ($result['latest_ref_value'] ?? '')
        : '-';
    $note = '';
    if ((string) ($result['state'] ?? '') === 'error') {
        $note = 'ERROR' . ((string) ($result['last_error'] ?? '') !== ''
            ? ' ' . (string) $result['last_error']
            : '');
        $errored = true;
    } elseif ((string) ($result['state'] ?? '') === 'installed_ref_unknown') {
        $note = 'ref unknown';
    } elseif ((string) ($result['state'] ?? '') === 'not_checkable') {
        $note = 'not checkable';
    }

    printf("%s  %-9s  %-8s  %-20s  %-20s  %s\n",
        $width($name, 28), $installed, $upgradeLabel, $installedRef, $latestRef, $note);
}

echo str_repeat('-', 110) . "\n";
echo $errored ? "Result: some checks errored (exit 1).\n" : "Result: ok.\n";

exit($errored ? 1 : 0);