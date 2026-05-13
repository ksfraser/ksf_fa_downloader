# FA Module Downloader - Business Requirements

## Document Information

| Field | Value |
|-------|-------|
| Document Title | Business Requirements Specification |
| Module | ksf_fa_downloader |
| Version | 1.0.0 |
| Author | KSF Development Team |
| Last Updated | May 2026 |

---

## 1. Project Overview

### 1.1 Purpose Statement

The `ksf_fa_downloader` module provides a user interface within FrontAccounting for downloading available `ksf_FA_*` modules from GitHub or Packagist directly into the FA modules directory. It serves as a centralized module discovery and acquisition tool that complements FA's native module installer.

### 1.2 Problem Statement

Organizations using FrontAccounting with KSF modules face several challenges:

- **Discovery**: Finding and identifying available ksf_FA_* modules
- **Manual Installation**: Downloading modules manually from GitHub/Packagist
- **Version Management**: Tracking which modules are available and their status
- **Configuration**: Setting up GitHub tokens for higher API rate limits

The FA Module Downloader addresses these by providing:
- Centralized module listing with descriptions
- One-click download functionality
- Installation status indicators
- GitHub API integration for downloads

### 1.3 Module Positioning

```
FrontAccounting
    └── Setup
        └── Module Administration (FA native)
        └── Download FA Modules (ksf_fa_downloader)
```

---

## 2. Scope Definition

### 2.1 In-Scope Features

#### Module Listing
- Display available ksf_FA_* modules
- Show module description and features
- Indicate installation status (installed/not installed)
- Show module source (GitHub/Packagist)

#### Download Functionality
- Download modules from GitHub
- Download modules via Composer/Packagist
- Extract modules to FA modules directory
- GitHub token support for rate limit handling

#### Status Management
- Detect installed modules
- Show which modules are ready for FA's native install
- Track download status

### 2.2 Out-of-Scope Features

- **Module Installation**: This module ONLY downloads; it does NOT install
- Module configuration/settings
- Module uninstallation
- Module updates/upgrades
- Module dependency resolution

### 2.3 Available Modules

The downloader lists the following modules:

| Module | Description |
|--------|-------------|
| ksf_FA_Assets | Equipment assets with depreciation |
| ksf_FA_Subscriptions | On-demand recurring billing |
| ksf_FA_Service | Field service and work orders |
| ksf_FA_KnowledgeBase | FAQ and knowledge base |
| ksf_FA_Fleet | Vehicle fleet with inspections |
| ksf_FA_TravelExpense | Travel and expense management |
| ksf_FA_HRM | Human resources management |
| ksf_FA_ProjectManagement | Project management |
| ksf_FA_Timesheets | Time tracking |
| ksf_FA_Leave | Leave management |
| ksf_FA_CRM | Customer relationship management |
| ksf_FA_Calendar | Calendar and scheduling |
| ksf_FA_WarrantyManagement | Warranty tracking |
| ksf_FA_DocumentManager | Document storage |
| ksf_FA_ReportBuilder | Custom report builder |
| ksf_FA_NotificationManager | System notifications |
| ksf_FA_ExportManager | Data export utilities |
| ksf_FA_ImportManager | Data import utilities |
| ksf_FA_QuickBooks | QuickBooks integration |
| ksf_FA_Xero | Xero integration |
| ksf_FA_Stripe | Stripe payment integration |
| ksf_FA_PayPal | PayPal integration |
| ksf_FA_Shipping | Shipping rate comparison |
| ksf_FA_InventoryCount | Cycle counting |
| ksf_FA_QualityControl | QC inspections |

---

## 3. Integration Dependencies

### 3.1 FrontAccounting Requirements

| Requirement | Version | Purpose |
|-------------|---------|---------|
| FrontAccounting | 2.4+ | Platform |
| PHP curl extension | - | HTTP downloads |
| PHP 7.4+ | 7.4+ | Runtime |

### 3.2 External Services

| Service | Purpose | Rate Limit |
|---------|---------|-------------|
| GitHub API | Download modules | 60/hr (unauthenticated), 5000/hr (token) |
| Packagist | Composer packages | N/A |

### 3.3 Configuration

```php
// Optional: Set in environment or FA config
GITHUB_TOKEN=ghp_xxxxxxxxxxxx  // For higher rate limits
```

---

## 4. User Workflow

### 4.1 Download Module Flow

```
User navigates to Download FA Modules
    │
    ▼
Page displays module list
    │
    ├── Module already installed → Shows "Installed" status
    │
    └── Module not installed → Shows "Download" button
    │
    ▼
User clicks Download
    │
    ▼
Module downloaded from GitHub
    │
    ▼
Module extracted to modules/ directory
    │
    ▼
Message: "Download complete"
    │
    ▼
User navigates to Module Administration
    │
    ▼
User clicks "Install" for new module
```

### 4.2 Two-Step Process

| Step | Location | Action |
|------|----------|--------|
| 1. Download | Download FA Modules | Copies module to modules/ |
| 2. Install | Module Administration | Activates module in FA |

---

## 5. Security Considerations

### 5.1 Download Sources

- **GitHub**: Official ksfraser organization repositories only
- **Packagist**: Only ksfraser packages

### 5.2 File System

- Modules extracted to FA's modules directory
- Overwrite protection (warns if module exists)
- Sanitized filenames

### 5.3 Rate Limiting

- GitHub token recommended for high-volume usage
- Graceful handling of rate limit errors

---

## 6. Revision History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 1.0.0 | May 2026 | KSF Development Team | Initial specification |