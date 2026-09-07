<?php
/**
 * Messages — flash-style notice/error banner renderer.
 *
 * Delegates to FA's display_notification()/display_error() when present so
 * banners match the FA theme; simple div fallback for standalone/tests.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\UI
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\UI;

final class Messages
{
    /**
     * @param string $message
     * @return void
     */
    public static function notify(string $message): void
    {
        if (function_exists('display_notification')) {
            display_notification($message);

            return;
        }
        echo '<div class="notice">' . htmlspecialchars($message, ENT_QUOTES) . "</div>\n";
    }

    /**
     * @param string $message
     * @return void
     */
    public static function error(string $message): void
    {
        if (function_exists('display_error')) {
            display_error($message);

            return;
        }
        echo '<div class="error">' . htmlspecialchars($message, ENT_QUOTES) . "</div>\n";
    }
}