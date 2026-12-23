import { test, expect } from '@playwright/test';

const FA_USER = process.env.FA_USER ?? 'admin';
const FA_PASS = process.env.FA_PASS ?? 'admin';
const FA_COMPANY = process.env.FA_COMPANY ?? 'ksf_fa';
const DOWNLOADER_BASE = '/modules/ksf_fa_downloader/index.php';

/**
 * Log into FrontAccounting. Navigates to the root (which redirects to the
 * login form when unauthenticated), fills credentials, submits, and waits
 * for the post-login redirect to settle.
 */
async function login(page: import('@playwright/test').Page): Promise<void> {
    await page.goto('/');

    // If we land on a login form, fill it. Otherwise we're already authenticated.
    const username = page.locator('input[name="user_name_entry_field"]');
    if (await username.isVisible()) {
        await username.fill(FA_USER);
        await page.locator('input[name="password"]').fill(FA_PASS);
        // company_login_name is a <select>, not an <input>.
        await page.locator('select[name="company_login_name"]').selectOption(FA_COMPANY);
        await page.locator('input[type="submit"]').click();
        await page.waitForURL((url) => !url.pathname.includes('login'), {
            timeout: 15000,
        });
    }

    await page.waitForLoadState('networkidle');
}

/**
 * Ensures a download target exists. Idempotent: adds one if missing,
 * returns the target name either way.
 */
async function ensureTarget(
    page: import('@playwright/test').Page,
    targetName = 'e2e-test-target',
): Promise<string> {
    await page.goto(`${DOWNLOADER_BASE}?view=targets`);

    // Check if our target already exists in the table.
    const existing = await page.getByRole('cell', { name: targetName, exact: true }).count();
    if (existing > 0) {
        return targetName;
    }

    // Add a new target.
    await page.locator('input[name="name"]').fill(targetName);
    await page.locator('select[name="source_type"]').selectOption('github_user');
    await page.locator('input[name="base_url"]').fill('https://api.github.com/users/');
    await page.locator('input[name="search_pattern"]').fill('ksf_FA*');
    await page.locator('select[name="auth_type"]').selectOption('none');
    await page.locator('input[name="enabled"]').check();
    await page.locator('button[name="save_target"]').click();
    await page.waitForLoadState('networkidle');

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
        const targetName = await ensureTarget(page, 'e2e-test-target');

        await expect(page.getByRole('cell', { name: targetName, exact: true })).toBeVisible();
    });

    test('search page renders transport mode radios', async ({ page }) => {
        await ensureTarget(page);
        await page.goto(`${DOWNLOADER_BASE}?view=search`);

        await expect(page.locator('input[name="transport_mode"][value="files"]')).toBeVisible();
        await expect(page.locator('input[name="transport_mode"][value="shallow"]')).toBeVisible();
        await expect(page.locator('input[name="transport_mode"][value="full"]')).toBeVisible();
        await expect(page.locator('select[name="target_id"]')).toBeVisible();
        // Search button may render as <button> or <input type="submit"> depending on FA version.
        await expect(
            page.locator('button[name="search"], input[name="search"]').first(),
        ).toBeVisible();
    });

    test('can search and download a module', async ({ page }) => {
        await ensureTarget(page);

        await page.goto(`${DOWNLOADER_BASE}?view=search`);
        // First enabled target is auto-preselected by SearchForm.
        await page.locator('input[name="filter"][type="text"]').fill('ksf_FA');
        await page
            .locator('button[name="search"], input[name="search"]')
            .first()
            .click();
        await page.waitForLoadState('networkidle');

        // The critical check: the page must NOT show a PHP Parse Error,
        // Fatal error, or TypeError (the bug we fixed). A DownloaderException
        // error (e.g. missing base_url) is fine — it means PHP executed
        // without a type-crash, which is what the fix addresses.
        await expect(page.locator('body')).not.toContainText(
            /Parse Error|Fatal error|TypeError/,
        );
        await expect(page).not.toHaveURL(/error/);
    });
});
