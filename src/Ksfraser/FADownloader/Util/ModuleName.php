<?php
/**
 * ModuleName — sanitisation and validation of module directory names.
 *
 * Module names become filesystem directories under FA modules/, so they are
 * restricted to `[A-Za-z0-9_-]` (plus '-' for Packagist-style names). Any
 * other input — path separators, dots, whitespace, quotes — is rejected to
 * prevent path traversal (FR-DL-001).
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Util
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Util;

use Ksfraser\FADownloader\Exception\DownloaderException;

final class ModuleName
{
    /**
     * Validate a module name. Returns the trimmed, validated name.
     *
     * @param string $name Candidate name
     * @return string
     *
     * @throws DownloaderException When the name is empty or contains
     *                             characters outside [A-Za-z0-9_-].
     */
    public static function sanitize(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new DownloaderException('Module name must not be empty.');
        }
        if (preg_match('/^[A-Za-z0-9_-]+$/', $name) !== 1) {
            throw new DownloaderException(
                'Invalid module name "' . $name
                . '": only letters, digits, underscore and hyphen are allowed.'
            );
        }
        if (strlen($name) > 128) {
            throw new DownloaderException('Module name exceeds 128 characters.');
        }

        return $name;
    }
}