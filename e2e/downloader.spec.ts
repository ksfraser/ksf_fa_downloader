import { test, expect } from '@playwright/test';

const FA_USER = process.env.FA_USER ?? 'admin';
const FA_PASS = process.env.FA_PASS ?? 'admin';
const FA_COMPANY = process.env.FA_COMPANY ?? 'ksf_fa';
const DOWNLOADER_BASE = '/modules/ksf_fa_downloader/index.php';

/**
 * Log into FrontAccounting.
 */
async function login(page: import('@playwright/test').Page): Promise<void> {
    await page.goto('/');

    const username = page.locator('input[name="user_name_entry_field"]');
    if (await username.isVisible()) {
        await username.fill(FA_USER);
        await page.locator('input[name="password"]').fill(FA_PASS);
        await page.locator('select[name="company_login_name"]').selectOption(FA_COMPANY);
        await page.locator('input[type="submit"]').click();
        await page.waitForURL((url) => !url.pathname.includes('login'), {
            timeout: 15000,
        });
    }

    await page.waitForLoadState('domcontentloaded');
}

/**
 * Delete every configured download target so we start from a clean slate.
 */
async function clearAllTargets(page: import('@playwright/test').Page): Promise<void> {
    await page.goto(`${DOWNLOADER_BASE}?view=targets`);
    await page.waitForLoadState('domcontentloaded');

    let count = await page.locator('a:has-text("Delete")').count();
    while (count > 0) {
        page.once('dialog', (dialog) => dialog.accept());
        await page.locator('a:has-text("Delete")').first().click();
        await page.waitForLoadState('domcontentloaded');
        count = await page.locator('a:has-text("Delete")').count();
    }
}

/**
 * Ensure a properly configured GitHub user target exists.
 */
async function ensureTarget(
    page: import('@playwright/test').Page,
): Promise<string> {
    const targetName = 'ksfraser-github';
    await page.goto(`${DOWNLOADER_BASE}?view=targets`);

    const existing = await page.getByRole('cell', { name: targetName, exact: true }).count();
    if (existing > 0) {
        return targetName;
    }

    await page.locator('input[name="name"]').fill(targetName);
    await page.locator('select[name="source_type"]').selectOption('github_user');
    await page.locator('input[name="base_url"]').fill('https://api.github.com/users/ksfraser');
    await page.locator('input[name="search_pattern"]').fill('ksf_FA*');
    await page.locator('select[name="auth_type"]').selectOption('none');
    await page.locator('input[name="enabled"]').check();
    await page.locator('button[name="save_target"]').click();
    await page.waitForLoadState('domcontentloaded');

    return targetName;
}

test.describe('ksf_fa_downloader E2E', () => {
    test.beforeEach(async ({ page }) => {
        await login(page);
    });

    test('targets page loads after login', async ({ page }) => {
        await page.goto(`${DOWNLOADER_BASE}?view=targets`);
        await expect(
            page.locator('h3:has-text("FA Module Download Targets")'),
        ).toBeVisible();
        await expect(page.locator('h3:has-text("Search Targets")')).toBeVisible();
    });

    test('can add a download target', async ({ page }) => {
        await clearAllTargets(page);
        const targetName = await ensureTarget(page);

        await expect(page.getByRole('cell', { name: targetName, exact: true })).toBeVisible();
    });

    test('search page renders transport mode radios', async ({ page }) => {
        await ensureTarget(page);
        await page.goto(`${DOWNLOADER_BASE}?view=search`);
        await page.waitForLoadState('domcontentloaded');

        await expect(page.locator('input[name="transport_mode"][value="files"]')).toBeVisible();
        await expect(page.locator('input[name="transport_mode"][value="shallow"]')).toBeVisible();
        await expect(page.locator('input[name="transport_mode"][value="full"]')).toBeVisible();
        await expect(page.locator('select[name="target_id"]')).toBeVisible();
        await expect(
            page.locator('button[name="search"], input[name="search"]').first(),
        ).toBeVisible();
    });

    test('can search and download a module', async ({ page }) => {
        await clearAllTargets(page);
        await ensureTarget(page);

        await page.goto(`${DOWNLOADER_BASE}?view=search`);
        await page.waitForLoadState('domcontentloaded');
        // First enabled target is auto-preselected by SearchForm.
        await page
            .locator('button[name="search"], input[name="search"]')
            .first()
            .click();
        await page.waitForLoadState('domcontentloaded');

        // The page must NOT show a PHP Parse Error, Fatal error, or TypeError.
        await expect(page.locator('body')).not.toContainText(
            /Parse Error|Fatal error|TypeError/,
        );
        await expect(page).not.toHaveURL(/error/);

        // Attempt a download on the first non-installed module.
        const downloadButtons = page.locator('button[name^="download_"]');
        const buttonCount = await downloadButtons.count();
        expect(buttonCount).toBeGreaterThan(0, 'Expected at least one downloadable module');

        const buttonName = await downloadButtons.first().getAttribute('name');
        const moduleName = buttonName!.replace('download_', '');

        await downloadButtons.first().click();
        await page.waitForLoadState('domcontentloaded');

        // The page must NOT show a PHP Parse Error, Fatal error, or TypeError
        // (the bug we fixed). A successful download or a validation error
        // (e.g. "module directory already exists") are both valid outcomes.
        await expect(page.locator('body')).not.toContainText(
            /Parse Error|Fatal error|TypeError/,
        );
        await expect(page).not.toHaveURL(/error/);

        // Confirm some download result message was rendered (success or error banner).
        const bodyText = await page.locator('body').innerText();
        expect(bodyText).toMatch(
            /Module .* downloaded|already exists|Download failed|error/i,
        );
    });

    test('downloads a not-installed module and confirms success', async ({ page }) => {
        await clearAllTargets(page);
        await ensureTarget(page);

        await page.goto(`${DOWNLOADER_BASE}?view=search`);
        await page.waitForLoadState('domcontentloaded');
        await page
            .locator('button[name="search"], input[name="search"]')
            .first()
            .click();
        await page.waitForLoadState('domcontentloaded');

        // No PHP crash on search.
        await expect(page.locator('body')).not.toContainText(
            /Parse Error|Fatal error|TypeError/,
        );
        await expect(page).not.toHaveURL(/error/);

        // Click the first download button (for a not-installed module).
        const downloadButtons = page.locator('button[name^="download_"]');
        expect(await downloadButtons.count()).toBeGreaterThan(0);

        const buttonName = await downloadButtons.first().getAttribute('name');
        const moduleName = buttonName!.replace('download_', '');

        await downloadButtons.first().click();
        await page.waitForLoadState('domcontentloaded');

        // No PHP crash after download click.
        await expect(page.locator('body')).not.toContainText(
            /Parse Error|Fatal error|TypeError/,
        );
        await expect(page).not.toHaveURL(/error/);

        // Confirm a download result was rendered.
        const bodyText = await page.locator('body').innerText();
        expect(bodyText).toMatch(
            /Module .* downloaded|already exists|Download failed/i,
        );

        // Re-run search to confirm the module now shows as installed (if download succeeded).
        await page
            .locator('button[name="search"], input[name="search"]')
            .first()
            .click();
        await page.waitForLoadState('domcontentloaded');

        // If the download succeeded (not "already exists"), the module should show "Yes".
        if (!bodyText.includes('already exists')) {
            await expect(
                page.locator(`tr:has-text("${moduleName}") td:has-text("Yes")`),
            ).toBeVisible();
        }
    });
});
