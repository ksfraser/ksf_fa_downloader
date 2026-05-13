# FA Module Downloader - Functional Requirements

## Document Information

| Field | Value |
|-------|-------|
| Document Title | Functional Requirements Specification |
| Module | ksf_fa_downloader |
| Version | 1.0.0 |
| Author | KSF Development Team |
| Last Updated | May 2026 |

---

## 1. Functional Requirements

### 1.1 Module Listing

#### FR-LIST-001: Display Module Registry

**Description:** Display a list of all available ksf_FA_* modules.

**Pre-conditions:**
- User has access to Setup > Download FA Modules

**Post-conditions:**
- Module table displayed

**Output Columns:**
| Column | Description |
|--------|-------------|
| Module | Module name |
| Description | Module description |
| Status | Installed/Not Installed |
| Action | Download/Installed button |

**Business Rules:**
- Show all modules in registry
- Group by category if applicable
- Sort alphabetically by default

---

#### FR-LIST-002: Show Installation Status

**Description:** Indicate whether each module is already installed.

**Pre-conditions:**
- Modules directory exists

**Post-conditions:**
- Status reflects actual installation state

**Status Values:**
| Status | Condition |
|--------|-----------|
| Installed | Module directory exists in FA modules/ |
| Not Installed | Module directory does not exist |

---

#### FR-LIST-003: Module Search/Filter

**Description:** Allow filtering module list.

**Pre-conditions:**
- User viewing module list

**Post-conditions:**
- List filtered by criteria

**Filter Options:**
| Filter | Type | Description |
|--------|------|-------------|
| Search | text | Filter by module name |
| Status | dropdown | All/Installed/Not Installed |

---

### 1.2 Download Functionality

#### FR-DOWN-001: Download from GitHub

**Description:** Download module from GitHub as ZIP archive.

**Pre-conditions:**
- Valid GitHub repository exists
- Network connectivity available

**Post-conditions:**
- Module ZIP downloaded to temp directory

**Input:**
| Parameter | Type | Description |
|-----------|------|-------------|
| module_name | string | Module identifier |

**Output:**
- ZIP file in system temp directory

**Process:**
1. Build GitHub URL
2. Set headers (User-Agent, optional Authorization)
3. GET request to repository archive
4. Save ZIP to temp file

---

#### FR-DOWN-002: Extract Module

**Description:** Extract downloaded module to FA modules directory.

**Pre-conditions:**
- ZIP file downloaded
- modules/ directory writable

**Post-conditions:**
- Module files in modules/{module}/

**Process:**
1. Open ZIP archive
2. Extract to modules/ directory
3. Rename extracted folder to module name
4. Clean up temp files

---

#### FR-DOWN-003: Download Status Display

**Description:** Show download progress and result.

**Pre-conditions:**
- Download initiated

**Post-conditions:**
- User informed of result

**Messages:**
| Status | Message |
|--------|---------|
| Success | "Download complete: {module} has been downloaded. Go to Module Administration to install." |
| Exists | "Module already exists. Use Module Administration to reinstall." |
| Failed | "Download failed: {error_message}" |

---

#### FR-DOWN-004: Batch Download

**Description:** Download multiple modules in sequence.

**Pre-conditions:**
- Multiple modules selected

**Post-conditions:**
- All selected modules downloaded

**Process:**
1. User selects multiple modules
2. Loop through selections
3. Download each module
4. Report completion status for each

---

### 1.3 GitHub Integration

#### FR-GIT-001: Repository Access

**Description:** Access module repositories from ksfraser GitHub organization.

**Pre-conditions:**
- GitHub API accessible

**Post-conditions:**
- Repository data retrieved

**GitHub API Endpoints:**
| Endpoint | Purpose |
|----------|---------|
| GET /repos/ksfraser/{module} | Repository info |
| GET /repos/ksfraser/{module}/archive/* | Download archive |

---

#### FR-GIT-002: Rate Limit Handling

**Description:** Handle GitHub API rate limits gracefully.

**Pre-conditions:**
- API rate limit approached/exceeded

**Post-conditions:**
- Appropriate error message displayed

**Handling:**
| Scenario | Action |
|----------|--------|
| Unauthenticated, limit low | Suggest adding GITHUB_TOKEN |
| Authenticated, limit low | Display wait time |
| Limit exceeded | Display error with retry suggestion |

---

#### FR-GIT-003: GitHub Token Support

**Description:** Support GitHub authentication for higher rate limits.

**Pre-conditions:**
- GITHUB_TOKEN environment variable set

**Post-conditions:**
- Authenticated requests made

**Implementation:**
```php
$headers = ['User-Agent: KSF-Downloader'];
if ($token = getenv('GITHUB_TOKEN')) {
    $headers[] = 'Authorization: Bearer ' . $token;
}
```

---

### 1.4 Module Management

#### FR-MGMT-001: Detect Installed Modules

**Description:** Detect which modules are already installed in FA.

**Pre-conditions:**
- modules/ directory exists

**Post-conditions:**
- Installation status accurate

**Detection Logic:**
```php
$module_dir = $modules_dir . $module_name;
if (is_dir($module_dir)) {
    return 'Installed';
}
```

---

#### FR-MGMT-002: Version Display

**Description:** Show module version when available.

**Pre-conditions:**
- Module downloaded
- Version file exists (composer.json, module.json)

**Post-conditions:**
- Version displayed in list

---

## 2. Non-Functional Requirements

### 2.1 Performance

| Requirement | Target | Description |
|-------------|--------|-------------|
| Page load | < 1s | Module list display |
| Download | < 30s per module | Network-dependent |
| Extraction | < 5s | ZIP extraction |

### 2.2 Security

| Requirement | Implementation |
|-------------|----------------|
| Source validation | Only ksfraser org repositories |
| File path sanitization | No directory traversal |
| Token handling | Environment variable only |

### 2.3 Error Recovery

| Scenario | Recovery |
|----------|---------|
| Download interrupted | Retry download |
| Extraction failed | Rollback partial extraction |
| Network timeout | Display error, allow retry |

---

## 3. Revision History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.0.0 | May 2026 | KSF Development Team | Initial specification |