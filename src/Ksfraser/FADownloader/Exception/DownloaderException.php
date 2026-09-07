<?php
/**
 * DownloaderException — root exception for ksf_fa_downloader operations.
 *
 * Thrown for validation failures, unreachable sources, download/extraction
 * errors and any other recoverable module error. Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Exception
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Exception;

class DownloaderException extends \RuntimeException
{
}