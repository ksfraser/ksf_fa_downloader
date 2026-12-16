<?php
/**
 * MarkerFile — `.ksf_fa_downloader.json` provenance marker.
 *
 * Written into each downloaded module directory so the download provenance
 * (source URL, pinned ref, target) survives even if the DB is lost or the
 * module is copied between instances. The reader tolerates a missing or
 * corrupt marker by returning null.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Util
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Util;

use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Util\Log;

require_once __DIR__ . '/Log.php';

final class MarkerFile
{
    const FILENAME = '.ksf_fa_downloader.json';

    /**
     * Path to the marker inside a module directory.
     *
     * @param string $dir Module directory
     * @return string
     */
    public static function path(string $dir): string
    {
        return rtrim($dir, '/') . '/' . self::FILENAME;
    }

    /**
     * Write the marker, seeding written_at.
     *
     * @param string $dir  Module directory (must exist)
     * @param array<string, mixed> $meta Provenance data
     * @return string Written marker path
     *
     * @throws DownloaderException When the directory does not exist.
     */
    public static function write(string $dir, array $meta): string
    {
        ksf_fa_downloader_log('[ksf_fa_downloader] MarkerFile::write: dir=' . $dir . ' is_dir=' . (is_dir($dir) ? 'yes' : 'no'), ['source' => 'ksf_fa_downloader']);

        if (!is_dir($dir)) {
            throw new DownloaderException('Marker target directory missing: ' . $dir);
        }
        $payload = array_merge($meta, ['written_at' => date('c')]);
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new DownloaderException('Failed to encode marker file for ' . $dir);
        }
        $path = self::path($dir);
        if (file_put_contents($path, $json) === false) {
            throw new DownloaderException('Failed to write marker file: ' . $path);
        }

        return $path;
    }

    /**
     * Read the marker, or null when absent/unreadable/invalid.
     *
     * @param string $dir Module directory
     * @return array<string, mixed>|null
     */
    public static function read(string $dir): ?array
    {
        $path = self::path($dir);
        if (!is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            return null;
        }
        $data = json_decode($raw, true);

        return is_array($data) ? $data : null;
    }
}