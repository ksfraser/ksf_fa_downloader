<!-- Repo-specific appendix to the shared AGENTS.md. Generic conventions live in AGENTS_ARCH.md (hardlinked). -->

```markdown
# ksf_fa_downloader
## Architecture Overview
**FA Tool** for downloading and managing FA modules from GitHub with dynamic repository discovery.
```

## Convention (entry point / routing)

- We do **NOT** use an `index.php` front-controller/router pattern with `.htaccess` files pointing to it.
- We do **NOT** use a `pages/*` directory of standalone page scripts.
- UI is split into SRP renderers under `src/Ksfraser/FADownloader/UI/` (one class per page: `TargetsView`, `SearchView`, `HistoryView`) plus shared `Form`, `NavBar`, `SimpleTable`, `Messages`, `SourceTypeGuide`, `SearchForm`.
- Layout convention: **summary table first, then the data-entry form** (FA convention).
- Cross-view navigation via `NavBar` SRP component rendered on every view.
- Form submission buttons via `FormFooter` (ksf_FA_Common) instead of raw `Form::submit()`.
- Master summary tables via `MasterSummaryTable` (ksf_FA_Common) with fallback to bundled `MasterTable`/`SimpleTable`.
- Search form (target + filter + button) owned by `SearchForm` SRP class.
- A single module entry point at `index.php` bootstraps via `Bootstrap`, checks capability (`user_check_access`), then calls the matching SRP view's `render()`.

## Repository Structure (current, v1.1.0)
```
ksf_fa_downloader/
├── _init/config          # plain text control file (Name: ksf_fa_downloader, Version: 2.4.3-1, Build: 1.1.0)
├── hooks.php             # FA extension hooks (install_options/install_access/activate_extension/upgrade_module)
├── index.php             # front controller (?view=targets|search|history) — single module entry point
├── bin/check-upgrades.php  # cron/CLI upgrade check
├── composer.json         # PSR-4 Ksfraser\FADownloader\ -> src/Ksfraser/FADownloader/, requires ksfraser/ksf-fa-common
├── sql/                  # 0_ prefixed tables (db_import resolves 0_ -> TB_PREF)
├── src/Ksfraser/FADownloader/{Auth,Contract,Db,Exception,Http,Model,Repository,Service,Source,UI,Util,Bootstrap.php}
├── tests/{bootstrap,Unit,Integration}
├── ProjectDcs/           # BRS, FRS, RTM, Test Plan, UAT Plan, Use Case, Architecture
└── AGENTS.local.md       # this file
```

## Dependencies
- Runtime: PHP 7.3+, ext-curl, ext-zip; optional ext-mysqli (cron CLI) and `git` binary.
- Composer: `ksfraser/ksf-fa-common: ^1.0` (for `MasterSummaryTable`, `FormFooter`).
- Dev: PHPUnit ^10 + `ksfraser/famock`.
- No UAT bind point in `~/ksf_Infrastructure/fa_modules/ksf_fa_downloader` — consumed via Composer path repos or copied into `modules/`.

## Environment variables
- `FA_MODULES_DIR` — overrides the FA modules directory path (used by `Bootstrap::modulesDir()`). Default: computed as 4 levels up from `src/Ksfraser/FADownloader/`.
- `FA_PATH_TO_ROOT` — overrides `$path_to_root` in `index.php`. Default: `../../`. Must be a relative path (not absolute) because FA reuses `$path_to_root` for both PHP includes and HTML/CSS URL prefixes. Set to `../../../` for deeper directory layouts like `public_html/accounting/modules/`.

## Integration testing
- Live instance: **FrontAccounting on port 8090** (rootful `ksfii_app-fa`).
- Credentials: user `opencode` / pass `opencode`.
- Tooling: `curl` and `chromium` available for end-to-end smoke tests of the downloader pages.
- Unit suite: `vendor/bin/phpunit --no-coverage` → 52 tests / 142 assertions (green).
- Integration (live-mysqli) suite: `vendor/bin/phpunit -c phpunit.integration.xml` — needs a scratch MySQL DB; run separately, never mixed into the default run.

## UI Architecture (SRP components)

- Page renderer (e.g. `TargetsView`, `SearchView`, `HistoryView`) is the **section SRP** — it owns one screen section and composes sub-components in order:
  1. Menu tabs (`NavBar`)
  2. Section title (`Form::heading()` — shared utility, not its own SRP class)
  3. Summary table (`MasterSummaryTable` / `SimpleTable`)
  4. Data-entry form (`Form` + `SearchForm` / `FormFooter`)
  5. Optional secondary forms (ZIP upload, etc.)
- Shared UI widgets are their own SRP classes: `Form`, `NavBar`, `SimpleTable`, `Messages`, `SourceTypeGuide`, `SearchForm`.
- UI components receive data via DI/DTOs (constructor-injected models/repositories), not by reaching into globals or the request directly.
- A screen renders several SRP components sequentially — `TargetsView::render()` calls `NavBar::render()`, `MasterSummaryTable::render()`, then `renderEditor()` which uses `Form` + `FormFooter` + `SourceTypeGuide`.
- Raw `echo` HTML in page renderers is avoided; markup lives only in UI component classes.

## Unit Testing Standards

- Unit tests must verify **structure**, not just string existence. `assertStringContainsString('Some Text')` only confirms content is present; it does not confirm the element is inside the right parent, in the right order, or with the right attributes.
- Assert HTML relationships where they matter: button is inside the form/table, transport radio buttons are grouped in their own table, submit button is centered below the Target/Filter fields, menu tabs precede the summary table.
- A screen can render multiple SRP components — tests should verify each component's output appears in the expected sequence.
- UI tests use `ViewRenderTest`-style output capture; integration tests use `phpunit.integration.xml` with a scratch MySQL DB and are **never** mixed into the default unit run.

## Edit/Delete Pattern (link-based, no Ajax)

Edit/Delete row actions are rendered as regular `<a>` links (not form buttons) so they do **not** trigger FA's `JsHttpRequest` Ajax interception. This avoids the spinner hang that occurs when `JsHttpRequest` intercepts a form POST and the server returns full HTML instead of an Ajax XML response.

Pattern (in `index.php`):
```php
// GET-based edit/delete — regular links, no Ajax
if ($view === 'targets' && isset($_GET['edit_id'])) {
    $editing = $boot->targets()->findById((int) $_GET['edit_id']);
    if ($editing !== null) {
        $targetsView->setEditing($editing);
    }
}

if ($view === 'targets' && isset($_GET['delete_id'])) {
    if (!$hasCap('FA_DL_MANAGE')) {
        Messages::error(_('You do not have permission to delete download targets.'));
    } else {
        try {
            $boot->targets()->delete((int) $_GET['delete_id']);
            $targetsView->refresh();
            Messages::notify(_('Download target deleted.'));
        } catch (DownloaderException $e) {
            Messages::error($e->getMessage());
        }
    }
}
```

In `TargetsView::renderTable()`, Edit/Delete are rendered as:
```html
<a href="?view=targets&amp;edit_id=7" class="menu_option">Edit</a>
<a href="?view=targets&amp;delete_id=7" class="menu_option" onclick="return confirm('...')">Delete</a>
```

Do **not** use `$Ajax->activate()` or `ajaxsubmit`/`inputsubmit` button classes for row actions — `JsHttpRequest` will intercept form POSTs and the spinner will spin if the response isn't Ajax XML.

## Download transport modes

The Download page offers three radio-button transport modes (replaces the old
"full git history" checkbox):

| Mode | Label | Behaviour |
|------|-------|-----------|
| `files` | Just Files (Prod) | ZIP archive snapshot via GitHub codeload / GitLab archive. No `.git`, no history. |
| `shallow` | Shallow Clone (Integration) | `git clone --depth 1` of the default branch. Single commit depth. |
| `full` | Full Clone (Dev) | `git clone` with complete `.git` history. Development only. |

Default mode is `files`. The chosen mode is stored in the `.ksf_fa_downloader.json`
marker file (`transport_mode` field) and in the `ksf_downloader_downloads`
history table.

## Known blocker (FA core, not module code)
FA core's `local_extension()` hardcodes `'version' => '-'`, which fails `check_src_ext_version()`. Activation requires FA core commit `6a00b5d` (read version from `_init/config` via `get_control_file()`). Until applied:
- Security areas `FA_DL_MANAGE`/`FA_DL_DOWNLOAD`/`FA_DL_VIEW` are not registered
- Menu links do not appear under Setup
- POST actions fail with "do not have permission"
