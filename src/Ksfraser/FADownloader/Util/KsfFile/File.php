<?php
/**
 * File — general filesystem helpers for KSF FrontAccounting modules.
 *
 * Provides safe temp-directory handling, recursive copy/remove, and
 * atomic move operations used by module downloaders and installers.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Util\KsfFile
 * @since 1.3.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Util\KsfFile;

use RuntimeException;

final class File
{
    /**
     * Create a unique temp directory.
     *
     * @param string $prefix Directory name prefix
     * @return string Absolute path of the created directory
     * @throws RuntimeException When creation fails.
     */
    public static function tempDir(string $prefix = 'ksf_file_'): string
    {
        $dir = rtrim(sys_get_temp_dir(), '/') . '/' . $prefix . bin2hex(random_bytes(6));
        if (!mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create temp directory ' . $dir . '.');
        }

        return $dir;
    }

    /**
     * Remove a directory and all of its contents recursively.
     *
     * @param string $dir Directory to remove
     * @return void
     */
    public static function removeRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            @unlink($dir);

            return;
        }
        foreach (self::topLevelEntries($dir) as $entry) {
            self::removeRecursive($dir . '/' . $entry);
        }
        @rmdir($dir);
    }

    /**
     * Copy a file or directory recursively.
     *
     * @param string $src Source path
     * @param string $dst Destination path
     * @return void
     * @throws RuntimeException When the copy fails.
     */
    public static function copyRecursive(string $src, string $dst): void
    {
        if (is_dir($src)) {
            if (!is_dir($dst)) {
                if (!mkdir($dst, 0775, true)) {
                    throw new RuntimeException('Cannot create directory ' . $dst . '.');
                }
            }
            foreach (self::topLevelEntries($src) as $entry) {
                self::copyRecursive($src . '/' . $entry, $dst . '/' . $entry);
            }

            return;
        }
        if (!copy($src, $dst)) {
            throw new RuntimeException('Cannot copy ' . $src . ' to ' . $dst . '.');
        }
    }

    /**
     * Create a tar.gz backup of a directory before an in-place upgrade.
     *
     * @param string $dir Directory to back up
     * @return string Path to the backup archive
     * @throws RuntimeException When the backup cannot be created.
     */
    public static function backupDirectory(string $dir): string
    {
        $backup = rtrim(sys_get_temp_dir(), '/') . '/ksf_file_backup_' . bin2hex(random_bytes(6)) . '.tar.gz';
        $command = 'tar czf ' . escapeshellarg($backup)
            . ' -C ' . escapeshellarg(dirname($dir))
            . ' ' . escapeshellarg(basename($dir));
        exec($command, $output, $returnVar);
        if ($returnVar !== 0 || !is_file($backup)) {
            throw new RuntimeException(
                'Failed to back up directory "' . $dir . '" before upgrade.'
            );
        }

        return $backup;
    }

    /**
     * Restore a directory from a tar.gz backup after a failed operation.
     *
     * @param string $backup Path to the backup archive
     * @param string $dir    Target directory to restore into
     * @return void
     * @throws RuntimeException When the restore cannot be performed.
     */
    public static function restoreDirectory(string $backup, string $dir): void
    {
        $parent = dirname($dir);
        if (!is_dir($parent)) {
            mkdir($parent, 0775, true);
        }
        $command = 'tar xzf ' . escapeshellarg($backup) . ' -C ' . escapeshellarg($parent);
        exec($command, $output, $returnVar);
        if ($returnVar !== 0) {
            throw new RuntimeException(
                'Failed to restore directory "' . $dir . '" from backup.'
            );
        }
    }

    /**
     * List the top-level entries of a directory.
     *
     * @param string $dir Directory to list
     * @return array<int, string> Entry names (not full paths)
     */
    private static function topLevelEntries(string $dir): array
    {
        $entries = [];
        $handle = @opendir($dir);
        if ($handle === false) {
            return $entries;
        }
        while (($entry = readdir($handle)) !== false) {
            if ($entry !== '.' && $entry !== '..') {
                $entries[] = $entry;
            }
        }
        closedir($handle);

        return $entries;
    }
}
