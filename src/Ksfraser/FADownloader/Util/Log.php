<?php
/**
 * Log — hook-based logging with error_log() fallback.
 *
 * Logs via FA's hook_invoke_all('ksf_FA_Logging_log', ...) when running inside
 * FrontAccounting (so ksf_FA_Logging can capture the entries), falling back to
 * error_log() when outside FA (unit tests, standalone CLI, etc.).
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Util
 * @since 1.3.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Util;

/**
 * Log a message via FA's hook system if available, otherwise fall back to
 * error_log(). This allows ksf_FA_Logging to capture downloader log entries
 * via its hook_invoke_all() registration, while keeping unit tests working
 * outside FA context.
 *
 * @param string $message Log message
 * @param array<string, mixed> $opts Additional context (source, level, etc.)
 * @return void
 */
function ksf_fa_downloader_log(string $message, array $opts = []): void
{
    if (function_exists('hook_invoke_all')) {
        hook_invoke_all('ksf_FA_Logging_log', $message, $opts);
    } else {
        error_log($message);
    }
}
