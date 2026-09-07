<?php
/**
 * CurlHttpClient — curl-backed transport (the FA runtime transport).
 *
 * Maps curl errors to HttpException and keeps the HTTP status code for
 * rate-limit / not-found diagnostics (FR-DL-002). Follows redirects and uses
 * a KSF user agent so GitHub API calls are treated as scripted clients.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Http
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Http;

use Ksfraser\FADownloader\Contract\HttpClientInterface;
use Ksfraser\FADownloader\Exception\HttpException;

class CurlHttpClient implements HttpClientInterface
{
    /** @var int Timeout in seconds */
    private $timeout;

    /** @var string */
    private $userAgent;

    /**
     * @param int    $timeout   Request timeout in seconds
     * @param string $userAgent User-Agent header value
     */
    public function __construct(int $timeout = 30, string $userAgent = 'ksf_fa_downloader/1.1.0')
    {
        $this->timeout = $timeout;
        $this->userAgent = $userAgent;
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $url, array $headers = []): array
    {
        if (!function_exists('curl_init')) {
            throw new HttpException('curl extension is required for source queries.', 0);
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new HttpException('curl_init failed.', 0);
        }
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_FAILONERROR => false,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_HTTPHEADER => $headers,
        ];
        curl_setopt_array($ch, $options);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        $errno = curl_errno($ch);
        curl_close($ch);

        if ($body === false || $errno !== 0) {
            throw new HttpException('HTTP request failed: ' . $error, 0);
        }

        return ['status' => $status, 'body' => (string) $body];
    }

    /**
     * {@inheritdoc}
     */
    public function download(string $url, string $destPath, array $headers = []): int
    {
        if (!function_exists('curl_init')) {
            throw new HttpException('curl extension is required for downloads.', 0);
        }
        $fp = @fopen($destPath, 'wb');
        if ($fp === false) {
            throw new HttpException('Cannot open destination file: ' . $destPath, 0);
        }
        $ch = curl_init($url);
        if ($ch === false) {
            fclose($fp);
            throw new HttpException('curl_init failed.', 0);
        }
        $options = [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_FAILONERROR => false,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_HTTPHEADER => $headers,
        ];
        curl_setopt_array($ch, $options);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        $errno = curl_errno($ch);
        $bytes = (int) curl_getinfo($ch, CURLINFO_SIZE_DOWNLOAD);
        curl_close($ch);
        fclose($fp);

        if ($ok === false || $errno !== 0) {
            @unlink($destPath);
            throw new HttpException('Download failed: ' . $error, 0);
        }
        if ($status >= 400) {
            @unlink($destPath);
            throw new HttpException('Download failed (HTTP ' . $status . '), URL: ' . $url, $status);
        }

        return $bytes;
    }
}