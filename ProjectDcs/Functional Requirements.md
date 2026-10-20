# FA Module Downloader - Functional Requirements

## Document Information

| Field | Value |
|-------|-------|
| Document Title | Functional Requirements Specification |
| Module | ksf_fa_downloader |
| Version | 1.1.0 |
| Author | KSF Development Team |
| Last Updated | September 2026 |

---

## 1. Functional Requirements

Requirement ID prefixes:

| Prefix | Group |
|--------|-------|
| FR-TGT | Search target configuration |
| FR-SRCH | Search |
| FR-DL | Download / extraction |
| FR-REF | Ref pinning & update |
| FR-STAT | Status & history |
| FR-AUTH | Authentication |

---

### 1.1 Search Target Configuration

#### FR-TGT-001: Manage Search Targets

**Description:** Administrator can create, edit, enable/disable, and delete search targets via the Search Targets page.

**Pre-conditions:**
- User holds `FA_DL_MANAGE` capability
- DB table `ksf_downloader_targets` exists

**Post-conditions:**
- Target row created / updated / deleted in `ksf_downloader_targets`

**Fields:**
| Field | Type | Rule |
|-------|------|------|
| name | text | required, unique, ≤64 chars |
| source_type | select | one of `github_user`, `github_search`, `generic_listing`, `direct_repo`, `zip_dir` |
| base_url | text | required; http(s) scheme only; validated on save |
| search_pattern | text | optional; fnmatch-style pattern valid (exact names for `zip_dir`, see FR-TGT-004) |
| auth_type | select | `none` \| `bearer` \| `basic` \| `gitlab_token` |
| auth_value | password/text | optional; ignored when auth_type = none |
| enabled | checkbox | default on |

---

#### FR-TGT-002: Interpret Search Target

**Description:** Define how a target's base_url + search_pattern are interpreted per source type.

| source_type | Interpretation |
|--------------|----------------|
| `github_user` | Repositories of a GitHub user/org; pattern filters repo names (e.g. `ksf_FA*`, `FA_*`) |
| `github_search` | GitHub repository search (`q=<pattern>`); base_url pins the user/org scope, or global when not scoped |
| `generic_listing` | Arbitrary endpoint returning a JSON array/object of repositories (name, description, clone/zip URLs); pattern filters names |
| `direct_repo` | base_url is the repository itself (or its API object); pattern unused ("search" returns that single repo). GitHub and GitLab hosts get zip transport + ref semantics; other hosts fall back to git-clone (FR-TGT-005) |
| `zip_dir` | base_url is an http(s) directory serving `<module>.zip` files; search_pattern lists exact module names (comma/whitespace separated); no discovery, no refs (FR-TGT-004) |

**Business Rule:** "Unofficial-module analog of FA's official list" — FA native reads one fixed URL/list; here each target is such a list, but admin-defined and aggregatable.

---

#### FR-TGT-003: Per-Target Authentication

**Description:** Each target may carry an auth method applied to its requests.

**Pre-conditions:**
- Target saved

**Post-conditions:**
- Requests to that target carry the configured credential

**Handling:**
| auth_type | Request behavior |
|-----------|------------------|
| none | no auth header |
| bearer | `Authorization: Bearer <token>` |
| basic | `Authorization: Basic base64(user:pass)` |

**Note:** If `auth_value` is empty but an environment variable matching the target (`GITHUB_TOKEN`, or `<TARGET_NAME>_TOKEN` uppercased) is set, it is used instead. Token never logs.

---

#### FR-TGT-004: Zip Directory Source

**Description:** A target of type `zip_dir` addresses a flat directory on any web server that serves one zip per module, named `<module name>.zip`. No discovery endpoint is required.

**Pre-conditions:**
- `base_url` is an http(s) URL (validated at source construction)

**Behaviour:**
- `search_pattern` carries the exact module name(s), comma- or whitespace-separated; fnmatch wildcards are rejected (the directory contents are not known)
- "search" returns one row per listed name; the download URL is `{base_url}/{name}.zip`
- No ref semantics: `latestRef()` returns empty refs, so the upgrade checker degrades to its not-checkable state
- No HTTP traffic at search time; the archive is fetched only on download

**Non-2xx handling:** Download-time failures are recorded in `ksf_downloader_downloads.last_error` per the FR-DL rules.

---

#### FR-TGT-005: GitLab Direct Repository

**Description:** A `direct_repo` target whose base_url is a GitLab project (gitlab.com or self-hosted) is detected and served with the GitLab zip transport.

**Detection:**
- Non-GitHub base URLs are probed once per source instance: `GET {origin}/api/v4/projects/{urlencoded path}` (trailing `.git` stripped from the path)
- HTTP 200 with a project object (`id` + `default_branch`) → GitLab flavour; the project JSON is cached (single probe)
- HTTP 401/403 → GitLab flavour with denied access: search/latest-ref raise a `DownloaderException` naming the `gitlab_token` credential type
- Any other status → unknown host, legacy behaviour (default branch via `git ls-remote`, git-clone transport only)

**Behaviour:**
- Default branch comes from the cached project object
- Download URL: `{origin}/{path_with_namespace}/-/archive/{ref}/{repo}-{ref-flat}.zip` (ref URL-encoded; `/` flattened to `-` in the file name)
- Public projects need no auth; private/protected projects need `auth_type = gitlab_token` (`PRIVATE-TOKEN` header). Zip fetches are still unauthenticated (snapshots only), so private projects are effectively out of scope for downloads

**Business Rule:** GitHub behaviour is unchanged; GitLab is additive.

---

### 1.2 Search

#### FR-SRCH-001: Run Search

**Description:** Search page runs a live query against all enabled targets (or the selected one) and returns normalized module rows.

**Pre-conditions:**
- At least one enabled target
- Network reachability; rate limit not exceeded

**Post-conditions:**
- Result table rendered

**Result row (normalized):**
| Field | Source |
|-------|--------|
| name | repo/module name |
| description | repo description |
| html_url / clone_url / archive_url | for downloading |
| default_branch | default ref if known |
| updated_at | last repository activity |
| status | see FR-STAT |

---

#### FR-SRCH-002: Search Syntax Per Source Type

**Description:** Map the pattern to each source type's native query.

| source_type | Query construction |
|--------------|--------------------|
| `github_user` | `GET {base}/users/{owner}/repos?per_page=100[&page=N]`; then filter names by pattern |
| `github_search` | `GET {base}/search/repositories?q={pattern}+user:{owner}` (or global `q={pattern}`); paginate |
| `generic_listing` | `GET {base}`; parse JSON list; filter names by pattern |
| `direct_repo` | `GET {base}`; single repo; pattern ignored (GitLab hosts: project API probe + default branch, FR-TGT-005) |
| `zip_dir` | no request; one row per exact name in the pattern (FR-TGT-004) |

**Business Rules:**
- GitHub pagination followed (up to configured cap, default 100 per page / 3 pages)
- Non-2xx results surfaced as per-target error (see FR-SRCH-004)

---

#### FR-SRCH-003: Filter / Sort Results

**Description:** Search results are filterable and sortable client-side.

| Filter | Type |
|--------|------|
| Search | text (name/description) |
| Status | All / New / Downloaded / Missing |
| Sort | name / updated_at / source |

---

#### FR-SRCH-004: Rate Limit & Error Handling

**Description:** Gracefully surface source failures and rate limits.

| Scenario | Action |
|----------|--------|
| HTTP 403/429 / rate limit | Show "rate limited — add/raise token or retry later" |
| HTTP 404 | Mark target "not found / pattern matched nothing" |
| Network / TLS error | Per-target error banner; other targets still run |

---

### 1.3 Download & Extraction

#### FR-DL-001: Download as ZIP Archive

**Description:** Download a module's archive and extract into `modules/{name}/`.

**Pre-conditions:**
- Archive URL available (GitHub `archive/{ref}.zip`, or a vendor download URL)
- Target directory writable

**Post-conditions:**
- Files extracted; top-level wrapper directory (e.g. `repo-main/`) renamed to the module name
- Cleanup of temp files

**Process:**
1. `curl -L --fail` to temp file
2. Validate ZIP, extract
3. Strip single top-level directory → `modules/{module_name}`
4. Ref + metadata recorded (FR-REF, FR-STAT)

**Existence rule:** If `modules/{module_name}` already exists, do not overwrite silently — require explicit `replace`/`update` action.

---

#### FR-DL-002: Download via Git (clone / archive)

**Description:** Download via git to support ref pinning and subsequent updates.

**Pre-conditions:**
- `git` binary available
- Public repo (https) or token-authenticated URL

**Post-conditions:**
- Repository present under `modules/{module_name}/` with the requested ref checked out

**Process:**
1. `git clone --no-checkout <url> <tmp>` (or `git archive --remote` where supported)
2. `git checkout <ref>` where ref is default branch, tag, or commit
3. Move into `modules/{module_name}/`, record ref (FR-REF)

**Existence rule:** same as FR-DL-001 (explicit replace/update required).

---

#### FR-DL-003: Sanitization & Path Safety

**Description:** Module name and extraction path are sanitized before any filesystem operation.

**Business Rules:**
- Module name must match `[A-Za-z0-9_\-]+`; anything else rejected
- Extraction confined under the modules directory
- ZIP entries are checked (no `../`, no absolute paths)

---

### 1.4 Ref Pinning & Update

#### FR-REF-001: Pin Branch / Tag / Commit

**Description:** At download time the admin selects which ref to fetch.

**Pre-conditions:**
- Download initiated

**Post-conditions:**
- Selected ref validated to exist, then fetched and recorded

**Ref types:**
| Ref type | Validation | Store |
|----------|------------|-------|
| branch | exists on remote (git) / default branch (zip) | ref_value |
| tag | `refs/tags/<tag>` exists | ref_value |
| commit | commit exists in repo history (after shallow-less clone) | full or short SHA |

---

#### FR-REF-002: Update Module to a New Ref

**Description:** Re-download an existing module dir at a different ref.

**Business Rules:**
- Only allowed explicitly (Update button)
- Old history row superseded (new row with new ref; previous kept for audit)
- Non-ref-specific local modifications to the module directory are **not** preserved (warning shown)

---

### 1.5 Status & History

#### FR-STAT-001: Derive Download Status

**Description:** Status = union of the history DB record and a live scan of the modules directory.

| DB history | modules dir exists | Result shown |
|------------|--------------------|--------------|
| yes | yes | Downloaded (ref X) |
| yes | no | Downloaded but directory missing |
| no | n/a | Not downloaded |

---

#### FR-STAT-002: Show Status in Search Results

**Description:** Each search-result row embeds its status (FR-STAT-001) without an extra DB round trip per row (batch lookup).

---

#### FR-HIST-001: Download History Page

**Description:** List of download records with columns: module, target, source_url, ref_type, ref_value, extraction_path, status, downloaded_at, last_error.

**Business Rules:**
- Sort by downloaded_at desc
- Filter by module name / target / ref type

---

#### FR-HIST-002: History Actions

**Description:** History rows support:
- **Re-download** the recorded ref
- **Delete record** (does not modify the module directory)

---

#### FR-HIST-003: Marker File

**Description:** On successful download, write `.ksf_fa_downloader.json` inside the module directory with `{module, source_url, ref_type, ref_value, downloaded_at}`.

**Purpose:** The recorded ref travels with the module directory and survives DB loss. On future searches/history renders the marker is read to display ref when the DB row is missing.

---

### 1.6 Authentication (reuse across features)

#### FR-AUTH-001: Auth Scoping

**Description:** Auth applies per request to a target/source, never globally.

| Mechanism | Support | Notes |
|-----------|---------|-------|
| none | 1.1.0 | public sources |
| bearer token | 1.1.0 | GitHub PAT / API keys |
| HTTP basic | 1.1.0 | simple login sites |
| gitlab_token | 1.2.0 | `PRIVATE-TOKEN: <PAT>` for GitLab v4 API probes (FR-TGT-005) |
| OAuth2 authorization code | out of scope | per-site, brittle |
| HTML form / session cookie | out of scope | per-site scraping |

---

## 2. Non-Functional Requirements

### 2.1 Performance

| Requirement | Target | Description |
|-------------|--------|-------------|
| Search run (per target) | < 5 s | network-dependent; GitHub pagination cap applied |
| ZIP download | < 30 s per module | network-dependent |
| ZIP extraction | < 5 s | typical module size |
| git clone | network-dependent | shallow clone default (`--depth 1`) unless commit pinning requires full history |

### 2.2 Security

| Requirement | Implementation |
|-------------|----------------|
| Source trust | Targets admin-only; URLs validated at save (http/https) |
| Path safety | Sanitized module names; no traversal; ZIP entry checks |
| Credentials | Never logged/rendered; env-var override supported; stored behind FA auth |
| Overwrites | Explicit replace/update only; analysis of impact on `ksf_downloader_downloads` |

### 2.3 Error Recovery

| Scenario | Recovery |
|----------|----------|
| Download interrupted | Temp file discarded; status = failed with error message | 
| Extraction failed | Partial extraction rolled back (target dir removed if newly created) |
| Ref invalid | Rejected before download; helpful message listing available refs |
| Rate limited | Banner with wait/retry, token hint |

---

## 3. Revision History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.1.0 | Sep 2026 | KSF Development Team | Generalized to configurable search targets (URL + pattern), live search page, zip/git downloads with branch/tag/commit pinning, DB-backed `ksf_downloader_targets` + `ksf_downloader_downloads` for config/status/history, marker file, none/bearer/basic auth model |
| 1.0.0 | May 2026 | KSF Development Team | Initial specification: fixed ksfraser module list, GitHub/Packagist download, env token |