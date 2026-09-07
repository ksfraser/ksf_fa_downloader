<?php
/**
 * Refs — validation/normalisation of repository refs (FR-REF-001/002).
 *
 * Distinguishes branch/tag names from commit SHAs and rejects anything that
 * could break out of the git ref safe set. Applied to every ref used for a
 * download or an upgrade comparison, on both zip and git transports.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Util
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Util;

use Ksfraser\FADownloader\Exception\DownloaderException;

final class Refs
{
    /**
     * @param string $refType branch|tag|commit|''
     * @param string $refValue
     * @return void
     *
     * @throws DownloaderException For unknown ref types or unsafe values.
     */
    public static function validate(string $refType, string $refValue): void
    {
        if ($refType === '') {
            if ($refValue !== '') {
                throw new DownloaderException('Ref value given without a ref type.');
            }

            return;
        }
        if (!in_array($refType, ['branch', 'tag', 'commit'], true)) {
            throw new DownloaderException('Unknown ref type "' . $refType . '".');
        }
        if ($refValue === '') {
            throw new DownloaderException('Ref value must not be empty for type "' . $refType . '".');
        }
        if ($refType === 'commit') {
            if (!self::isCommitSha($refValue)) {
                throw new DownloaderException('Invalid commit ref "' . $refValue . '".');
            }

            return;
        }
        if (preg_match('/[^A-Za-z0-9._\/-]/', $refValue) === 1) {
            throw new DownloaderException(
                'Unsafe ref value "' . $refValue . '": only [A-Za-z0-9._/-] allowed.'
            );
        }
        if (strpos($refValue, '..') !== false || strpos($refValue, '@') !== false) {
            throw new DownloaderException('Unsafe ref value "' . $refValue . '".');
        }
    }

    /**
     * @param string $value
     * @return bool Whether the value looks like a 7..40-char hex commit SHA.
     */
    public static function isCommitSha(string $value): bool
    {
        return preg_match('/^[0-9a-fA-F]{7,40}$/', $value) === 1;
    }
}