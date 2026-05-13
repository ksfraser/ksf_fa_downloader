# FA Module Downloader - Use Cases

## Document Information

| Field | Value |
|-------|-------|
| Document Title | Use Case Specification |
| Module | ksf_fa_downloader |
| Version | 1.0.0 |
| Author | KSF Development Team |
| Last Updated | May 2026 |

---

## 1. Use Case Overview

### 1.1 Actor Definitions

| Actor | Description | Access Level |
|-------|-------------|--------------|
| **System Administrator** | Manages FA installation | Full access to download/install |
| **FA Setup Staff** | Configures system | Can download but not install |
| **Developer** | Tests modules | Full access for testing |

### 1.2 Use Case Index

| ID | Use Case | Primary Actor | Priority |
|----|----------|---------------|----------|
| UC-LIST-001 | Browse Available Modules | System Administrator | High |
| UC-LIST-002 | Search Modules | System Administrator | Medium |
| UC-DOWN-001 | Download Single Module | System Administrator | Critical |
| UC-DOWN-002 | Download Multiple Modules | System Administrator | Medium |
| UC-DOWN-003 | Download with Token | System Administrator | Low |
| UC-INST-001 | Install Downloaded Module | System Administrator | Critical |
| UC-ERR-001 | Handle Download Error | System | High |
| UC-ERR-002 | Handle Already Installed | System | Medium |

---

## 2. Use Case Specifications

### 2.1 UC-LIST-001: Browse Available Modules

**Description:** View list of all available ksf_FA_* modules.

**Primary Actor:** System Administrator

**Pre-conditions:**
- User has access to Setup > Download FA Modules
- FA installation active

**Post-conditions:**
- Module list displayed with status

**Basic Flow:**
1. User navigates to Setup > Download FA Modules
2. System displays module table:
   - Module name
   - Description
   - Status (Installed/Not Installed)
   - Action button
3. User can review modules
4. User can proceed to download

**Display Format:**
| Module | Description | Status | Action |
|--------|-------------|--------|--------|
| ksf_FA_Assets | Equipment assets with depreciation | Not Installed | [Download] |
| ksf_FA_Subscriptions | Recurring billing | Not Installed | [Download] |
| ksf_FA_CRM | Customer management | Installed | [Installed] |

---

### 2.2 UC-LIST-002: Search Modules

**Description:** Filter module list by name or keyword.

**Primary Actor:** System Administrator

**Pre-conditions:**
- User viewing module list

**Post-conditions:**
- Filtered list displayed

**Basic Flow:**
1. User enters search term
2. User submits filter
3. System filters list by:
   - Module name contains term
   - Description contains term
4. Filtered results displayed

**Alternative Flow:**
1. User selects status filter (Installed/Not Installed)
2. System shows only matching modules

---

### 2.3 UC-DOWN-001: Download Single Module

**Description:** Download and install a single module.

**Primary Actor:** System Administrator

**Pre-conditions:**
- Module not already in modules/ directory
- Network connectivity available
- GitHub accessible

**Post-conditions:**
- Module extracted to modules/{module}/
- Ready for FA native installation

**Basic Flow:**
1. User views module list
2. User clicks Download for desired module
3. System shows download progress
4. System builds GitHub URL:
   ```
   https://github.com/ksfraser/ksf_FA_Assets/archive/refs/heads/main.zip
   ```
5. System downloads ZIP archive
6. System extracts to modules/ directory
7. System renames extracted folder to module name
8. System displays success message:
   ```
   "Download complete. ksf_FA_Assets has been downloaded.
    Go to Module Administration to install."
   ```
9. Module status updates to "Installed"

**Alternative Flows:**

**A1: Already Installed**
1. User clicks Download
2. System detects module exists
3. System displays: "Module already exists. Use Module Administration to reinstall."
4. No action taken

**A2: Network Error**
1. User clicks Download
2. System fails to reach GitHub
3. System displays: "Download failed. Check network connection and try again."
4. User can retry

**A3: Rate Limited**
1. User clicks Download
2. GitHub returns 403 rate limit
3. System displays: "GitHub rate limit reached. Add GITHUB_TOKEN to environment for higher limits."
4. User can retry later

---

### 2.4 UC-DOWN-002: Download Multiple Modules

**Description:** Download multiple modules in sequence.

**Primary Actor:** System Administrator

**Pre-conditions:**
- Multiple modules selected
- Network connectivity available

**Post-conditions:**
- All selected modules downloaded

**Basic Flow:**
1. User checks multiple module checkboxes
2. User clicks "Download Selected"
3. System loops through selected modules
4. For each module:
   - Download ZIP
   - Extract to modules/
   - Update progress
5. System displays completion summary:
   ```
   "Downloaded 3 modules successfully.
    2 modules already installed.
    1 download failed - see details."
   ```

---

### 2.5 UC-DOWN-003: Download with GitHub Token

**Description:** Authenticate with GitHub for higher rate limits.

**Primary Actor:** System Administrator

**Pre-conditions:**
- GITHUB_TOKEN environment variable set

**Post-conditions:**
- Authenticated requests used

**Basic Flow:**
1. User configures GITHUB_TOKEN in environment
2. User navigates to module page
3. System checks for token
4. System includes Bearer token in GitHub requests
5. Higher rate limit available

---

### 2.6 UC-INST-001: Install Downloaded Module

**Description:** Use FA's native Module Administration to install downloaded module.

**Primary Actor:** System Administrator

**Pre-conditions:**
- Module downloaded via ksf_fa_downloader
- Module in FA modules/ directory

**Post-conditions:**
- Module activated in FA

**Basic Flow:**
1. User navigates to Setup > Module Administration
2. System displays available modules
3. User finds downloaded module
4. User clicks "Install"
5. FA native installation proceeds
6. Module activated

**Note:** This is NOT part of ksf_fa_downloader. This use case explains the next step.

---

### 2.7 UC-ERR-001: Handle Download Error

**Description:** Gracefully handle download failures.

**Primary Actor:** System

**Pre-conditions:**
- Download failed

**Post-conditions:**
- Error displayed
- Recovery options provided

**Error Scenarios:**

| Error | Message | Recovery |
|-------|---------|----------|
| Network timeout | "Connection timed out. Please try again." | Retry button |
| 404 Not Found | "Module repository not found." | Report issue |
| 403 Rate Limited | "GitHub rate limit reached." | Wait or add token |
| Disk full | "Insufficient disk space." | Free space and retry |
| Permission denied | "Cannot write to modules directory." | Check permissions |

---

### 2.8 UC-ERR-002: Handle Already Installed

**Description:** Handle attempt to download already-installed module.

**Primary Actor:** System

**Pre-conditions:**
- Module exists in modules/ directory

**Post-conditions:**
- Information displayed
- No duplicate downloaded

**Basic Flow:**
1. User clicks Download
2. System checks: is_dir($module_dir)
3. If exists:
   - Display: "Module already installed"
   - Show "View in Module Administration" link
4. No download attempted

---

## 3. Revision History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.0.0 | May 2026 | KSF Development Team | Initial specification |