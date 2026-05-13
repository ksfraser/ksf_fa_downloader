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
