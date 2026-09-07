<?php
/**
 * BearerAuth — `Authorization: Bearer <token>`.
 *
 * Token precedence: `<TARGET>_TOKEN` env var, then GITHUB_TOKEN env var,
 * then the configured auth_value. Empty token yields no header so anonymous
 * (unauthenticated) requests still work.
 *
 * @package Ksfraser\FADownloader\Auth
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Auth;

use Ksfraser\FADownloader\Contract\AuthStrategyInterface;

class BearerAuth implements AuthStrategyInterface
{
    /** @var string */
    private $token;

    public function __construct(string $token)
    {
        $this->token = $token;
    }

    /**
     * {@inheritdoc}
     */
    public function headers(): array
    {
        return $this->token === '' ? [] : ['Authorization: Bearer ' . $this->token];
    }
}