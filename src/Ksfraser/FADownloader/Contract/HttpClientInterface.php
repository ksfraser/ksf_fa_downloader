<?php
/**
 * HttpClientInterface — transport abstraction for source queries/downloads.
 *
 * The FA runtime uses CurlHttpClient; tests substitute a scripted double.
 * get() returns [status, body]; download() fetches a binary payload to a
 * destination path (used for zip archives).
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Contract
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Contract;

use Ksfraser\FADownloader\Exception\HttpException;

interface HttpClientInterface
{
    /**
     * Perform a GET request.
     *
     * @param string $url     Absolute URL
     * @param array<int, string> $headers Header lines (e.g. 'Authorization: Bearer x')
     * @return array{status: int, body: string}
     *
     * @throws HttpException On transport failure.
     */
    public function get(string $url, array $headers = []): array;

    /**
     * Download a payload to a file (streamed to disk).
     *
     * @param string $url        Absolute URL
     * @param string $destPath   Local destination path
     * @param array<int, string> $headers Header lines
     * @return int Bytes written
     *
     * @throws HttpException On transport failure.
     */
    public function download(string $url, string $destPath, array $headers = []): int;
}