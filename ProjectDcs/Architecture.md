# FA Module Downloader - Architecture

## Document Information

| Field | Value |
|-------|-------|
| Document Title | Technical Architecture Specification |
| Module | ksf_fa_downloader |
| Version | 1.0.0 |
| Author | KSF Development Team |
| Last Updated | May 2026 |

---

## 1. Architecture Overview

### 1.1 Design Philosophy

The `ksf_fa_downloader` module follows FrontAccounting's native module patterns while providing GitHub/Packagist integration for module acquisition. It is a utility module that enhances the module discovery experience without modifying core FA functionality.

### 1.2 Module Structure

```
ksf_fa_downloader/
├── hooks.php                      # FA lifecycle hooks
├── pages/
│   └── download.php               # UI page renderer
├── includes/
│   ├── ksf_fa_downloader.php      # Helper functions
│   └── downloader.inc             # Download logic
├── sql/                           # (empty - no DB tables)
├── tests/
│   ├── bootstrap.php
│   └── Unit/
│       └── DownloaderTest.php
└── ProjectDcs/
    └── ProjectDcs/
```

### 1.3 Component Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                         FrontAccounting                            │
├─────────────────────────────────────────────────────────────────┤
│                                                                  │
│  ┌─────────────────────────────────────────────────────────────┐ │
│  │                  hooks.php                                   │ │
│  │  - FA lifecycle hooks                                       │ │
│  │  - Page registration (Setup > Download FA Modules)          │ │
│  └───────────────────────────┬─────────────────────────────────┘ │
│                              │                                   │
│  ┌──────────────────────────▼─────────────────────────────────┐ │
│  │              pages/download.php                              │ │
│  │  - FA page rendering (page(), end_page())                   │ │
│  │  - Module list display                                      │ │
│  │  - Download button handling                                 │ │
│  └───────────────────────────┬─────────────────────────────────┘ │
│                              │                                   │
│  ┌───────────────────────────▼─────────────────────────────────┐ │
│  │              includes/downloader.inc                         │ │
│  │  - fa_downloader_render_page()                              │ │
│  │  - fa_downloader_download_module()                          │ │
│  │  - Module listing logic                                     │ │
│  └───────────────────────────┬─────────────────────────────────┘ │
│                              │                                   │
│  ┌───────────────────────────▼─────────────────────────────────┐ │
│  │              GitHub/Packagist API                            │ │
│  │  - Repository listing                                       │ │
│  │  - ZIP download                                             │ │
│  │  - Module extraction                                        │ │
│  └─────────────────────────────────────────────────────────────┘ │
│                                                                  │
└─────────────────────────────────────────────────────────────────┘
```

---

## 2. Core Components

### 2.1 hooks.php

FrontAccounting lifecycle hooks for module registration.

```php
// Module installation hook
function ksf_fa_downloader_install() { ... }

// Module activation hook
function ksf_fa_downloader_init() { ... }

// Page registration
add_access_hook(...);
add_module_options_tab(...);
```

### 2.2 pages/download.php

FA page renderer with download functionality.

```php
// Render the module download page
page(_("Download FA Modules"), false, false, "", "");
fa_downloader_render_page();
end_page();
```

### 2.3 includes/downloader.inc

Download logic and module listing.

```php
// Main page renderer
function fa_downloader_render_page() { ... }

// Download a module
function fa_downloader_download_module($module_name) { ... }

// Check if module exists
function fa_downloader_module_exists($module_name) { ... }
```

### 2.4 includes/ksf_fa_downloader.php

Utility helper functions.

```php
// Check if module directory exists in FA modules/
function fa_downloader_module_exists(string $module_name): bool { ... }
```

---

## 3. Data Flow

### 3.1 Page Load Flow

```
FA navigates to Download FA Modules
    │
    ▼
pages/download.php loads
    │
    ▼
FA page structure initialized
    │
    ▼
fa_downloader_render_page() called
    │
    ▼
Includes downloader.inc
    │
    ▼
Fetches module list from GitHub
    │
    ▼
Checks installation status
    │
    ▼
Renders module table
    │
    ▼
FA page footer
```

### 3.2 Download Flow

```
User clicks Download button
    │
    ▼
Form submits module name
    │
    ▼
fa_downloader_download_module() called
    │
    ▼
Check if already downloaded
    │
    ▼
Build GitHub URL: github.com/ksfraser/{module}
    │
    ▼
Download ZIP from GitHub
    │
    ├── With token: Bearer authentication
    └── Without token: Anonymous
    │
    ▼
Extract ZIP to modules/{module}/
    │
    ▼
Verify extraction success
    │
    ▼
Display success message
    │
    ▼
Refresh module list with new status
```

---

## 4. Module Registry

### 4.1 Hardcoded Module List

```php
$available_modules = [
    'ksf_FA_Assets' => [
        'description' => 'Equipment assets with depreciation',
        'source' => 'github',
        'repo' => 'ksfraser/ksf_FA_Assets',
    ],
    'ksf_FA_Subscriptions' => [
        'description' => 'On-demand recurring billing',
        'source' => 'github',
        'repo' => 'ksfraser/ksf_FA_Subscriptions',
    ],
    // ... more modules
];
```

### 4.2 Module Source Mapping

| Source | Download Method | URL Pattern |
|--------|-----------------|-------------|
| github | GitHub API ZIP | `https://github.com/ksfraser/{module}/archive/refs/heads/main.zip` |
| packagist | Composer | `composer require ksfraser/{module}` |

---

## 5. GitHub Integration

### 5.1 API Endpoints

```php
// Get repository info
GET https://api.github.com/repos/ksfraser/{module}

// Download ZIP
GET https://github.com/ksfraser/{module}/archive/refs/heads/main.zip
```

### 5.2 Rate Limiting

| Method | Limit | Window |
|--------|-------|--------|
| Unauthenticated | 60 | per hour |
| Authenticated (token) | 5000 | per hour |

### 5.3 Token Configuration

```php
// In environment or config
$GITHUB_TOKEN = 'ghp_xxx...';

// Usage
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $GITHUB_TOKEN,
]);
```

---

## 6. File System Operations

### 6.1 Module Directory

```php
$modules_dir = dirname(__FILE__) . '/../../modules/';
// Result: {FA_ROOT}/modules/
```

### 6.2 Extraction

```php
// Extract downloaded ZIP
$zip = new ZipArchive();
$zip->open($tmp_file);
$zip->extractTo($modules_dir);
$zip->close();

// Rename extracted folder to module name
$extracted = $modules_dir . $module . '-main';
if (is_dir($extracted)) {
    rename($extracted, $modules_dir . $module);
}
```

---

## 7. Dependencies

### 7.1 PHP Extensions

| Extension | Purpose |
|-----------|---------|
| curl | HTTP requests to GitHub |
| zip | ZIP extraction |

### 7.2 FrontAccounting Functions

| Function | Purpose |
|----------|---------|
| `page()` | Initialize FA page |
| `end_page()` | Close FA page |
| `add_access_hook()` | Permission check |
| `add_module_options_tab()` | Menu registration |
| `db_query()` | Database operations (if needed) |

---

## 8. Error Handling

### 8.1 Download Errors

| Error | Handling |
|-------|----------|
| Network failure | Display error message, suggest retry |
| Rate limited | Suggest using GitHub token |
| Module not found | Remove from registry or mark unavailable |
| Extraction failed | Rollback, display error |

### 8.2 Overwrite Protection

```php
if (is_dir($modules_dir . $module)) {
    display_message("Module already exists. Use Module Administration to reinstall.");
    return;
}
```

---

## 9. Revision History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.0.0 | May 2026 | KSF Development Team | Initial specification |