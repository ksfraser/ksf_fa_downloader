<?php
/**
 * ClamAv — optional ClamAV antivirus scanning for uploaded ZIP files.
 *
 * Wraps the `clamscan` CLI. Safely shell-quotes all paths and surfaces
 * failures as DownloaderException. Falls back gracefully when exec() is
 * disabled or clamscan is not installed — uploads proceed unscanned in that
 * case rather than being blocked.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Util
 * @since 1.3.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Util;

use Ksfraser\FADownloader\Exception\DownloaderException;

final class ClamAv
{
    const SCANNER = 'clamscan';

    /**
     * @return bool Whether clamscan is executable and exec() is enabled.
     */
    public static function available(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }
        if (PHP_OS_FAMILY !== false && (PHP_OS === 'Windows' || PHP_OS === 'WINNT')) {
            return false;
        }

        return self::run(self::SCANNER . ' --version', $out) === 0;
    }

    /**
     * Scan a directory or file for viruses.
     *
     * @param string $path Directory or file to scan
     * @return array{infected: bool, threats: array<int, string>, output: string}
     * @throws DownloaderException When clamscan exits unexpectedly.
     */
    public static function scan(string $path): array
    {
        if (!self::available()) {
            return ['infected' => false, 'threats' => [], 'output' => ''];
        }

        $command = self::SCANNER
            . ' --recursive --no-summary '
            . escapeshellarg($path);
        exec($command . ' 2>&1', $output, $code);
        $text = implode("\n", (array) $output);

        // clamscan exit codes: 0 = no virus, 1 = virus found, 2 = error.
        if ($code === 0) {
            return ['infected' => false, 'threats' => [], 'output' => $text];
        }
        if ($code === 1) {
            $threats = [];
            foreach ((array) $output as $line) {
                if (preg_match('/\bFOUND\b/i', trim($line))) {
                    $threats[] = trim($line);
                }
            }
            return ['infected' => true, 'threats' => $threats, 'output' => $text];
        }

        throw new DownloaderException(
            'ClamAV scan failed (exit ' . $code . ') for ' . $path . ': ' . $text
        );
    }

    /**
     * Run a clamscan command and return its exit code.
     *
     * @param string $command
     * @param array  $output
     * @return int
     */
    private static function run(string $command, array &$output): int
    {
        exec($command . ' 2>&1', $output, $code);

        return (int) $code;
    }
}
