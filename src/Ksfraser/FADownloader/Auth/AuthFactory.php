<?php
/**
 * AuthFactory — build the auth strategy for a search target.
 *
 * Resolves env-var overrides: `strtoupper(name)_TOKEN` (runtime-computed env
 * var name, non-alphanumerics mapped to `_`), with `GITHUB_TOKEN` as the
 * generic fallback across all targets. FR-AUTH-001.
 *
 * @package Ksfraser\FADownloader\Auth
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Auth;

use Ksfraser\FADownloader\Contract\AuthStrategyInterface;
use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Model\SearchTarget;

class AuthFactory
{
    /**
     * @param SearchTarget $target
     * @return AuthStrategyInterface
     *
     * @throws DownloaderException For an unknown auth_type.
     */
    public function create(SearchTarget $target): AuthStrategyInterface
    {
        $token = $this->resolveToken($target);
        switch ($target->getAuthType()) {
            case 'none':
                return new NoneAuth();
            case 'bearer':
                return new BearerAuth($token);
            case 'basic':
                return new BasicAuth($target->getAuthValue(), $token);
            case 'gitlab_token':
                return new GitLabAuth($token);
        }

        throw new DownloaderException(
            'Unknown auth type "' . $target->getAuthType() . '" for target "' . $target->getName() . '".'
        );
    }

    /**
     * Highest-priority available token for the target.
     *
     * @param SearchTarget $target
     * @return string
     */
    private function resolveToken(SearchTarget $target): string
    {
        $envName = $this->envName($target->getName());
        $value = getenv($envName);
        if ($value === false || $value === '') {
            $value = getenv('GITHUB_TOKEN');
        }
        if ($value === false) {
            return '';
        }

        return (string) $value;
    }

    /**
     * @param string $name
     * @return string e.g. "github" -> "GITHUB_TOKEN"
     */
    private function envName(string $name): string
    {
        $key = strtoupper($name);
        $key = preg_replace('/[^A-Z0-9]+/', '_', $key);
        $key = trim((string) $key, '_');

        return $key === '' ? 'TARGET_TOKEN' : $key . '_TOKEN';
    }
}