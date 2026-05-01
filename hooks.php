<?php
// ksf_fa_downloader Module
$module_id = 'ksf_fa_downloader'; $module_version = '1.0.0'; $module_name = 'FA Module Downloader'; $module_description = 'Download ksf_FA_* modules from GitHub';
$module_tables = []; // No DB tables needed
$module_capabilities = ['FA_DL_VIEW'=>'View Download Page','FA_DL_DOWNLOAD'=>'Download Modules'];

function fa_fa_downloader_install(){return install_module_sql('ksf_fa_downloader');}
function fa_fa_downloader_enable(){return enable_module('ksf_fa_downloader');}
function fa_fa_downloader_disable(){return disable_module('ksf_fa_downloader');}
function fa_fa_downloader_remove(){return remove_module_sql('ksf_fa_downloader');}
add_module($module_name,$module_version,$module_description);
