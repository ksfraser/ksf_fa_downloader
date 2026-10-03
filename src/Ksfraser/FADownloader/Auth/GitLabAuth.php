<?php
/**
 * GitLabAuth — `PRIVATE-TOKEN: <token>` header (FR-TGT-005).
 *
 * GitLab personal-access tokens authenticate via the documented
 * `PRIVATE-TOKEN` header; the generic bearer form is not guaranteed on
 * self-hosted instances, so GitLab-flavoured targets use this strategy
 * explicitly. Empty token yields no header (public projects need none).
 *
 * @package Ksfraser\FADownloader\Auth
 * @since 1.2.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Auth;

use Ksfraser\FADownloader\Contract\AuthStrategyInterface;

class GitLabAuth implements AuthStrategyInterface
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
        return $this->token === '' ? [] : ['PRIVATE-TOKEN: ' . $this->token];
    }
}
