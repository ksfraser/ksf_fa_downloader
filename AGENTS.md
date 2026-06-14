# AGENTS.md - ksf_fa_downloader#

## Architecture Overview#

**FA Tool** for downloading and managing FA modules from GitHub with dynamic repository discovery.

### Core Principles#
- **SOLID**, **DRY**, **TDD**, **DI**, **SRP**#

## Repository Structure#

```
ksf_fa_downloader/
├── src/#
│   ├── Downloader/#
│   │   ├── GitHubDownloader.php#
│   │   └── ModuleInstaller.php#
│   └── Services/#
│       └── RepoDiscoveryService.php#
├── scripts/#
│   └── downloader.php#
├── composer.json#
└── ProjectDocs/#
```

## Dependencies#

- **ksf_fa_downloader_core** (business logic)#
- **GitHub API** (repo discovery)#

## Development Workflow

All development is done in the **devel tree** (`~/Documents/ksf_fa_downloader`).

### Workflow Steps
1. **Develop** in this repo (feature branches preferred)
2. **Test**: run repo-appropriate tests
3. **Lint**: `php -l` on modified PHP files (no syntax errors)
4. **Commit** and **Push** branch to GitHub
5. **Merge** to `master` when ready
6. **Push** `master` to GitHub

*No UAT bind point in `~/ksf_Infrastructure/fa_modules/ksf_fa_downloader` — this repo is consumed via Composer path repos or other means.*

