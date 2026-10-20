# FA Module Downloader - Use Cases

## Document Information

| Field | Value |
|-------|-------|
| Document Title | Use Case Specification |
| Module | ksf_fa_downloader |
| Version | 1.1.0 |
| Author | KSF Development Team |
| Last Updated | September 2026 |

---

## 1. Use Case Overview

### 1.1 Actor Definitions

| Actor | Description | Capability |
|-------|-------------|------------|
| **System Administrator** | Full management of targets, downloads and history | FA_DL_MANAGE, FA_DL_DOWNLOAD, FA_DL_VIEW |
| **Download Operator** | Searchers and downloads modules only | FA_DL_DOWNLOAD, FA_DL_VIEW |
| **Read-Only Viewer** | Reviews status/history only | FA_DL_VIEW |

### 1.2 Use Case Index

| ID | Use Case | Primary Actor | Priority |
|----|----------|---------------|----------|
| UC-TGT-001 | Manage Search Targets | System Administrator | Critical |
| UC-TGT-002 | Configure Target Authentication | System Administrator | High |
| UC-SRCH-001 | Search Modules from Targets | Download Operator | Critical |
| UC-DL-001 | Download Module (ZIP / Git) at Pinned Ref | Download Operator | Critical |
| UC-DL-002 | Update an Existing Module | Download Operator | Medium |
| UC-STAT-001 | View Status / Download History | Read-Only Viewer | High |
| UC-UPG-001 | Run Upgrade Check (Web / Cron / Hook) | System | Medium |
| UC-INST-001 | Install Downloaded Module (FA core) | System Administrator | Critical |
| UC-ERR-001 | Handle Download / Network Errors | System | High |
| UC-ERR-002 | Handle Already-Installed Module | System | High |
| UC-AUTH-001 | Resolve Credentials | System | High |

---

## 2. Use Case Specifications

### 2.1 UC-TGT-001: Manage Search Targets

**Description:** Create, edit, delete and list configured search targets.

**Primary Actor:** System Administrator

**Capability:** FA_DL_MANAGE

**Pre-conditions:**
- User has capability FA_DL_MANAGE
- Module installed and activated

**Post-conditions:**
- `ksf_downloader_targets` reflects the change

**Basic Flow (parameterized by action):**
1. User opens Setup > FA Module Downloader > Search Targets
2. System lists configured targets (name, source, URL, enabled, actions)
3. User performs one of:
   - **Add:** fills name, source_type (github_user / github_search / generic_listing / direct_repo), base_url, search_pattern, auth_type (none/bearer/basic), auth_value; clicks Save.
   - **Edit:** clicks Edit for a row, changes fields, saves.
   - **Delete:** clicks Delete for a row, confirms, row removed.
4. System validates and persists; duplicate target names are rejected with a clear message.

**Alternative Flow — Duplicate Name:**
1. User submits a target whose name already exists
2. System rejects with "Target name already in use" error
3. No write occurs

**Alternative Flow — No FA_DL_MANAGE:**
1. Non-manager opens the page
2. Mutating actions are rejected/read-only; only FA_DL_VIEW content is shown

---

### 2.2 UC-TGT-002: Configure Target Authentication

**Description:** Set per-target auth type (none / bearer / basic) and credentials.

**Primary Actor:** System Administrator

**Capability:** FA_DL_MANAGE

**Pre-conditions:**
- Target exists

**Post-conditions:**
- Credentials stored behind the FA login; never rendered in plaintext

**Basic Flow:**
1. User sets auth_type = `bearer` (or `basic`) and auth_value
2. System stores auth_value on the target record
3. On re-edit, the value is displayed masked as `********`

**Security Notes:**
- Tokens are resolved at request time (see UC-AUTH-001), never logged
- Zip downloads (codeload) deliberately carry no auth headers

---

### 2.3 UC-SRCH-001: Search Modules from Targets

**Description:** Run a live search against enabled targets and view normalized results.

**Primary Actor:** Download Operator

**Capability:** FA_DL_DOWNLOAD

**Pre-conditions:**
- At least one target with `enabled = 1`
- Outbound network access

**Post-conditions:**
- Search results shown; session cache updated

**Basic Flow:**
1. User opens Setup > FA Module Downloader > Search Modules
2. System preselects the first enabled target (pattern editable)
3. System queries the source:
   - github_user → `GET /users/<owner>/repos?per_page=100&type=public`, filtered by pattern
   - github_search → `/search/repositories?q=...`
   - generic_listing → URL/pattern
   - direct_repo → single repo entry
4. System normalizes rows: name, description, source URL, ref (branch), installed (Yes/No)
5. Download buttons shown only for modules not present in `modules/`
6. User reruns with a changed pattern to narrow results

**Alternative Flow — Target Disabled / No Targets:**
1. No enabled targets → page prompts to configure one; no search runs

**Alternative Flow — Rate Limit / Network:**
1. Source raises HttpException (403/429/timeout)
2. System surfaces a banner for that target; other targets remain searchable (see UC-ERR-001)

---

### 2.4 UC-DL-001: Download Module (ZIP / Git) at Pinned Ref

**Description:** Download a module archive at a pinned ref (branch/tag/commit) and extract it into `modules/`.

**Primary Actor:** Download Operator

**Capability:** FA_DL_DOWNLOAD

**Pre-conditions:**
- Search results are loaded (contain the module URL + ref)
- Module not already present in `modules/<name>`
- Network connectivity; writable modules dir

**Post-conditions:**
- `modules/<name>/` contains the module at the pinned ref
- `.ksf_fa_downloader.json` marker written (module name + ref)
- `ksf_downloader_downloads` row inserted with `status = downloaded`

**Basic Flow:**
1. User clicks Download on a search result row
2. System validates module name (`[A-Za-z0-9_\-]+`) and ref
3. Default transport is **ZIP**:
   - For GitHub-based targets, downloads `<repo>/archive/<ref>.zip`, extracts, normalizes the folder to the module name
   - For non-GitHub hosts (downloadUrl empty), system falls back to **git**:
     `git clone` the repo (optionally shallow) then `git checkout` the pinned ref
4. System extracts into `modules/` under the sanitized name (single extraction path)
5. System writes the marker file with `{module, ref_type, ref}` 
6. System records `ksf_downloader_downloads` row (target_id, module_name, source_url, ref_type, ref_value, extraction_path, status)
7. System shows success: "Download complete. Go to Module Administration to install."

**Alternative Flow — Git Ref Unavailable:**
1. Pinned commit is not the repo HEAD; system checks out the pinned ref explicitly after clone

**Notes:**
- Zip downloads carry no auth headers (see UC-AUTH-001)

---

### 2.5 UC-DL-002: Update an Existing Module

**Description:** Explicitly replace a module directory at a new ref.

**Primary Actor:** Download Operator

**Capability:** FA_DL_DOWNLOAD

**Pre-conditions:**
- Module exists in `modules/`
- Newer/explicit ref desired

**Post-conditions:**
- Module directory updated; new history row recorded

**Basic Flow:**
1. User requests an update for an existing module (overwrite path)
2. System honours the explicit overwrite request (guard on directory existence is part of normal download to prevent accidental clobber)
3. New ref downloaded; marker updated; history row appended

**Alternative Flow — Implicit (no update requested):**
1. User clicks Download for an existing module without update intent
2. System rejects with "Module directory already exists" — no silent clobber

---

### 2.6 UC-STAT-001: View Status / Download History

**Description:** Review installed modules (from disk) and download history.

**Primary Actor:** Read-Only Viewer

**Capability:** FA_DL_VIEW

**Pre-conditions:**
- Module installed and activated

**Post-conditions:**
- Status/history displayed

**Basic Flow:**
1. User opens Setup > FA Module Downloader > Status
2. System unions two sources:
   - `ksf_downloader_downloads` history (append-only, latest record per module)
   - `ModuleScanner` pass over `modules/` (marker file `.ksf_fa_downloader.json` carries the ref even if DB is lost)
3. System displays:
   - Known Modules: name, installed (disk), ref, source
   - Recent Downloads: newest first (latest 50), with status/error

---

### 2.7 UC-UPG-001: Run Upgrade Check (Web / Cron / Hook)

**Description:** Compare installed refs against the latest available refs.

**Primary Actor:** System

**Capability:** FA_DL_VIEW (web); none needed (CLI/hook)

**Pre-conditions:**
- Enabled targets reachable

**Post-conditions:**
- Per-module upgrade state produced

**Basic Flow:**
1. Triggers:
   - History page "Check for Upgrades" button
   - Cron: `php modules/ksf_fa_downloader/bin/check-upgrades.php`
   - Cross-module hook: `hooks_ksf_fa_downloader::upgrade_module()`
2. For each module (disk ∪ history), system asks the applicable source for its latest ref (least-recently-checked side via cache)
3. System classifies each module:
   - `ok` — up to date
   - upgrade available — ref mismatch
   - `not_checkable` — source has no ref semantics (e.g. static list)
   - `installed_ref_unknown` — no marker/ref to compare
   - `error` — source failed (isolated from other modules)
4. Results returned (web renders a column; CLI prints rows and exits 0, or 1 if any check errored)

---

### 2.8 UC-INST-001: Install Downloaded Module (FA core)

**Description:** Use FA's native Module Administration to install/activate a downloaded module.

**Primary Actor:** System Administrator

**Pre-conditions:**
- Module downloaded via ksf_fa_downloader into `modules/`

**Post-conditions:**
- Module activated in FA

**Basic Flow:**
1. User navigates to Setup > Module Administration
2. System lists the newly present module (FA detects any `modules/<dir>` with `hooks.php`)
3. User clicks Install; FA native installation proceeds

**Note:** This is NOT part of ksf_fa_downloader — download-only by design.

---

### 2.9 UC-ERR-001: Handle Download / Network Errors

**Description:** Gracefully handle failures during search/download.

**Primary Actor:** System

**Pre-conditions:**
- A source or download fails

**Post-conditions:**
- Failure recorded in history; user notified; other work unaffected

**Error Scenarios:**

| Error | Handling | Recovery |
|-------|----------|----------|
| Network timeout / connection | `DownloaderException`/`HttpException` surfaced; failed row with `last_error` | Retry |
| 404 Not Found | Per-target error banner | Check target URL |
| 403/429 Rate limited | Rate-limit hint surfaced for that target | Wait or set token/env |
| Disk full / permission denied | Extraction aborted, failure recorded | Free space / fix perms |
| Duplicate module name | Existence guard rejects before download | Request explicit update |

---

### 2.10 UC-ERR-002: Handle Already-Installed Module

**Description:** Prevent accidental clobber of an existing module dir.

**Primary Actor:** System

**Pre-conditions:**
- `modules/<name>` already exists

**Post-conditions:**
- No download; no data loss

**Basic Flow:**
1. User clicks Download for an existing module
2. System checks `is_dir(modules/<name>)`
3. If exists: reject with "Module directory already exists"; direct user to the explicit update path
4. No download attempted

---

### 2.11 UC-AUTH-001: Resolve Credentials

**Description:** Determine the effective token for a request.

**Primary Actor:** System

**Pre-conditions:**
- Target has auth_type != none, or env tokens exist

**Post-conditions:**
- Correct credentials attached to the request (except zip downloads)

**Basic Flow:**
1. System resolves the token in precedence order:
   1. `<TARGET_NAME>_TOKEN` environment variable
   2. `GITHUB_TOKEN` environment variable
   3. Configured `auth_value` (target record)
2. For bearer: `Authorization: Bearer <token>`; for basic: `Authorization: Basic <base64(user:pass)>`
3. Zip downloads (codeload) send **no** auth headers

---

## 3. Revision History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.1.0 | Sep 2026 | KSF Development Team | Rewritten for the PSR-4 v1.1 architecture: search-target management, per-target auth, search/download at pinned refs, status/history, upgrade-check (web/cron/hook), error handling; capability-based actors |
| 1.0.0 | May 2026 | KSF Development Team | Initial specification (hardcoded ksf_FA_* GitHub list, single download page) |