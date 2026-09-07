# RTM.md - ksf_fa_downloader (Requirements Traceability Matrix)

## Document Information
- **Module**: ksf_fa_downloader
- **Version**: 1.1.0
- **Date**: 2026-09-05
- **Status**: Implemented
- **Author**: KSF Development Team

---

## 1. Overview

`ksf_fa_downloader` lets an FA administrator configure **search targets**
(URL + pattern + auth), **search** them live, **download** modules as ZIP or
git at a pinned ref, and **track** download/status history. Requirement IDs
follow the Functional Requirements v1.1.0 prefixes (FR-TGT / FR-SRCH / FR-DL /
FR-REF / FR-STAT / FR-HIST / FR-AUTH). Traceability is to unit tests
(`tests/Unit/`) and the E2E verification scenarios in the UAT Plan.

---

## 2. Traceability Matrix

| FR ID | Requirement (summary) | Implementation | Unit Test(s) | E2E / UAT |
|-------|-----------------------|----------------|--------------|-----------|
| FR-TGT-001 | Manage search targets (CRUD + unique name) | `TargetRepository` + `TargetsView` | TargetRepositoryTest (insert/update/delete/duplicate) | UAT-TGT-001 |
| FR-TGT-002 | Interpret source types from base_url + pattern | `SourceFactory` + 4 source classes | UpgradeCheckServiceTest (latestIndex/disabled) | UAT-SRCH-001 |
| FR-TGT-003 | Per-target authentication | `AuthFactory` + NoneAuth/BearerAuth/BasicAuth | (Auth factory covered via SourceFactory contract) | UAT-TGT-002 |
| FR-SRCH-001 | Run live search against enabled targets | `SourceInterface::search()` + `SearchView` | UpgradeCheckServiceTest::testLatestIndexCollates | UAT-SRCH-001 |
| FR-SRCH-002 | Query construction per source type | GitHub/GenericListing/DirectRepo sources | (Scripted sources in test doubles) | UAT-SRCH-001 |
| FR-SRCH-003 | Filter/sort result handling | Pattern passed to source; results normalized to ModuleInfo; status column per row | ViewRenderTest::testSearchViewRenders | UAT-SRCH-001 |
| FR-SRCH-004 | Rate-limit & per-target error surfacing | `DownloaderException`/`HttpException`, per-target catch in `UpgradeCheckService::latestIndex()` | UpgradeCheckServiceTest (resilience) | UAT-ERR-001 |
| FR-DL-001 | Download as ZIP archive + extract | `ModuleDownloader` (zip transport + stage/invariant) | — (integration; see TC-DL) | UAT-DL-001 |
| FR-DL-002 | Download via git (clone/archive, ref pin) | `Util\Git::cloneRef/checkoutRef`, `ModuleDownloader` fallback | — (integration; git binary) | UAT-DL-002 |
| FR-DL-003 | Sanitization & path safety | `ModuleName::sanitize` + `Refs::validate` | TargetRepositoryTest (name round-trip), module-name validation | UAT-SEC-001 |
| FR-REF-001 | Pin branch/tag/commit at download | `Refs::validate` + transport refs | DownloadRepositoryTest (ref round-trip) | UAT-DL-001 |
| FR-REF-002 | Explicit update of a module ref | Overwrite protection (`directoryExists` guard) in `ModuleDownloader::download` | — (manual E2E) | UAT-DL-003 |
| FR-STAT-001 | Status = DB history + modules-dir scan | `StatusService` (marker + latest record) | StatusServiceTest (all 4 cases) | UAT-STAT-001 |
| FR-STAT-002 | Status embedded in search results | `SearchView` installed column via `ModuleScanner::isInstalled` | ViewRenderTest::testSearchViewRenders | UAT-STAT-001 |
| FR-HIST-001 | Download history page (columns, newest first) | `DownloadRepository::findAll` + `HistoryView` | DownloadRepositoryTest (order/newest), ViewRenderTest::testHistoryView | UAT-STAT-001 |
| FR-HIST-002 | History actions (re-download / delete record) | (record-level actions via History UI) | ViewRenderTest::testHistoryViewPostedCheck | UAT-STAT-001 |
| FR-HIST-003 | `.ksf_fa_downloader.json` marker file | `Util\MarkerFile` write/read | StatusServiceTest (marker-backed status) | UAT-STAT-001 |
| FR-AUTH-001 | Auth scoped per request, none/bearer/basic only | `AuthStrategyInterface` implementations | — (lib contract) | UAT-SEC-001 |

Additional traceability points beyond the v1.1 FRS:

| Concern | Implementation | Unit Test(s) |
|---------|----------------|--------------|
| `upgrade_module` hook + upgrade check engine | `UpgradeCheckService` (`ok`/`not_checkable`/`installed_ref_unknown`/`error`) | UpgradeCheckServiceTest |
| Composition root / modules-dir resolution | `Bootstrap` (+ `FA_MODULES_DIR` override) | BootstrapTest |
| DB adapter backtick/WHERE fidelity | `ArrayDbAdapter` | All repository tests |
| View rendering (fallback components) | `Form`/`SimpleTable`/`MasterTable`/`Messages` | ViewRenderTest |

---

## 3. Implementation Status Legend

- **Implemented** — covered by unit tests and/or E2E verification.
- **Verified (E2E)** — unit-tested plus manually verified against the live FA
  instance (see UAT Plan pass criteria; to be recorded at sign-off).

Note: FR-SRCH-003 client-side sorting/filtering is partially realized — pattern
filtering happens server-side at the source; the v1.1 UI exposes the source
pattern and per-row status rather than a client-side sort/filter bar. This
deviation is tracked for a follow-up release.

---

*Document Version: 1.1.0*
*Last Updated: 2026-09-05*