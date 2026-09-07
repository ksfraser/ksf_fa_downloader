<?php
/**
 * AuthStrategyInterface — per-target auth header production (FR-AUTH-001).
 *
 * Implementations return header lines ready for CURLOPT_HTTPHEADER
 * (e.g. `Authorization: Bearer abc`). Auth scoped to none|bearer|basic;
 * OAuth2 authorisation-code flows and HTML-form/cookie scraping are out of
 * scope for v1.1.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Contract
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Contract;

interface AuthStrategyInterface
{
    /**
     * @return array<int, string> HTTP header lines
     */
    public function headers(): array;
}