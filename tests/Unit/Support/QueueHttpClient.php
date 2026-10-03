<?php
/**
 * QueueHttpClient — FIFO HttpClientInterface for tests.
 *
 * get() pops the next queued response in order and records every requested
 * URL, so tests can assert sequential (e.g. paginated) API calls without a
 * real network.
 *
 * @package Ksfraser\FADownloader\Tests\Unit\Support
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Tests\Unit\Support;

use Ksfraser\FADownloader\Contract\HttpClientInterface;

final class QueueHttpClient implements HttpClientInterface
{
    /** @var array<int, array{status: int, body: string}> */
    private $queue;

    /** @var array<int, string> */
    public $requestedUrls = [];

    /**
     * @param array<int, array{status: int, body: string}> $queue Responses in request order
     */
    public function __construct(array $queue = [])
    {
        $this->queue = $queue;
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $url, array $headers = []): array
    {
        $this->requestedUrls[] = $url;
        if ($this->queue === []) {
            return ['status' => 404, 'body' => ''];
        }

        return array_shift($this->queue);
    }

    /**
     * {@inheritdoc}
     */
    public function download(string $url, string $destPath, array $headers = []): int
    {
        file_put_contents($destPath, 'stub-archive');

        return 0;
    }
}
