# FA Module Downloader - Business Requirements

## Document Information

| Field | Value |
|-------|-------|
| Document Title | Business Requirements Specification |
| Module | ksf_fa_downloader |
| Version | 1.1.0 |
| Author | KSF Development Team |
| Last Updated | September 2026 |

---

## 1. Project Overview

### 1.1 Purpose Statement

The `ksf_fa_downloader` module provides a UI within FrontAccounting for **discovering, searching, downloading, and tracking** FA modules from **user-configured sources** ("search targets"). It is the unofficial-module counterpart to FA's native downloader: FA's built-in tool reads a single, official module list from one URL; this module lets the admin point at **any URL and any name pattern** and pull modules down as ZIP archives or git clones into the FA modules directory. It intentionally **does not install or activate** modules.

### 1.2 Problem Statement

Organizations using FrontAccounting with modules from multiple authors face these challenges:

- **Discovery across arbitrary sources**: Modules live in many places — the operator's own GitHub account (`ksf_FA*`, `FA_*`), GitHub-wide search, or third-party vendor listing/download pages. There is no single "official" list for unofficial modules.
- **Manual acquisition**: Downloading and extracting a module (zip or git) by hand, on the server, is slow and error-prone.
- **Reproducible versions**: Tracking *which* branch/tag/commit a downloaded module came from, so a deploy can be pinned and later repeated.
- **Status visibility**: Knowing what has been downloaded, at what ref, and whether the module directory is still present.
- **Auth**: Different sources need different access (public, bearer token, HTTP basic).

The FA Module Downloader addresses these by providing:
- **Search target configuration** — admin defines URL(s) + name pattern(s), grouped behind the same idea as FA's "official list" but user-controlled.
- **Live search** — lists repositories/modules found by the configured targets.
- **Pinned downloads** — download as ZIP (curl + extract) or git (clone/archive) at a chosen branch, tag, or commit.
- **Persistent status/history** — DB records of what was downloaded, from where, at which ref, and whether the directory still exists.

### 1.3 Module Positioning

```
FrontAccounting
    ├── Setup
    │   ├── Module Administration            (FA native: install/activate)
    │   └── FA Module Downloader             (this module: discover/download/track)
    │       ├── Search Targets               (config: URL + pattern + auth)
    │       ├── Search Modules               (run search, view results, download)
    │       └── Download History             (downloaded refs + status)
```

Two-step workflow (unchanged from v1): **this module downloads**, **FA Module Administration installs**. FA installs any module directory that contains a `hooks.php`; no install logic lives here.

---

## 2. Scope Definition

### 2.1 In-Scope Features

#### Search Targets (configuration)
- Create / edit / delete named search targets
- Each target defines: name, base URL, source type, search pattern, auth (none/bearer/basic), enabled flag
- Persisted in a DB table (see §2.4)

#### Search
- Search page runs queries against the enabled targets (or one selected target)
- Results normalized to module metadata (name, description, source/clone/zip URL, default branch, last activity)
- Result rows show current download status (see Status Management)
- Supports: GitHub user/org account search, GitHub-wide repository search, generic JSON listings, direct repository URL

#### Download
- Download as ZIP archive (curl + extract) or as git clone/archive
- Pin to a specific **branch, tag, or commit** at download time
- Validate the requested ref exists before extracting/cloning
- Overwrite protection and explicit replace/update handling

#### Status & History Management
- Download history persisted in a DB table: module, target, source URL, ref type + value, extraction path, timestamp, state
- Live status derived from **both** the history record **and** a scan of the modules directory (downloaded / present / missing)

### 2.2 Out-of-Scope Features

- **Module installation, activation, deactivation, removal** — FA native Module Administration owns this
- Module **upgrades / automatic updates** — only explicit "download again at a ref" updates
- Module **dependency resolution** (composer install of a downloaded module's deps)
- **OAuth2 authorization-code flows** and **HTML form / session-cookie logins** (brittle, site-specific) — 1.1.0 supports none/bearer/basic only
- Running `composer install` inside downloaded modules

### 2.3 Search Target Model

| Aspect | Meaning | Example |
|--------|---------|---------|
| name | Arbitrary admin label | "My GitHub" |
| source_type | How to interpret base_url + pattern | `github_user`, `github_search`, `generic_listing`, `direct_repo` |
| base_url | API or listing endpoint | `https://api.github.com`, `https://github.com` |
| search_pattern | Name pattern for candidate filtering | `ksf_FA*`, `FA_*`, `FrontAccounting` (GitHub-wide) |
| auth | none / bearer token / HTTP basic | GitHub PAT |
| enabled | Whether target participates in search | true/false |

### 2.4 Database Tables

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `ksf_downloader_targets` | Search-target configuration (admin-set) | id, name, source_type, base_url, search_pattern, auth_type, auth_value, enabled, timestamps |
| `ksf_downloader_downloads` | Download history/status (tool-written) | id, target_id, module_name, source_url, ref_type, ref_value, extraction_path, status, downloaded_at, last_error |

A module-directory marker file (`.ksf_fa_downloader.json`) is also written on each download so the recorded ref travels with the module directory and survives DB loss; the DB remains the primary query surface.

---

## 3. Integration Dependencies

### 3.1 FrontAccounting Requirements

| Requirement | Version | Purpose |
|-------------|---------|---------|
| FrontAccounting | 2.4+ | Platform |
| PHP curl extension | - | HTTP + downloads |
| PHP ext-zip | - | ZIP extraction |
| PHP 7.4+ | 7.4+ | Runtime |
| git binary (optional) | - | Clone / tag / commit pinning when git transport chosen |

### 3.2 External Services

Sources are admin-configured. Examples of rate limits:

| Service | Notes |
|---------|-------|
| GitHub API | 60 req/hr unauthenticated, 5000 req/hr with PAT |
| GitHub archive/raw | No auth needed for public repos |
| Generic listing/download pages | Site-dependent |

### 3.3 Authentication

- Per-target auth type: `none`, `bearer`, or `basic`
- Token from the target config (stored in `ksf_downloader_targets.auth_value`) **or** referenced from an environment variable (e.g. `GITHUB_TOKEN`) to avoid persisting secrets
- Applied as `Authorization: Bearer <t>` for bearer, `Authorization: Basic <base64>` for basic
- No OAuth2 auth-code or cookie-session support (out of scope, §2.2)

---

## 4. User Workflow

### 4.1 Configure Targets Flow

```
Setup > FA Module Downloader > Search Targets
    │
    ▼
Add/edit a target: name, source type, base URL, pattern, auth, enabled
    │
    ▼
Save → target stored in ksf_downloader_targets
```

### 4.2 Search & Download Flow

```
Setup > FA Module Downloader > Search Modules
    │
    ▼
Select target(s) → Run search (live)
    │
    ▼
Results show: module name, description, source URLs, status (downloaded? ref? present?)
    │
    ├── Not downloaded → Download (choose zip or git; choose ref: default branch / tag / commit)
    │
    └── Already downloaded → "Downloaded (ref X)" with optional "Update to ref Y"
    │
    ▼
Module extracted to modules/{module}/; history row + marker file written
    │
    ▼
Setup > Module Administration → Install (FA native)
```

### 4.3 History & Status Flow

```
Setup > FA Module Downloader > Download History
    │
    ▼
Table of downloads: module, source, ref type/value, date, current state
State = DB record vs modules-dir scan:
  • present + recorded → "Downloaded (ref X)"
  • absent + recorded  → "Downloaded but directory missing"
  • never recorded     → "Not downloaded"
```

---

## 5. Security Considerations

### 5.1 Download Sources

- Sources are admin-configured trust boundaries; only administrators with `FA_DL_MANAGE` may create/edit targets
- Download URLs are validated at save time (scheme `http`/`https`, hostname present)

### 5.2 File System

- Module names and extraction paths sanitized (no directory traversal); target directory is always `modules/{sanitized_module_name}/`
- Overwrite protection: never silently clobber an existing directory; explicit "update/replace" required
- ZIP extraction constrained to the target module directory

### 5.3 Credentials

- `auth_value` stores the token in the DB (behind FA login) **or** the admin may reference an environment variable instead; docs will recommend env-variable references for shared/CI deployments
- Tokens never appear in logs, page output, or the download history table

### 5.4 Rate Limiting

- Honored per source type; GitHub rate-limit errors shown with a wait/retry suggestion and a hint to configure/raise token

---

## 6. Revision History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.1.0 | Sep 2026 | KSF Development Team | Generalize from fixed ksfraser `ksf_FA_` list to **configurable search targets** (URL + pattern), live **search page**, **git/zip download with branch/tag/commit pinning**, and **DB persistence** for target config + download history/status; auth model scoped to none/bearer/basic; module still download-only (FA native installs) |
| 1.0.0 | May 2026 | KSF Development Team | Initial specification: fixed ksfraser GitHub/Packagist module listing + download |