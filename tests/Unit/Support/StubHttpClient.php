<?php
/**
 * StubHttpClient — scripted HttpClientInterface for tests.
 *
 * get() returns the first response whose URL matches the configured key; any
 * unmatched URL yields a 404 so tests can assert auth/URL building assumptions
 * without real network.
 *
 * @package Ksfraser\FADownloader\Tests\Unit\Support
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit\Support;

use Ksfraser\FADownloader\Contract\HttpClientInterface;

final class StubHttpClient implements HttpClientInterface
{
    /** @var array<string, array{status: int, body: string}> */
    private $responses;

    /** @var array<int, array{url: string, destPath: string}> */
    public $downloads = [];

    /** @var int */
    private $downloadBytes;

    /**
     * @param array<string, array{status: int, body: string}> $responses URL fragment => response
     * @param int                                              $downloadBytes Bytes reported by download()
     */
    public function __construct(array $responses = [], int $downloadBytes = 0)
    {
        $this->responses = $responses;
        $this->downloadBytes = $downloadBytes;
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $url, array $headers = []): array
    {
        foreach ($this->responses as $fragment => $response) {
            if ($fragment === '' || strpos($url, $fragment) !== false) {
                return $response;
            }
        }

        return ['status' => 404, 'body' => ''];
    }

    /**
     * {@inheritdoc}
     */
    public function download(string $url, string $destPath, array $headers = []): int
    {
        $this->downloads[] = ['url' => $url, 'destPath' => $destPath];
        file_put_contents($destPath, 'stub-archive');

        return $this->downloadBytes;
    }
}