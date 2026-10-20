# FA Module Downloader - UAT Plan

## Document Information

| Field | Value |
|-------|-------|
| Document Title | User Acceptance Testing Plan |
| Module | ksf_fa_downloader |
| Version | 1.1.0 |
| Author | KSF Development Team |
| Last Updated | September 2026 |

---

## 1. UAT Overview

### 1.1 Purpose

Validate that `ksf_fa_downloader` enables an FA administrator to configure
search targets, discover and download modules at a pinned ref, and review
download/status history — end to end on the live FA instance
(http://192.168.1.102:8080; user `opencode` / `opencode`).

### 1.2 Success Criteria

- Target CRUD works from the UI and persists across sessions
- Search runs against enabled targets and returns normalized results
- Downloads (zip and/or git) land in `modules/` with a marker file + history
- Status/history and upgrade checks reflect reality
- Mutating actions are gated by capability (`FA_DL_MANAGE` / `FA_DL_DOWNLOAD` /
  `FA_DL_VIEW`)

### 1.3 Deployed Environment

- Module synced into `/var/www/html/modules/ksf_fa_downloader` (via `cp`)
- FA instance runs Apache mod_php 7.4, DB `ksf_fa` with `tbpref 0_`
- Module activated under Setup > Module Administration

---

## 2. Test Scenarios

### 2.1 Scenario: UAT-TGT-001 — Configure Search Targets

**Priority:** Critical &nbsp; **Capability:** FA_DL_MANAGE

**Pre-conditions:** Module installed + activated; admin logged in.

**Test Steps:**
1. Navigate to Setup > FA Module Downloader > Search Targets
2. Add target: name `KSF GitHub`, source_type `github_user`,
   base_url `https://api.github.com/users/ksfraser`, pattern `ksf_FA*`,
   auth none, enabled.
3. Save; confirm it appears in the list.
4. Edit it (change pattern); confirm update.
5. Add a second target with a duplicate name; confirm a clear error.
6. Delete the second target; confirm removal.

**Expected Results:** CRUD round-trips against `ksf_downloader_targets`;
duplicate name rejected; list sorted by name.

**Pass Criteria:**
- [ ] Target created/edited/deleted via UI
- [ ] Duplicate name blocked with message
- [ ] List reflects persisted rows after reload

### 2.2 Scenario: UAT-TGT-002 — Per-Target Auth

**Priority:** High &nbsp; **Capability:** FA_DL_MANAGE

**Test Steps:**
1. Set auth_type `bearer`, auth_value to a token; save; re-open edit form.
2. Confirm value shows as masked `********` (never plaintext in output).
3. With auth_value empty and `GITHUB_TOKEN` set in the container env, confirm
   requests use the env token.

**Pass Criteria:**
- [ ] Masked auth value on edit
- [ ] Token never present in rendered HTML/history
- [ ] Env-var override honored when field empty

### 2.3 Scenario: UAT-SRCH-001 — Search Modules

**Priority:** Critical &nbsp; **Capability:** FA_DL_DOWNLOAD

**Pre-conditions:** Enabled target(s) configured; outbound network OK.

**Test Steps:**
1. Navigate to Search Modules.
2. Confirm the first enabled target is preselected; run search.
3. Confirm result rows show name, description, source URL, ref, installed
   status (Yes/No) and a Download button for not-installed rows.
4. Change pattern; rerun; confirm results narrow.
5. Disable the target; confirm it is not offered/covered.

**Pass Criteria:**
- [ ] Results normalize across source types
- [ ] Installed status column matches the real modules dir
- [ ] Download button absent for already-installed modules

### 2.4 Scenario: UAT-DL-001..002 — Download (ZIP / Git)

**Priority:** Critical &nbsp; **Capability:** FA_DL_DOWNLOAD

**Test Steps:**
1. From search results, click Download for a module not yet present.
2. Confirm the module directory appears under `modules/` with a
   `.ksf_fa_downloader.json` marker, and a `downloaded` row is recorded.
3. Repeat for a non-GitHub host target to exercise the git transport.

**Pass Criteria:**
- [ ] Directory + marker written
- [ ] `ksf_downloader_downloads` row records ref_type/ref_value/timestamp
- [ ] No auth header leaked on zip (codeload downloads carry none)

### 2.5 Scenario: UAT-DL-003 — Overwrite Protection

**Priority:** High

**Test Steps:**
1. Attempt Download for a module whose directory already exists.
2. Confirm a clear "already exists" error and that nothing was replaced.

**Pass Criteria:**
- [ ] No silent clobber
- [ ] Error message actionable (update path is explicit)

### 2.6 Scenario: UAT-STAT-001 — History & Status

**Priority:** High &nbsp; **Capability:** FA_DL_VIEW

**Test Steps:**
1. Open Download History.
2. Confirm Known Modules table unions installed-on-disk and recorded modules,
   with ref column sourced from marker (falling back to history).
3. Confirm Recent Downloads (newest first, latest 50) shows status/error.
4. Click "Check for Upgrades"; confirm upgrade-available column populates
   per module (Yes/No/—) and never crashes.
5. From the terminal run `php modules/ksf_fa_downloader/bin/check-upgrades.php`
   with FA DB env vars; confirm identical results + exit code.

**Pass Criteria:**
- [ ] Status = disk ∪ history (missing + marker fallback)
- [ ] Upgrade column accurate; CLI matches web results
- [ ] Exit code 0; `1` only when a check errors

### 2.7 Scenario: UAT-HOOK-001 — `upgrade_module` Hook

**Priority:** Medium

**Test Steps:**
1. Invoke the `upgrade_module` cross-module hook (from another extension or a
   cron) against the active downloader extension.
2. Confirm it returns `UpgradeCheckService::checkAll()` rows.

**Pass Criteria:**
- [ ] Hook returns array of check results
- [ ] A failed/errored check yields `state = error` without aborting others

### 2.8 Scenario: UAT-SEC-001 — Security

**Priority:** High

**Test Steps:**
1. Confirm only `FA_DL_MANAGE`-holders can mutate targets (non-holder sees
   read-only / is rejected).
2. Attempt a module name with `../` or a leading `/`; confirm sanitization and
   confinement under `modules/`.
3. Confirm no token/secret appears in any rendered page or history.

**Pass Criteria:**
- [ ] Capability gates enforced for all mutating POST actions
- [ ] Path traversal rejected
- [ ] Credentials never exposed

### 2.9 Scenario: UAT-ERR-001 — Network / Rate-Limit Errors

**Priority:** Medium

**Test Steps:**
1. Point a target at an unreachable URL; run search.
2. Confirm a per-target error banner and that other targets still search.
3. (Optional) Trigger GitHub 403/429 and confirm rate-limit hint.

**Pass Criteria:**
- [ ] Error surfacing without page crash
- [ ] Other targets unaffected
- [ ] Failed downloads recorded with `last_error`

---

## 3. Sign-off Checklist

### 3.1 Functional Checkpoints
- [ ] Target CRUD + duplicate rejection
- [ ] Search with preselect + pattern narrowing
- [ ] Download (zip + git) writes directory + marker + history
- [ ] Overwrite protection
- [ ] History/status union + upgrade column + CLI parity

### 3.2 Security Checkpoints
- [ ] Capability gates enforced
- [ ] Path traversal blocked
- [ ] Auth values masked; no token leakage

### 3.3 Integration Checkpoints
- [ ] `upgrade_module` hook response verified
- [ ] FA Module Administration sees downloaded modules (install works)
- [ ] Menu entries appear under System > Setup

### 3.4 Error Handling Checkpoints
- [ ] Network/rate-limit errors surface gracefully
- [ ] Failed downloads recorded in history
- [ ] Errored upgrade checks isolated

---

## 4. Sign-off Approval

| Role | Name | Signature | Date |
|------|------|-----------|------|
| System Administrator | | | |
| FA Implementation Lead | | | |
| QA Lead | | | |

---

## 5. Revision History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.1.0 | Sep 2026 | KSF Development Team | Rewritten for v1.1: search-target CRUD, capability-based security, history/upgrade-check, cron CLI parity, hook verification |
| 1.0.0 | May 2026 | KSF Development Team | Initial UAT plan (single download page) |