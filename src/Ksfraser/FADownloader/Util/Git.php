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
     * The default is a snapshot — shallow clone or shallow commit fetch — so a
     * bare module directory landing in prod/acpt never drags the full .git
     * history along. Pass $fullHistory only when the caller explicitly opted
     * into a full history (development-only) checkout.
     *
     * @param string $repoUrl
     * @param string $refType  branch|tag|commit
     * @param string $refValue
     * @param string $dest     Destination directory (must not exist yet)
     * @param bool   $fullHistory Opt into the full git history (devel only)
     * @return void
     *
     * @throws DownloaderException When git is unavailable or the clone fails.
     */
    public static function cloneRef(string $repoUrl, string $refType, string $refValue, string $dest, bool $fullHistory = false): void
    {
        if (!self::available()) {
            throw new DownloaderException(
                'git is not available; cannot clone ' . $repoUrl . '.'
            );
        }
        if (Refs::isCommitSha($refValue)) {
            self::cloneCommit($repoUrl, $refValue, $dest, $fullHistory);

            return;
        }
        $code = self::run(
            'git clone'
            . ($fullHistory ? '' : ' --depth 1')
            . ($refValue !== '' ? ' --branch ' . escapeshellarg($refValue) : '')
            . ' ' . escapeshellarg($repoUrl) . ' ' . escapeshellarg($dest),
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
     * @param bool   $fullHistory
     * @return void
     */
    private static function cloneCommit(string $repoUrl, string $sha, string $dest, bool $fullHistory): void
    {
        if ($fullHistory) {
            self::cloneFullThenCheckout($repoUrl, $sha, $dest);

            return;
        }
        self::shallowFetchCommit($repoUrl, $sha, $dest);
    }

    /**
     * Full clone + checkout of a pinned commit (opt-in development path).
     *
     * @param string $repoUrl
     * @param string $sha
     * @param string $dest
     * @return void
     */
    private static function cloneFullThenCheckout(string $repoUrl, string $sha, string $dest): void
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
     * Shallow fetch of a single commit — the pinned tree, no history.
     *
     * Requires `git fetch --depth 1 origin <sha>` on the server (GitHub allows
     * arbitrary-SHA fetches). Never falls back to a full clone here: pulling
     * the entire history into a non-devel install is a deliberate, opt-in
     * decision made by the caller.
     *
     * @param string $repoUrl
     * @param string $sha
     * @param string $dest
     * @return void
     */
    private static function shallowFetchCommit(string $repoUrl, string $sha, string $dest): void
    {
        $code = self::run('git init ' . escapeshellarg($dest), $output);
        if ($code !== 0) {
            throw new DownloaderException(
                'git init failed for ' . $repoUrl . ': ' . implode("\n", (array) $output)
            );
        }
        $code = self::run(
            'git -C ' . escapeshellarg($dest) . ' remote add origin ' . escapeshellarg($repoUrl),
            $output
        );
        if ($code !== 0) {
            throw new DownloaderException(
                'git remote add origin failed for ' . $repoUrl . ': ' . implode("\n", (array) $output)
            );
        }
        $code = self::run(
            'git -C ' . escapeshellarg($dest) . ' fetch --depth 1 origin ' . escapeshellarg($sha),
            $output
        );
        if ($code !== 0) {
            throw new DownloaderException(
                'Shallow fetch of commit ' . $sha . ' failed in ' . $dest . ' for '
                . $repoUrl . ' (server may not allow exporting an arbitrary SHA): '
                . implode("\n", (array) $output)
            );
        }
        $code = self::run(
            'git -C ' . escapeshellarg($dest) . ' checkout FETCH_HEAD',
            $output
        );
        if ($code !== 0) {
            throw new DownloaderException(
                'git checkout FETCH_HEAD failed in ' . $dest . ': ' . implode("\n", (array) $output)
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