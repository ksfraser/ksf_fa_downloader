<?php
/**
 * ModuleScanner — filesystem view of the FA modules directory.
 *
 * Answers "what modules are installed on disk, and what does their marker
 * say". Installation here means a directory with a hooks.php under the FA
 * modules folder — the visibility rule FA itself uses for extension discovery.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Service
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Service;

use Ksfraser\FADownloader\Util\MarkerFile;
use Ksfraser\FADownloader\Util\ModuleName;

class ModuleScanner
{
    /** @var string */
    private $modulesDir;

    /**
     * @param string $modulesDir Absolute path to the FA modules directory
     */
    public function __construct(string $modulesDir)
    {
        $this->modulesDir = rtrim($modulesDir, '/');
    }

    /**
     * @return string
     */
    public function modulesDir(): string
    {
        return $this->modulesDir;
    }

    /**
     * Absolute directory for a module (validated name).
     *
     * @param string $name
     * @return string
     */
    public function moduleDir(string $name): string
    {
        return $this->modulesDir . '/' . ModuleName::sanitize($name);
    }

    /**
     * @param string $name
     * @return bool Whether a hooks.php-bearing module directory exists
     */
    public function isInstalled(string $name): bool
    {
        try {
            $dir = $this->moduleDir($name);
        } catch (\Exception $e) {
            return false;
        }

        return is_dir($dir) && is_file($dir . '/hooks.php');
    }

    /**
     * @param string $name
     * @return bool Whether the directory exists at all (even without hooks.php)
     */
    public function directoryExists(string $name): bool
    {
        try {
            return is_dir($this->moduleDir($name));
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * @return array<int, string> Installed module directory names (sorted)
     */
    public function installedNames(): array
    {
        if (!is_dir($this->modulesDir)) {
            return [];
        }
        $entries = scandir($this->modulesDir);
        if ($entries === false) {
            return [];
        }
        $names = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if ($this->isInstalled($entry)) {
                $names[] = $entry;
            }
        }
        sort($names, SORT_STRING);

        return $names;
    }

    /**
     * @param string $name
     * @return array<string, mixed>|null Provenance marker, or null
     */
    public function readMarker(string $name): ?array
    {
        $dir = $this->moduleDir($name);

        return MarkerFile::read($dir);
    }
}