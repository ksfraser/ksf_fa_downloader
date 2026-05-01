<?php
/**
 * UI page for downloading modules
 */

if (!defined('TB_PREF')) define('TB_PREF', '0_');

// Include downloader functions
require_once __DIR__ . '/includes/downloader.inc';

// Render the page
page(_("Download FA Modules"), false, false, "", "");

fa_downloader_render_page();

end_page();
