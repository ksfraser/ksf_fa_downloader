<?php
/**
 * ksf_fa_downloader — front controller.
 *
 * Single entry for the three module pages (targets / search / history). POSTs
 * are interpreted into actions against the services (CRUD targets, run a
 * source search, download a module, trigger an upgrade check); GETs render the
 * active view. Markup lives only in the UI layer, never here.
 *
 * Page URLs (FA extension layout):
 *   <base>/modules/ksf_fa_downloader/pages/controller.php?view=targets
 *   <base>/modules/ksf_fa_downloader/pages/controller.php?view=search
 *   <base>/modules/ksf_fa_downloader/pages/controller.php?view=history
 *
 * Security: the page is accessible to any logged-in session (SA_OPEN) and
 * mutating actions additionally require the FA_DL_MANAGE / FA_DL_DOWNLOAD
 * capabilities registered in hooks.php.
 *
 * Runtime is PHP 7.3.
 *
 * @package Ksfraser\FADownloader\Pages
 * @since 1.1.0
 */

declare(strict_types=1);

namespace Ksfraser\FADownloader\Pages;

use Ksfraser\FADownloader\Bootstrap;
use Ksfraser\FADownloader\Exception\DownloaderException;
use Ksfraser\FADownloader\Model\ModuleInfo;
use Ksfraser\FADownloader\Model\SearchTarget;
use Ksfraser\FADownloader\UI\Messages;

chdir(dirname(__DIR__));

$vendorAutoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($vendorAutoload)) {
    $vendorAutoload = __DIR__ . '/../../vendor/autoload.php';
}
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
}

// Security area MUST be set before session.inc is included.
// Resolve FA webroot from __DIR__ (pages -> ksf_fa_downloader -> modules -> webroot)
// so it is unaffected by the chdir() above.
$page_security = 'SA_OPEN';
$path_to_root = dirname(__DIR__, 3);
include_once($path_to_root . "/includes/session.inc");
// UI helpers (hidden/end_form/etc.) are not part of session.inc; FA pages
// include ui.inc explicitly after the session.
include_once($path_to_root . "/includes/ui.inc");

// Makes user_check_access() aware of extension security areas (FA_DL_*).
add_access_extensions();

$boot = new Bootstrap();
$targetsView = $boot->targetsView();
$searchView = $boot->searchView();
$historyView = $boot->historyView();

$hasCap = function (string $code): bool {
    return !function_exists('user_check_access') || \user_check_access($code);
};

/**
 * Client-side pattern filter on top of what the source already matched.
 *
 * @param array<int, ModuleInfo> $modules
 * @param string                 $pattern
 * @return array<int, ModuleInfo>
 */
$filterResults = function (array $modules, string $pattern): array {
    if ($pattern === '') {
        return $modules;
    }
    $needle = strtolower($pattern);
    $filtered = [];
    foreach ($modules as $module) {
        if (strpos(strtolower($module->getName()), $needle) !== false
            || strpos(strtolower($module->getDescription()), $needle) !== false) {
            $filtered[] = $module;
        }
    }

    return $filtered;
};

$view = (string) ($_POST['view'] ?? ($_GET['view'] ?? 'targets'));
if (!in_array($view, ['targets', 'search', 'history'], true)) {
    $view = 'targets';
}

// ---------------------------------------------------------------------------
// POST action handlers (notices are emitted before page() renders).
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($view === 'targets') {
        $rowAction = $targetsView->postedAction($_POST);

        if ($rowAction !== null) {
            if ($rowAction['action'] === 'delete') {
                if (!$hasCap('FA_DL_MANAGE')) {
                    Messages::error(_('You do not have permission to delete download targets.'));
                } else {
                    try {
                        $boot->targets()->delete((int) $rowAction['id']);
                        $targetsView->refresh();
                        Messages::notify(_('Download target deleted.'));
                    } catch (DownloaderException $e) {
                        Messages::error($e->getMessage());
                    }
                }
            } else {
                $editing = $boot->targets()->findById((int) $rowAction['id']);
                if ($editing !== null) {
                    $targetsView->setEditing($editing);
                }
            }
        }

        if (isset($_POST['save_target'])) {
            if (!$hasCap('FA_DL_MANAGE')) {
                Messages::error(_('You do not have permission to manage download targets.'));
            } else {
                try {
                    $target = controllerParseTarget($_POST, $boot->targets());
                    if ($target->getId() > 0) {
                        $boot->targets()->update($target);
                        Messages::notify(sprintf(_('Download target "%s" updated.'), $target->getName()));
                    } else {
                        $boot->targets()->insert($target);
                        Messages::notify(sprintf(_('Download target "%s" added.'), $target->getName()));
                    }
                    $targetsView->setEditing(null);
                } catch (DownloaderException $e) {
                    Messages::error($e->getMessage());
                }
            }
        }
    }

    if ($view === 'search') {
        $targetId = (int) ($_POST['target_id'] ?? 0);
        $pattern = trim((string) ($_POST['pattern'] ?? ''));

        $searchView->setTargetId($targetId);
        $searchView->setPattern($pattern);
        controllerHydrateSearch($searchView, $_SESSION['ksf_fa_download_search'] ?? null, $targetId);

        $isSearchRequest = isset($_POST['search']) || array_key_exists('target_id', $_POST);
        if ($isSearchRequest) {
            if (!$hasCap('FA_DL_DOWNLOAD')) {
                Messages::error(_('You do not have permission to search/download modules.'));
            } else {
                $target = $searchView->searchTarget();
                if ($target === null) {
                    Messages::error(_('Select an enabled download target.'));
                } else {
                    try {
                        $source = $boot->sourceFactory()->create($target);
                        $results = $filterResults($source->search(), $pattern);
                        $_SESSION['ksf_fa_download_search'] = [
                            'target_id' => $target->getId(),
                            'modules' => controllerEncodeResults($results),
                        ];
                        $searchView->setResults($results);
                    } catch (DownloaderException $e) {
                        Messages::error($e->getMessage());
                    }
                }
            }
        }

        $downloadModule = $searchView->postedDownload($_POST);
        if ($downloadModule !== null) {
            if (!$hasCap('FA_DL_DOWNLOAD')) {
                Messages::error(_('You do not have permission to download modules.'));
            } else {
                $target = $searchView->searchTarget();
                if ($target === null) {
                    Messages::error(_('The download target is missing or disabled.'));
                } else {
                    $fullHistory = $searchView->postedFullHistory($_POST);
                    try {
                        $boot->downloader()->download($target, $downloadModule, '', '', $fullHistory);
                        Messages::notify(sprintf(_('Module "%s" downloaded.'), $downloadModule->getName()));
                    } catch (DownloaderException $e) {
                        Messages::error($e->getMessage());
                    }
                }
            }
        }
    }

    if ($view === 'history' && $historyView->postedCheck($_POST)) {
        if (!$hasCap('FA_DL_VIEW')) {
            Messages::error(_('You do not have permission to check for upgrades.'));
        } else {
            try {
                $historyView->setUpgradeResults($boot->upgrades()->checkAll());
            } catch (DownloaderException $e) {
                Messages::error($e->getMessage());
            }
        }
    }
}

// ---------------------------------------------------------------------------
// Render
// ---------------------------------------------------------------------------
page(_('FA Module Downloader'), false, false, '', '');

switch ($view) {
    case 'search':
        $searchView->render();
        break;
    case 'history':
        $historyView->render();
        break;
    default:
        $targetsView->render();
        break;
}

end_page();

/**
 * @param array<string, mixed>                    $post
 * @param \Ksfraser\FADownloader\Repository\TargetRepository $targets
 * @return SearchTarget
 * @throws DownloaderException On invalid input.
 */
function controllerParseTarget(array $post, $targets): SearchTarget
{
    $id = (int) ($post['target_id'] ?? 0);
    $name = trim((string) ($post['name'] ?? ''));
    $sourceType = (string) ($post['source_type'] ?? 'github_user');
    $baseUrl = trim((string) ($post['base_url'] ?? ''));
    $searchPattern = trim((string) ($post['search_pattern'] ?? ''));
    $authType = (string) ($post['auth_type'] ?? 'none');
    $authValue = trim((string) ($post['auth_value'] ?? ''));
    $enabled = isset($post['enabled']);

    if ($name === '') {
        throw new DownloaderException(_('A target name is required.'));
    }
    if (!in_array($sourceType, SearchTarget::SOURCE_TYPES, true)) {
        throw new DownloaderException(_('The chosen source type is not supported.'));
    }
    if (!in_array($authType, SearchTarget::AUTH_TYPES, true)) {
        throw new DownloaderException(_('The chosen auth type is not supported.'));
    }
    if ($authType === 'none') {
        $authValue = '';
    }

    // Masked token placeholder on edit: keep the stored value.
    if ($id > 0 && $authValue === '********' && $authType !== 'none') {
        $existing = $targets->findById($id);
        if ($existing !== null) {
            $authValue = $existing->getAuthValue();
        }
    }

    return new SearchTarget($id, $name, $sourceType, $baseUrl, $searchPattern, $authType, $authValue, $enabled);
}

/**
 * Rebuild the search view results from the session cache (same target).
 *
 * @param \Ksfraser\FADownloader\UI\SearchView   $searchView
 * @param array<string, mixed>|null              $cached
 * @param int                                    $targetId
 * @return void
 */
function controllerHydrateSearch($searchView, ?array $cached, int $targetId): void
{
    if ($cached === null || !is_array($cached)) {
        return;
    }
    if ((int) ($cached['target_id'] ?? 0) !== $targetId || !isset($cached['modules']) || !is_array($cached['modules'])) {
        return;
    }
    $modules = [];
    foreach ($cached['modules'] as $entry) {
        $module = ModuleInfo::fromArray($entry);
        if ($module !== null) {
            $modules[] = $module;
        }
    }
    $searchView->setResults($modules);
}

/**
 * @param array<int, ModuleInfo> $results
 * @return array<int, array<string, string>>
 */
function controllerEncodeResults(array $results): array
{
    $encoded = [];
    foreach ($results as $module) {
        $encoded[] = $module->toArray();
    }

    return $encoded;
}