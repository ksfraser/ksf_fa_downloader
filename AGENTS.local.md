<!-- Repo-specific appendix to the shared AGENTS.md. Generic conventions live in AGENTS_ARCH.md (hardlinked). -->

```markdown
# ksf_fa_downloader
## Architecture Overview
**FA Tool** for downloading and managing FA modules from GitHub with dynamic repository discovery.
## Repository Structure
```
ksf_fa_downloader/
├── src/
│   ├── Downloader/
│   │   ├── GitHubDownloader.php
│   │   └── ModuleInstaller.php
│   └── Services/
│       └── RepoDiscoveryService.php
├── scripts/
│   └── downloader.php
├── composer.json
└── ProjectDocs/
```
## Dependencies
- **ksf_fa_downloader_core** (business logic)
- **GitHub API** (repo discovery)
*No UAT bind point in `~/ksf_Infrastructure/fa_modules/ksf_fa_downloader` — this repo is consumed via Composer path repos or other means.*
```
