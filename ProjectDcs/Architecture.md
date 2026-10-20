# FA Module Downloader - Architecture

## Document Information

| Field | Value |
|-------|-------|
| Document Title | Technical Architecture Specification |
| Module | ksf_fa_downloader |
| Version | 1.1.0 |
| Author | KSF Development Team |
| Last Updated | September 2026 |

---

## 1. Architecture Overview

### 1.1 Design Philosophy

`ksf_fa_downloader` is a FrontAccounting extension that lets administrators
**discover, search, download, and track** FA modules from **user-configured
sources** ("search targets"). It is download-only by design: FA's native
Module Administration owns install/activate. The v1.1 rewrite replaced the v1
hardcoded `ksfraser` GitHub/Packagist list with a full DI-friendly PSR-4 stack
behind a front controller, following the KSF module conventions (PHP 7.3
floor, `declare(strict_types=1)`, SOLID/SRP, traits over inheritance, tests
over `ArrayDbAdapter`/FAMock).

### 1.2 Module Structure

```
ksf_fa_downloader/
├── hooks.php                        # FA hook class (install_options/access/activate/upgrade_module)
├── pages/
│   └── controller.php               # Front controller (?view=targets|search|history)
├── bin/
│   └── check-upgrades.php           # Cron/CLI upgrade check (mysqli adapter)
├── src/
│   └── Ksfraser/FADownloader/
│       ├── Bootstrap.php            # Composition root (lazy singletons)
│       ├── Contract/                # DbAdapter, HttpClient, Source, AuthStrategy interfaces
│       ├── Db/                      # FaDbAdapter, ArrayDbAdapter, CliMysqliDbAdapter
│       ├── Model/                   # SearchTarget, DownloadRecord, ModuleInfo
│       ├── Repository/              # TargetRepository, DownloadRepository (+ SqlHelperTrait)
│       ├── Auth/                    # NoneAuth, BearerAuth, BasicAuth, AuthFactory
│       ├── Http/                    # CurlHttpClient
│       ├── Source/                  # github_user/search/generic_listing/direct_repo + SourceFactory
│       ├── Service/                 # ModuleScanner, ModuleDownloader, StatusService, UpgradeCheckService
│       ├── UI/                      # Form, SimpleTable, MasterTable, Messages, Targets/Search/History View
│       └── Util/                    # ModuleName, Refs, Git, MarkerFile
├── sql/
│   ├── 01_fa_download_targets.sql   # Target configuration
│   └── 02_fa_downloads.sql          # Download history/status
├── tests/
│   ├── bootstrap.php
│   └── Unit/                        # Repository/Service/UI/Upgrade-check suites + Support doubles
├── ProjectDcs/                      # BRS, FRS, RTM, Test Plan, UAT Plan, Use Case, Architecture
└── composer.json                    # PSR-4 Ksfraser\FADownloader\ -> src/...
```

### 1.3 Component Architecture

```
                       FrontAccounting (FA core)
                                    │
              ┌─────────────────────┴──────────────────────┐
              │               hooks.php (hook class)        │
              │  install_options  → System > Setup entries   │
              │  install_access   → SS_FA_DOWNLOADER + caps  │
              │  activate_extension → update_databases(sql/) │
              │  upgrade_module   → UpgradeCheckService      │
              └─────────────────────┬──────────────────────┘
                                    │
         ┌──────────────────────────┴──────────────────────────┐
         │                 pages/controller.php                │
         │  SA_OPEN + add_access_extensions(); capability gates │
         │  POST: save_target|edit_*/delete_*|download_*        │
         │  GET : view=targets|search|history                   │
         └──────────────────────────┬──────────────────────────┘
                                    │
              ┌─────────────────────┴─────────────────────┐
              │             Bootstrap (composition root)  │
              │  db(TB_PREF), scanner(modules dir),       │
              │  targets/downloads repos, downloader,     │
              │  upgrades, httpClient/authFactory/        │
              │  sourceFactory, 3 views                    │
              └──────┬─────────────────────────┬──────────┘
                     │                         │
        ┌────────────▼───────────┐   ┌─────────▼─────────────┐
        │  Repository layer       │   │   Service layer        │
        │  TargetRepository       │   │   ModuleScanner        │
        │  DownloadRepository     │   │   ModuleDownloader     │
        │  (SqlHelperTrait SQL)   │   │   StatusService        │
        │                         │   │   UpgradeCheckService  │
        │  DbAdapterInterface ◄───┼───┤  (SourceFactory →      │
        │   • FaDbAdapter (FA)    │   │    GitHub*Source,      │
        │   • ArrayDbAdapter      │   │    GenericListing,     │
        │     (tests)             │   │    DirectRepo)         │
        │   • CliMysqli (cron)    │   └───────┬───────────────┘
        └─────────────────────────┘           │
                                    ┌────────▼───────────────┐
                                    │  UI views (SRP)        │
                                    │  Form/SimpleTable/     │
                                    │  MasterTable/Messages │
                                    └────────────────────────┘
```

---

## 2. Key Architectural Decisions

### 2.1 FA runtime uses native `db_*` only

All database access inside FA flows through `DbAdapterInterface`
(`fetchAssoc`-style: `escape`, `query`, `fetchAll`, `fetchOne`, `lastInsertId`).
The FA runtime injects **`FaDbAdapter`**, which delegates every call to FA's
procedural `db_query`/`db_escape`/`db_fetch_assoc`/`db_insert_id` — no PDO, no
raw mysqli. `ArrayDbAdapter` is an in-memory double for tests that understands
only the narrow SQL dialect the repositories emit (single-row insert/update,
equality/`IS NULL` WHERE). `CliMysqliDbAdapter` is used solely by the cron CLI
where no FA session exists.

### 2.2 Front controller + SRP views

One entry page `pages/controller.php` routes on `view` and interprets POSTed
actions. Rendering is delegated to SRP view classes (`TargetsView`,
`SearchView`, `HistoryView`) that emit through the `Form`/`SimpleTable`/
`Messages` components; `MasterTable` prefers the shared
`Ksfraser\Frontaccounting\HTML\MasterSummaryTable` when autoloadable and falls
back to the bundled `SimpleTable` so the module stays standalone.

### 2.3 `upgrade_module` cross-module hook + cron CLI

`hooks_ksf_fa_downloader::upgrade_module()` answers the FA cross-module hook
with `UpgradeCheckService::checkAll()`. The identical engine is wired to the
History page "Check for Upgrades" button and to `bin/check-upgrades.php` for
cron. Each result row carries `module_name`, installed/latest refs, and a
`state` in {`ok`, `not_checkable`, `installed_ref_unknown`, `error`}.

### 2.4 Auth scoping & token precedence

Auth strategies are per-target (`none`/`bearer`/`basic`). Token resolution
priority: `<TARGET_NAME>_TOKEN` env → `GITHUB_TOKEN` env → configured
`auth_value`. Zip downloads (codeload) deliberately carry **no** auth headers.

### 2.5 Status = DB history ∪ modules-dir scan

`StatusService` unions `ksf_downloader_downloads` history with a `ModuleScanner` pass over
`modules/`, reading the `.ksf_fa_downloader.json` marker (ref travels with the
directory and survives DB loss). The same union feeds the upgrade checker.

---

## 3. Database Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `ksf_downloader_targets` | Search-target config | id, name (unique), source_type, base_url, search_pattern, auth_type, auth_value, enabled |
| `ksf_downloader_downloads` | Append-only download log | id, target_id, module_name, source_url, ref_type, ref_value, extraction_path, status (downloaded/failed), downloaded_at, last_error |

Tables are created with the hardcoded `0_` prefix in `sql/` (FA `db_import`
does not resolve `@TB_PREF@`); PHP resolves `TB_PREF` at runtime.

---

## 4. Security Model

| Area | Mechanism |
|------|-----------|
| Page access | `$page_security = 'SA_OPEN'` (logged-in FA users) + `add_access_extensions()` |
| Capabilities | `SS_FA_DOWNLOADER = 155 << 8`; areas `FA_DL_MANAGE` (targets CRUD), `FA_DL_DOWNLOAD` (search/download), `FA_DL_VIEW` (history/upgrade check); mutating actions gated via `user_check_access()` |
| Module names | `ModuleName::sanitize()` — `[A-Za-z0-9_\-]+` only; extraction confined under `modules/` |
| Credentials | `auth_value` stored behind FA login; masked (`********`) in forms; tokens never logged/rendered; env-var override recommended |

---

## 5. Dependencies

| Dependency | Purpose | Notes |
|------------|---------|-------|
| PHP ≥ 7.3 | Runtime floor | composer platform pinned 7.3.21 |
| ext-curl | HTTP + downloads | PHP 8 bundles |
| ext-zip | ZIP extraction | |
| ext-mysqli | CLI adapter | cron/CLI only |
| git binary | git transport + ls-remote | optional (zip path is the default) |
| ksf-fa-common | Shared HTML `MasterSummaryTable` | optional; bundled `SimpleTable` fallback |
| FAMock + PHPUnit (dev) | Tests | tests only |

---

## 6. Testing

PHPUnit 10 over a `tests/bootstrap.php` that loads Composer autoload + FAMock,
exercising:
- Repository CRUD against `ArrayDbAdapter` (table prefix `0_`).
- `StatusService`/`UpgradeCheckService` against scratch modules dirs + marker
  files and scripted `FakeSource`/`FakeSourceFactory`/`StubHttpClient` doubles.
- View smoke renders through the bundled fallback components.
- `Bootstrap` modules-dir resolution + `FA_MODULES_DIR` override.

Run: `vendor/bin/phpunit --no-coverage` (32 tests / 89 assertions as of 1.1.0).

---

## 7. Revision History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.1.0 | Sep 2026 | KSF Development Team | PSR-4 rewrite: front controller + SRP UI views, configured search targets (4 source types), zip/git downloads with ref pinning, `ksf_downloader_targets`/`ksf_downloader_downloads` persistence, marker file, status/upgrade-check service (`upgrade_module` hook + cron CLI), capability-based security |
| 1.0.0 | May 2026 | KSF Development Team | Initial specification: hardcoded ksfraser module list, single download page (`pages/download.php`, `includes/`) |