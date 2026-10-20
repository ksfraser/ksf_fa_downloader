# FA Module Downloader - Test Plan

## Document Information

| Field | Value |
|-------|-------|
| Document Title | Test Plan |
| Module | ksf_fa_downloader |
| Version | 1.1.0 |
| Author | KSF Development Team |
| Last Updated | September 2026 |

---

## 1. Test Overview

### 1.1 Scope

**In Scope (unit, `tests/Unit/`, PHPUnit 10 + ArrayDbAdapter/FAMock):**
- Target repository CRUD + unique-name enforcement
- Download history repository (append, newest-first, failure rows)
- Status derivation (marker-backed / history fallback / missing)
- Upgrade-check engine (states, enabled-target filtering, caching)
- View smoke rendering through bundled fallback components
- Bootstrap modules-dir resolution + `FA_MODULES_DIR` override

**In Scope (E2E against the live FA instance — see UAT Plan):**
- Target CRUD from the UI, search + download (zip/git), history page,
  upgrade check button + cron CLI.

**Out of Scope (unit):**
- Live network calls (github.com; all transport is double-injected)
- FA native install/activate (owned by FA core)
- Composer install inside downloaded modules

### 1.2 Tooling

`composer require-dev`: `phpunit/phpunit ^10`, `ksfraser/famock`.
Run: `vendor/bin/phpunit --no-coverage` (or with Xdebug on, plain
`vendor/bin/phpunit`). Expected green baseline: **32 tests / 89 assertions**.

---

## 2. Unit Test Cases

### 2.1 Repository — targets

#### TC-TGT-001: Insert assigns id and persists row
Class `TargetRepositoryTest::testInsertPersistsRowAndAssignsId`. Seed empty
`0_ksf_downloader_targets`; insert `SearchTarget`; assert id 1, `findAll` returns
1, stored row columns match.

#### TC-TGT-002: Empty optional columns stored as NULL
`testInsertStoresNullForEmptyOptionalColumns` — `search_pattern` and
`auth_value` become SQL `NULL`.

#### TC-TGT-003: Table name uses configured prefix
`testTableViewUsesConfiguredPrefix` — `tableName()` = `{TB_PREF}ksf_downloader_targets`
(under FAMock TB_PREF = `0_`).

#### TC-TGT-004: findById / findByName / miss
`testFindByIdAndByName`.

#### TC-TGT-005: Duplicate name rejected on insert
`testDuplicateNameIsRejected` — `DownloaderException` expected.

#### TC-TGT-006: Rename to existing name rejected on update
`testRenameToExistingNameIsRejected`.

#### TC-TGT-007: Update persists all mutable fields
`testUpdatePersistsAllMutableFields` — source type, base URL, disabled flag.

#### TC-TGT-008: Delete removes row
`testDeleteRemovesRow`.

### 2.2 Repository — history

#### TC-HIST-001: Record appends with sequence ids
`DownloadRepositoryTest::testRecordAppendsRowsWithSequenceIds`.

#### TC-HIST-002: Failed download persists status + error
`testRecordFailurePersistsStatusAndError`.

#### TC-HIST-003: Latest by module = highest id
`testLatestByModuleReturnsHighestId` (fallback null for unknown).

#### TC-HIST-004: findByModule filters + newest-first
`testFindByModuleFiltersAndSortsNewestFirst`.

#### TC-HIST-005: Distinct module names
`testDistinctModuleNames`.

### 2.3 Status & Upgrade Check

#### TC-STAT-001..004
`StatusServiceTest`: marker-backed status; installed-without-marker has no
ref; history fills ref fallback; summary unions disk + history.

#### TC-UPG-001..005
`UpgradeCheckServiceTest`: index collation + cache; disabled targets skipped;
upgrade detected on ref mismatch; up-to-date when equal; `not_checkable`
when a source has no ref semantics; `checkAll` covers installed + history.

### 2.4 UI + Composition

#### TC-UI-001..003
`ViewRenderTest`: Targets/Search/History views render (captured output);
`postedAction`/`postedDownload`/`postedCheck` parsing; history merge column.

#### TC-BOOT-001..003
`BootstrapTest`: default modules dir resolution; `FA_MODULES_DIR` override;
trailing-slash trim.

### 2.5 Support doubles

`tests/Unit/Support/`: `StubHttpClient` (scripted GET/download),
`FakeSource` (ModuleInfo list + `latestRef`), `FakeSourceFactory`
(per-target-name resolution, `*` fallback).

---

## 3. Integration Test Cases (manual, network + live FA)

| TC | Scenario | Steps | Expected |
|----|----------|-------|----------|
| TC-DL-001 | ZIP download path | Configure a github_user target; search a real repo; download; confirm extract + marker | module dir + `.ksf_fa_downloader.json` + history row `downloaded` |
| TC-DL-002 | Git transport | Use a target whose `downloadUrl()` is '' (non-GitHub host) | `git clone`/`archive` used; ref checked out |
| TC-DL-003 | Ref pinning | Download at a tag then at a commit | `ksf_downloader_downloads` rows carry the pinned ref_type/value |
| TC-DL-004 | Overwrite protection | Attempt download of an existing module dir | `DownloaderException` "already exists"; no clobber |
| TC-DL-005 | Failure history | Point target at an unreachable URL; search/download | `failed` row with `last_error`; page not crashed |
| TC-UPG-006 | Upgrade check button + CLI | History page "Check for Upgrades"; `php bin/check-upgrades.php` | identical result rows; CLI exit 0 (1 on errored check) |
| TC-HOOK-001 | `upgrade_module` hook | Invoke hook from another extension/cron | `UpgradeCheckService::checkAll()` array returned |

---

## 4. Traceability Matrix

| Requirement | Unit Test(s) | Integration TC(s) |
|-------------|--------------|--------------------|
| FR-TGT-001 | TC-TGT-001..008 | UAT-TGT-001 |
| FR-TGT-002 | TC-UPG-002 | UAT-SRCH-001 |
| FR-TGT-003 | (SourceFactory contract) | UAT-TGT-002 |
| FR-SRCH-001 | TC-UPG-001 | UAT-SRCH-001 |
| FR-SRCH-004 | TC-UPG-002 (resilience) | TC-DL-005 |
| FR-DL-001..003 | (transport via doubles) | TC-DL-001..005 |
| FR-REF-001 / 002 | TC-HIST-003 | TC-DL-003 / TC-DL-004 |
| FR-STAT-001 | TC-STAT-001..004 | UAT-STAT-001 |
| FR-HIST-001..003 | TC-HIST-001..005, TC-UI | UAT-STAT-001 |
| FR-AUTH-001 | — | UAT-SEC-001 |
| `upgrade_module` + CLI | TC-UPG-001..005 | TC-UPG-006, TC-HOOK-001 |

---

## 5. Revision History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.1.0 | Sep 2026 | KSF Development Team | Rewritten for the PSR-4 architecture: repo/service/UI unit suites, scripted source doubles, integration & hook scenarios; supersedes the v1.0 procedural test cases |
| 1.0.0 | May 2026 | KSF Development Team | Initial test plan |