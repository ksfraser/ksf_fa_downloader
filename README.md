# ksf_fa_downloader - FA Module Downloader

Download ksf_FA_* modules from GitHub/Packagist into your FrontAccounting modules directory.

## Overview

This module provides a UI in FrontAccounting that lists all available `ksf_FA_*` modules and allows downloading them to the FA modules directory. **It does NOT install modules** - after downloading, use FA's native **Setup > Module Administration** to activate them.

## Features

### Module Listing
- Lists 25+ available ksf_FA_* modules
- Shows description and installation status
- Indicates which modules are already installed

### Download Sources
- **GitHub** (default): Downloads from `github.com/ksfraser/`
- **Packagist**: Can install via `composer require ksfraser/ksf_fa_*`

### Available Modules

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
| + 15 more modules |

## Installation

### Option 1: Manual Install
1. Copy `ksf_fa_downloader` to your FA `modules/` directory
2. Go to **Setup > Module Administration**
3. Click **Install** next to `ksf_fa_downloader`
4. Access: **Setup > Download FA Modules**

### Option 2: Via Composer (if using ksf_Infrastructure)
```bash
composer require ksfraser/ksf_fa_downloader --dev
```

## Usage

1. Navigate to **Setup > Download FA Modules**
2. Review the list of available modules
3. Click **Download** next to any module you want
4. After download completes, go to **Setup > Module Administration**
5. Find the module and click **Install** to activate it

## Requirements

- FrontAccounting 2.4+
- PHP 7.4+ with curl extension
- GitHub token (optional, for higher rate limits)

## Module Coupling

All ksf_FA_* modules are **loosely coupled**:
- Modules work standalone
- Optional integrations (e.g., TravelExpense → Projects) work when both installed
- No module is required by another (except this downloader helps get them all)

## File Structure

```
ksf_fa_downloader/
├── hooks.php              # FA lifecycle hooks
├── pages/
│   └── download.php      # UI for downloading modules
├── includes/
│   ├── ksf_fa_downloader.php  # Module class
│   └── downloader.inc        # Download functions
├── sql/                   # (optional, not needed)
└── tests/
    ├── bootstrap.php
    └── Unit/
        └── DownloaderTest.php
```

## Notes

- Uses GitHub token `GITHUB_TOKEN` env var if set (for higher API rate limits)
- Modules are downloaded as ZIP from GitHub and extracted to `modules/`
- After downloading, modules appear in FA's native module installer
- This follows the same pattern as FA's built-in module installer
