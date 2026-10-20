# ksf_fa_downloader - FA Module Downloader

Discover, search, and download FrontAccounting modules from user-configured
sources into your FA `modules/` directory — with ref pinning, download
history, and upgrade checking.

## Overview

`ksf_fa_downloader` lets an FA administrator configure **search targets**
(URL + pattern + auth), **search** them live, **download** modules as ZIP or
git at a pinned branch/tag/commit, and **track** download/status history.
It is **download-only by design** — after downloading, use FA's native
**Setup > Module Administration** to install/activate a module.

## Features

### Search Targets (v1.1)
- CRUD configuration in `ksf_downloader_targets` (unique `name`)
- Five source types: `github_user`, `github_search`, `generic_listing`, `direct_repo`, `zip_dir`
- `direct_repo` works with GitHub **and GitLab** (public projects; self-hosted detected via the v4 project API)
- `zip_dir`: any web server directory serving `<module>.zip` files; the target's search pattern lists exact module names
- Per-target authentication: `none`, `bearer`, `basic`, or `gitlab_token`
- Credentials masked in the UI; never logged; env-var override recommended

### Search
- Live search against enabled targets via a front controller (`?view=search`)
- Results normalized: name, description, source URL, ref, installed status
- Rate-limit / per-target error surfacing without crashing the page

### Download
- ZIP archive from GitHub codeload / GitLab `/-/archive` endpoints (default) or **git** transport for other hosts
- Ref pinning: branch, tag, or commit
- Path-safe sanitization (`[A-Za-z0-9_\-]+`), single extraction directory
- Overwrite protection; explicit update path
- Per-module `.ksf_fa_downloader.json` marker (ref travels with the directory)
- Downloads are **snapshots by default** (zip archive, shallow clone, or
  shallow commit fetch — no `.git` history); the **full git history is
  opt-in** via a "Download full git history (development only)" checkbox

### History & Status
- `ksf_downloader_downloads` append-only history (newest first) with status/error
- Known Modules = modules-dir scan ∪ history (marker-backed ref fallback)

### Upgrade Checks
- History page "Check for Upgrades" button
- Cron CLI: `php modules/ksf_fa_downloader/bin/check-upgrades.php`
- Cross-module FA hook: `upgrade_module` → `UpgradeCheckService::checkAll()`
- Per-module state: `ok` | upgrade available | `not_checkable` |
  `installed_ref_unknown` | `error`

## Security

| Area | Mechanism |
|------|-----------|
| Page access | `$page_security = 'SA_OPEN'` + `add_access_extensions()` |
| Capabilities | `SS_FA_DOWNLOADER = 155 << 8`; `FA_DL_MANAGE` / `FA_DL_DOWNLOAD` / `FA_DL_VIEW` |
| Credentials | masked in forms, resolved via env at request time, never logged |
| Paths | module names sanitized; extraction confined under `modules/` |

## Installation

### Manual install
1. Copy `ksf_fa_downloader` to your FA `modules/` directory
2. Go to **Setup > Module Administration** and **Install**
3. Access: **Setup > FA Module Downloader** (Targets / Search / Status)
4. Configure at least one search target, then search and download modules

### Via Composer (if using ksf_Infrastructure)
```bash
composer require ksfraser/ksf_fa_downloader
```

## Usage

1. **Search Targets** — add a target (e.g. `github_user`, base_url
   `https://api.github.com/users/ksfraser`, pattern `ksf_FA_*`)
2. **Search** — run a search, confirm the results and installed status
3. **Download** — click Download (optionally tick "full git history" only when
   a development checkout needs the history); module lands in `modules/<name>/`
   with a marker file, and a history row is recorded
4. **Status** — review Known Modules + Recent Downloads; run upgrade checks
5. **Install** — activate via **Setup > Module Administration** (FA core)

## Requirements

- FrontAccounting 2.4+ (runtime PHP 7.3+ floor; FA ships 7.4)
- PHP ext-curl, ext-zip; optional ext-mysqli (cron CLI) and `git` binary
- Optional: `GITHUB_TOKEN` env var (per-target `<TARGET_NAME>_TOKEN` also supported)
- Tests: PHPUnit ^10 + `ksfraser/famock` (dev)

## File Structure

```
ksf_fa_downloader/
├── hooks.php                        # FA hook class (install_options/access/activate/upgrade_module)
├── pages/
│   └── controller.php               # Front controller (?view=targets|search|history)
├── bin/
│   └── check-upgrades.php           # Cron/CLI upgrade check (mysqli adapter)
├── src/Ksfraser/FADownloader/
│   ├── Bootstrap.php                # Composition root (lazy singletons)
│   ├── Contract/                    # DbAdapter, HttpClient, Source, AuthStrategy
│   ├── Db/                          # FaDbAdapter (native db_*), ArrayDbAdapter (tests), CliMysqliDbAdapter
│   ├── Model/                       # SearchTarget, DownloadRecord, ModuleInfo
│   ├── Repository/                  # TargetRepository, DownloadRepository
│   ├── Auth/                        # NoneAuth, BearerAuth, BasicAuth, AuthFactory
│   ├── Http/                        # CurlHttpClient
│   ├── Source/                      # GitHub/Search/GenericListing/DirectRepo + SourceFactory
│   ├── Service/                     # ModuleScanner, ModuleDownloader, StatusService, UpgradeCheckService
│   ├── UI/                          # Form, SimpleTable, MasterTable, Messages + 3 views
│   └── Util/                        # ModuleName, Refs, Git, MarkerFile
├── sql/
│   ├── 01_fa_download_targets.sql   # Target configuration (0_ prefix)
│   └── 02_fa_downloads.sql          # Download history/status (0_ prefix)
├── tests/
│   ├── bootstrap.php
│   ├── Unit/                        # Repository/Service/UI/Bootstrap suites + Support doubles
│   └── Integration/                 # Live-mysqli contract suite (needs a scratch DB)
├── ProjectDcs/                      # BRS, FRS, RTM, Test Plan, UAT Plan, Use Case, Architecture
└── composer.json                    # PSR-4 Ksfraser\FADownloader\ -> src/...
```

## Testing

```bash
composer install
vendor/bin/phpunit --no-coverage
```

Green baseline: **52 tests / 140 assertions** (PHPUnit 10.x, unit suite).

The live-mysqli adapter contract suite needs a disposable scratch database and
runs separately, so a green unit run never hides it:

```bash
mysql -e "CREATE DATABASE fa_downloader_test"
FA_DL_TEST_DB_HOST=127.0.0.1 FA_DL_TEST_DB_PORT=3306 \
FA_DL_TEST_DB_USER=root FA_DL_TEST_DB_PASS= \
FA_DL_TEST_DB_NAME=fa_downloader_test \
vendor/bin/phpunit -c phpunit.integration.xml
```

## Notes

- SQL uses hardcoded `0_` prefix (FA `db_import` does not resolve `@TB_PREF@`);
  PHP resolves `TB_PREF` at runtime
- Zip downloads (codeload) carry no auth headers
- Downloaded modules appear in FA's native module installer