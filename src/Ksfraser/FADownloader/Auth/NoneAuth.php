<?php
/**
 * NoneAuth — no authentication headers.
 *
 * @package Ksfraser\FADownloader\Auth
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Auth;

use Ksfraser\FADownloader\Contract\AuthStrategyInterface;

class NoneAuth implements AuthStrategyInterface
{
    /**
     * {@inheritdoc}
     */
    public function headers(): array
    {
        return [];
    }
}