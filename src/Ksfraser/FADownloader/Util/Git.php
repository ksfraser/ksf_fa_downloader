<?php
/**
 * Git — thin wrapper over the `git` CLI for direct-repo sources.
 *
 * Used only when a source has no zip transport. Safely shell-quotes all user
 * input and surfaces failures as DownloaderException. Falls back gracefully
 * when exec() is disabled or git is not installed.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Util
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Util;

use Ksfraser\FADownloader\Exception\DownloaderException;

final class Git
{
    /**
     * @return bool Whether the git CLI is executable and exec() is enabled.
     */
    public static function available(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }
        if (PHP_OS_FAMILY !== false && (PHP_OS === 'Windows' || PHP_OS === 'WINNT')) {
            return false;
        }

        return self::run('git --version', $out) === 0;
    }

    /**
     * Default branch of a remote, via `git ls-remote --symref {url} HEAD`.
     *
     * @param string $repoUrl
     * @return string|null Branch name, or null when it cannot be determined.
     */
    public static function remoteDefaultBranch(string $repoUrl): ?string
    {
        if (!self::available()) {
            return null;
        }
        $code = self::run(
            'git ls-remote --symref ' . escapeshellarg($repoUrl) . ' HEAD',
            $output
        );
        if ($code !== 0) {
            return null;
        }
        foreach ((array) $output as $line) {
            if (preg_match('/^ref:\s+refs\/heads\/([^\s]+)\s+HEAD$/', trim($line), $m)) {
                return $m[1];
            }
        }

        return null;
    }

    /**
     * Clone the given ref (or commit) of a repo into $dest.
     *
     * @param string $repoUrl
     * @param string $refType  branch|tag|commit
     * @param string $refValue
     * @param string $dest     Destination directory (must not exist yet)
     * @return void
     *
     * @throws DownloaderException When git is unavailable or the clone fails.
     */
    public static function cloneRef(string $repoUrl, string $refType, string $refValue, string $dest): void
    {
        if (!self::available()) {
            throw new DownloaderException(
                'git is not available; cannot clone ' . $repoUrl . '.'
            );
        }
        if (Refs::isCommitSha($refValue)) {
            self::cloneCommit($repoUrl, $refValue, $dest);

            return;
        }
        $code = self::run(
            'git clone --depth 1 '
            . ($refValue !== '' ? '--branch ' . escapeshellarg($refValue) . ' ' : '')
            . escapeshellarg($repoUrl) . ' ' . escapeshellarg($dest),
            $output
        );
        if ($code !== 0 || !is_dir($dest . '/.git')) {
            throw new DownloaderException(
                'git clone failed (' . $code . ') for ' . $repoUrl . ': ' . implode("\n", (array) $output)
            );
        }
    }

    /**
     * @param string $repoUrl
     * @param string $sha
     * @param string $dest
     * @return void
     */
    private static function cloneCommit(string $repoUrl, string $sha, string $dest): void
    {
        $code = self::run(
            'git clone ' . escapeshellarg($repoUrl) . ' ' . escapeshellarg($dest),
            $output
        );
        if ($code !== 0 || !is_dir($dest . '/.git')) {
            throw new DownloaderException(
                'git clone failed (' . $code . ') for ' . $repoUrl . ': ' . implode("\n", (array) $output)
            );
        }
        $code = self::run(
            'git -C ' . escapeshellarg($dest) . ' checkout ' . escapeshellarg($sha),
            $output
        );
        if ($code !== 0) {
            throw new DownloaderException(
                'git checkout ' . $sha . ' failed in ' . $dest . ': ' . implode("\n", (array) $output)
            );
        }
    }

    /**
     * Run a shell command capturing stdout.
     *
     * @param string        $command
     * @param array|null    $output
     * @return int Exit code
     */
    private static function run(string $command, &$output): int
    {
        $output = [];
        exec($command . ' 2>&1', $output, $code);

        return (int) $code;
    }
}