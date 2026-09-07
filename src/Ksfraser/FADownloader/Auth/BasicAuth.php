<?php
/**
 * BasicAuth — `Authorization: Basic base64(user:pass)`.
 *
 * Credentials are the configured auth_value in `user:pass` form, or the
 * resolved env token as the password with the GitHub-standard `x-oauth-basic`
 * username when no explicit user was configured.
 *
 * @package Ksfraser\FADownloader\Auth
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Auth;

use Ksfraser\FADownloader\Contract\AuthStrategyInterface;

class BasicAuth implements AuthStrategyInterface
{
    /** @var string */
    private $credentials;

    public function __construct(string $credentials, string $envToken = '')
    {
        if (strpos($credentials, ':') !== false) {
            $this->credentials = $credentials;
        } elseif ($envToken !== '') {
            $this->credentials = 'x-oauth-basic:' . $envToken;
        } else {
            $this->credentials = $credentials;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function headers(): array
    {
        return $this->credentials === '' ? [] : ['Authorization: Basic ' . base64_encode($this->credentials)];
    }
}