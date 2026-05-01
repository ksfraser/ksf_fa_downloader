<?php
/**
 * ksf_fa_downloader - Module Downloader for FrontAccounting
 * 
 * This module provides a UI to download ksf_FA_* modules
 * from GitHub/Packagist into the FA modules directory.
 * 
 * Note: This does NOT install modules - it only downloads them.
 * Installation is done via FA's native Module Administration.
 */

// No separate class needed - hooks.php handles installation via FA's standard functions
// This file can be used for any additional helper functions if needed

/**
 * Check if a module directory exists in FA modules/
 */
function fa_downloader_module_exists(string $module_name): bool
{
    $modules_dir = dirname(__FILE__) . '/../../modules/';
    return is_dir($modules_dir . $module_name);
}
