<?php
/**
 * ksf_fa_downloader — FrontAccounting extension hooks.
 *
 * Registers the module's pages (install_options), security areas
 * (install_access: FA_DL_MANAGE / FA_DL_DOWNLOAD / FA_DL_VIEW) and the two
 * history/config tables (activate_extension). Also responds to the
 * cross-module `upgrade_module` hook: any extension or the bundled cron CLI
 * can call hook_invoke_all('upgrade_module', $data) and collect the per-module
 * freshness results returned here.
 *
 * Security shift: SS_FA_DOWNLOADER = 155 << 8 (verified free across KSF).
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader
 * @since 1.1.0
 */

declare(strict_types=1);

use Ksfraser\FADownloader\Bootstrap;

if (!class_exists('hooks')) {
    class hooks
    {
    }
}

if (!defined('SS_FA_DOWNLOADER')) {
    define('SS_FA_DOWNLOADER', 155 << 8);
}

class hooks_ksf_fa_downloader extends hooks
{
    /** @var string */
    var $module_name = 'ksf_fa_downloader';

    /** @var string */
    var $version = '1.1.0';

    public function __construct()
    {
        $this->load_autoloader();
    }

    /**
     * Add the module's pages under the System > Setup application.
     *
     * @param object $app
     * @return void
     */
    public function install_options($app)
    {
        global $path_to_root;

        if ($app->id !== 'system') {
            return;
        }

        $base = $path_to_root . '/modules/' . $this->module_name . '/pages/controller.php';
        $app->add_rapp_function(0, _('FA Module Downloader'), $base . '?view=targets', 'FA_DL_MANAGE', MENU_SETTINGS);
        $app->add_rapp_function(1, _('Search Modules'), $base . '?view=search', 'FA_DL_DOWNLOAD', MENU_SETTINGS);
        $app->add_rapp_function(2, _('Module Status'), $base . '?view=history', 'FA_DL_VIEW', MENU_SETTINGS);
    }

    /**
     * Register the module's security areas so Role Manager can grant them.
     *
     * @return array{0: array<string, array{int, string}>, 1: array<int, string>}
     */
    public function install_access()
    {
        $security_sections = [
            SS_FA_DOWNLOADER => _('Module Downloader'),
        ];
        $security_areas = [
            'FA_DL_MANAGE' => [SS_FA_DOWNLOADER | 1, _('Manage Download Targets')],
            'FA_DL_DOWNLOAD' => [SS_FA_DOWNLOADER | 2, _('Search / Download Modules')],
            'FA_DL_VIEW' => [SS_FA_DOWNLOADER | 4, _('View Module Status / History')],
        ];

        return [$security_areas, $security_sections];
    }

    /**
     * Install/verify the two tables when the extension is activated for a company.
     *
     * @param int  $company
     * @param bool $check_only
     * @return bool
     */
    public function activate_extension($company, $check_only = true)
    {
        if (!$this->autoloaderLoaded()) {
            echo '<div class="alert alert-warning">'
                . _('ksf_fa_downloader cannot load its autoloader; run composer install in the module directory, then re-activate.') . '</div>';

            return false;
        }

        $updates = [
            '01_ksf_downloader_targets.sql' => ['ksf_downloader_targets'],
            '02_ksf_downloader_downloads.sql' => ['ksf_downloader_downloads'],
        ];

        return $this->update_databases($company, $updates, $check_only);
    }

    /**
     * Cross-module freshness check (also used by the bundled cron CLI).
     *
     * Any extension may call hook_invoke_all('upgrade_module', $data); the
     * array returned here merges into that hook's aggregate result. The check
     * is read-only and never aborts on a single unreachable source.
     *
     * @param mixed $data Ignored in v1.1; reserves the signature for scoping.
     * @param mixed $opts Ignored in v1.1.
     * @return array<int, array<string, mixed>>
     */
    public function upgrade_module($data = null, $opts = null)
    {
        try {
            if (!class_exists(Bootstrap::class)) {
                return [[
                    'module_name' => 'ksf_fa_downloader',
                    'state' => 'error',
                    'error' => 'Bootstrap class not autoloadable.',
                ]];
            }

            return (new Bootstrap())->upgrades()->checkAll();
        } catch (\Exception $e) {
            return [[
                'module_name' => 'ksf_fa_downloader',
                'state' => 'error',
                'error' => $e->getMessage(),
            ]];
        }
    }

    /**
     * @return bool
     */
    private function autoloaderLoaded(): bool
    {
        return class_exists(Bootstrap::class) || is_file(__DIR__ . '/vendor/autoload.php');
    }

    /**
     * Load the module vendor autoloader (idempotent).
     *
     * @return void
     */
    private function load_autoloader(): void
    {
        $autoload = __DIR__ . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
    }
}