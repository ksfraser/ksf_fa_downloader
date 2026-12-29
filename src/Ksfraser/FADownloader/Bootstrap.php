<?php
/**
 * Bootstrap — composition root for the FA module downloader UI stack.
 *
 * Wires the PSR-4 services behind the front controller and the `upgrade_module`
 * hook using constructor injection. Inside FA the DbAdapterInterface resolves to
 * FaDbAdapter (native `db_*` per the KSF hard rule); tests/CLI can inject an
 * ArrayDbAdapter. The FA modules directory is resolved relative to this file
 * (`<root>/modules/<name>/src/Ksfraser/FADownloader` -> `<root>/modules`), with
 * a FA_MODULES_DIR env override for cron/testing.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader;

use Ksfraser\FADownloader\Auth\AuthFactory;
use Ksfraser\FADownloader\Contract\DbAdapterInterface;
use Ksfraser\FADownloader\Db\FaDbAdapter;
use Ksfraser\FADownloader\Http\CurlHttpClient;
use Ksfraser\FADownloader\Repository\DownloadRepository;
use Ksfraser\FADownloader\Repository\TargetRepository;
use Ksfraser\FADownloader\Service\ModuleDownloader;
use Ksfraser\FADownloader\Service\ModuleScanner;
use Ksfraser\FADownloader\Service\StatusService;
use Ksfraser\FADownloader\Service\UpgradeCheckService;
use Ksfraser\FADownloader\Source\SourceFactory;
use Ksfraser\FADownloader\UI\HistoryView;
use Ksfraser\FADownloader\UI\SearchView;
use Ksfraser\FADownloader\UI\TargetsView;

final class Bootstrap
{
    /** @var string */
    private $modulesDir;

    /** @var DbAdapterInterface */
    private $db;

    /** @var CurlHttpClient|null */
    private $httpClient;

    /** @var AuthFactory|null */
    private $authFactory;

    /** @var SourceFactory|null */
    private $sourceFactory;

    /** @var TargetRepository|null */
    private $targets;

    /** @var DownloadRepository|null */
    private $downloads;

    /** @var ModuleScanner|null */
    private $scanner;

    /** @var StatusService|null */
    private $status;

    /** @var ModuleDownloader|null */
    private $downloader;

    /** @var UpgradeCheckService|null */
    private $upgrades;

    /**
     * Absolute path of the FA modules directory.
     *
     * @return string
     */
    public static function modulesDir(): string
    {
        $env = getenv('FA_MODULES_DIR');
        if (is_string($env) && $env !== '') {
            return rtrim($env, '/');
        }

        return dirname(__DIR__, 4);
    }

    /**
     * @param string|null           $modulesDir Overrides the FA modules directory
     * @param DbAdapterInterface|null $db         Overrides the DB adapter (tests)
     */
    public function __construct(?string $modulesDir = null, ?DbAdapterInterface $db = null)
    {
        $this->modulesDir = $modulesDir !== null ? rtrim($modulesDir, '/') : self::modulesDir();
        $this->db = $db !== null ? $db : new FaDbAdapter();
    }

    /**
     * @return DbAdapterInterface
     */
    public function db(): DbAdapterInterface
    {
        return $this->db;
    }

    /**
     * @return CurlHttpClient
     */
    public function httpClient(): CurlHttpClient
    {
        if ($this->httpClient === null) {
            $this->httpClient = new CurlHttpClient();
        }

        return $this->httpClient;
    }

    /**
     * @return AuthFactory
     */
    public function authFactory(): AuthFactory
    {
        if ($this->authFactory === null) {
            $this->authFactory = new AuthFactory();
        }

        return $this->authFactory;
    }

    /**
     * @return SourceFactory
     */
    public function sourceFactory(): SourceFactory
    {
        if ($this->sourceFactory === null) {
            $this->sourceFactory = new SourceFactory($this->httpClient(), $this->authFactory());
        }

        return $this->sourceFactory;
    }

    /**
     * @return TargetRepository
     */
    public function targets(): TargetRepository
    {
        if ($this->targets === null) {
            $this->targets = new TargetRepository($this->db);
        }

        return $this->targets;
    }

    /**
     * @return DownloadRepository
     */
    public function downloads(): DownloadRepository
    {
        if ($this->downloads === null) {
            $this->downloads = new DownloadRepository($this->db);
        }

        return $this->downloads;
    }

    /**
     * @return ModuleScanner
     */
    public function scanner(): ModuleScanner
    {
        if ($this->scanner === null) {
            $this->scanner = new ModuleScanner($this->modulesDir);
        }

        return $this->scanner;
    }

    /**
     * @return StatusService
     */
    public function status(): StatusService
    {
        if ($this->status === null) {
            $this->status = new StatusService($this->scanner(), $this->downloads());
        }

        return $this->status;
    }

    /**
     * @return ModuleDownloader
     */
    public function downloader(): ModuleDownloader
    {
        if ($this->downloader === null) {
            $this->downloader = new ModuleDownloader(
                $this->httpClient(),
                $this->scanner(),
                $this->downloads(),
                $this->sourceFactory()
            );
        }

        return $this->downloader;
    }

    /**
     * @return UpgradeCheckService
     */
    public function upgrades(): UpgradeCheckService
    {
        if ($this->upgrades === null) {
            $this->upgrades = new UpgradeCheckService(
                $this->scanner(),
                $this->downloads(),
                $this->targets(),
                $this->sourceFactory()
            );
        }

        return $this->upgrades;
    }

    /**
     * @return TargetsView
     */
    public function targetsView(): TargetsView
    {
        return new TargetsView($this->targets());
    }

    /**
     * @return SearchView
     */
    public function searchView(): SearchView
    {
        return new SearchView($this->targets(), $this->scanner(), $this->sourceFactory());
    }

    /**
     * @return HistoryView
     */
    public function historyView(): HistoryView
    {
        return new HistoryView($this->status(), $this->downloads());
    }
}