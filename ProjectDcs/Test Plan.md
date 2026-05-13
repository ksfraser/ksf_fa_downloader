# FA Module Downloader - Test Plan

## Document Information

| Field | Value |
|-------|-------|
| Document Title | Test Plan |
| Module | ksf_fa_downloader |
| Version | 1.0.0 |
| Author | KSF Development Team |
| Last Updated | May 2026 |

---

## 1. Test Overview

### 1.1 Scope

**In Scope:**
- Download logic
- Module listing
- Status detection
- GitHub integration

**Out of Scope:**
- FA native module installation
- Module dependencies
- Module configuration

---

## 2. Test Cases

### 2.1 Download Tests

#### TC-DOWN-001: Module Exists Detection

**Test ID:** TC-DOWN-001  
**Priority:** High

**Steps:**
1. Check if module directory exists
2. Assert detection works correctly

**Test Data:**
```php
// Setup: Create test module directory
mkdir('/tmp/modules/test_module');

// Test
$result = fa_downloader_module_exists('test_module');
assert($result === true);

// Cleanup
rmdir('/tmp/modules/test_module');
```

**Expected Result:** Function returns true when directory exists

---

#### TC-DOWN-002: Module Not Exists Detection

**Test ID:** TC-DOWN-002  
**Priority:** High

**Steps:**
1. Check non-existent module
2. Assert detection returns false

**Expected Result:** Function returns false when directory doesn't exist

---

#### TC-DOWN-003: GitHub ZIP Download

**Test ID:** TC-DOWN-003  
**Priority:** High

**Pre-conditions:**
- Valid GitHub repository

**Steps:**
1. Request ZIP archive from GitHub
2. Assert response is ZIP file
3. Assert file saved to temp

**Expected Result:** ZIP downloaded successfully

---

#### TC-DOWN-004: ZIP Extraction

**Test ID:** TC-DOWN-004  
**Priority:** High

**Steps:**
1. Create sample ZIP with structure:
   ```
   module-main/
       ├── hooks.php
       └── module.json
   ```
2. Extract to modules directory
3. Assert files extracted to modules/module-main/

**Expected Result:** ZIP extracted correctly

---

#### TC-DOWN-005: Rename Extracted Folder

**Test ID:** TC-DOWN-005  
**Priority:** High

**Steps:**
1. Extract ZIP to temp location
2. Rename extracted folder to module name
3. Assert folder name matches module

**Expected Result:** Folder renamed correctly

---

### 2.2 Module Listing Tests

#### TC-LIST-001: Display Module Table

**Test ID:** TC-LIST-001  
**Priority:** High

**Steps:**
1. Render page with mock modules
2. Assert table contains module rows
3. Assert status column present

**Expected Result:** Table renders with all modules

---

#### TC-LIST-002: Filter Installed Modules

**Test ID:** TC-LIST-002  
**Priority:** Medium

**Steps:**
1. Set up with some modules installed
2. Filter by "Installed"
3. Assert only installed shown

**Expected Result:** Filter works correctly

---

#### TC-LIST-003: Filter Not Installed Modules

**Test ID:** TC-LIST-003  
**Priority:** Medium

**Steps:**
1. Set up with some modules installed
2. Filter by "Not Installed"
3. Assert only not-installed shown

**Expected Result:** Filter works correctly

---

### 2.3 Error Handling Tests

#### TC-ERR-001: Network Timeout Handling

**Test ID:** TC-ERR-001  
**Priority:** High

**Steps:**
1. Simulate network timeout
2. Assert error message returned
3. Assert no partial files left

**Expected Result:** Graceful error handling

---

#### TC-ERR-002: Rate Limit Response

**Test ID:** TC-ERR-002  
**Priority:** Medium

**Steps:**
1. Simulate GitHub 403 response
2. Assert appropriate error message
3. Assert token suggestion if applicable

**Expected Result:** Rate limit message displayed

---

#### TC-ERR-003: Already Exists Message

**Test ID:** TC-ERR-003  
**Priority:** High

**Steps:**
1. Attempt download of installed module
2. Assert message: "Module already exists"

**Expected Result:** No download attempted, message shown

---

### 2.4 Integration Tests

#### TC-INT-001: Full Download Flow

**Test ID:** TC-INT-001  
**Priority:** Critical

**Pre-conditions:**
- Valid test repository
- Write access to test modules directory

**Steps:**
1. Start with clean modules directory
2. Call download function for test module
3. Assert module extracted
4. Assert files present

**Expected Result:** Complete flow successful

---

#### TC-INT-002: Concurrent Download Prevention

**Test ID:** TC-INT-002  
**Priority:** Low

**Steps:**
1. Start download
2. Attempt same download again
3. Assert second fails or waits

**Expected Result:** No conflicts

---

## 3. Traceability Matrix

| Requirement | Test Case |
|-------------|-----------|
| FR-LIST-001 | TC-LIST-001, TC-LIST-002, TC-LIST-003 |
| FR-DOWN-001 | TC-DOWN-003, TC-INT-001 |
| FR-DOWN-002 | TC-DOWN-004, TC-DOWN-005 |
| FR-DOWN-003 | TC-DOWN-001, TC-DOWN-002, TC-ERR-003 |
| FR-GIT-002 | TC-ERR-002 |

---

## 4. Revision History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.0.0 | May 2026 | KSF Development Team | Initial test plan |