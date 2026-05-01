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

class ksf_fa_downloader
{
    function install(): void
    {
        $sql = "INSERT INTO " . TB_PREF . "modules (name, version, enabled, installed) 
            VALUES ('ksf_fa_downloader', '1.0.0', 1, NOW()) 
            ON DUPLICATE KEY UPDATE version = '1.0.0'";
        db_query($sql, "Installing ksf_fa_downloader");
    }
    
    function uninstall(): void
    {
        db_query("DELETE FROM " . TB_PREF . "modules WHERE name = 'ksf_fa_downloader'", "Uninstalling");
    }
}
