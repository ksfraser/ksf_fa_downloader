<?php
/**
 * HttpException — network/HTTP layer failure.
 *
 * Carries the HTTP status code (0 for transport-level curl errors) so callers
 * can distinguish rate limiting (403/429), not-found (404) and connectivity
 * failures. Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Exception
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Exception;

class HttpException extends DownloaderException
{
    /** @var int HTTP status code, or 0 when the request never completed. */
    private $status;

    public function __construct(string $message, int $status = 0)
    {
        parent::__construct($message);
        $this->status = $status;
    }

    /**
     * @return int HTTP status code (0 = transport error)
     */
    public function getStatus(): int
    {
        return $this->status;
    }
}