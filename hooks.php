<?php
/**
 * Hooks for ksf_fa_downloader
 */

function ksf_fa_downloader_install(): void
{
    $module = new ksf_fa_downloader();
    $module->install();
}

function ksf_fa_downloader_uninstall(): void
{
    $module = new ksf_fa_downloader();
    $module->uninstall();
}

function ksf_fa_downloader_activate(): void
{
    // Nothing special needed for activation
}

function ksf_fa_downloader_deactivate(): void
{
    // Nothing special needed for deactivation
}
