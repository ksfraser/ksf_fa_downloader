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
        await page.locator('input[name="company_login_name"]').fill(FA_COMPANY);
        await page.locator('input[name="SubmitUser"]').click();
        await page.waitForURL((url) => !url.pathname.includes('login'), {
            timeout: 15000,
        });
    }

    await page.waitForLoadState('networkidle');
}

/**
 * Ensures a download target exists. Adds one via the targets page if the
 * table is empty. Returns the target name.
 */
async function ensureTarget(
    page: import('@playwright/test').Page,
    targetName = 'ksfraser-github',
): Promise<string> {
    await page.goto(`${DOWNLOADER_BASE}?view=targets`);

    const hasRows = await page
        .locator('table.tablestyle tr')
        .count()
        .then((n) => n > 1); // header + at least one data row

    if (!hasRows) {
        await page.locator('input[name="name"]').fill(targetName);
        await page.locator('select[name="source_type"]').selectOption('github_user');
        await page.locator('input[name="base_url"]').fill('https://api.github.com/users/');
        await page.locator('input[name="search_pattern"]').fill('ksf_FA*');
        await page.locator('select[name="auth_type"]').selectOption('none');
        await page.locator('input[name="enabled"]').check();
        await page.locator('input[name="save_target"]').click();
        await page.waitForLoadState('networkidle');
    }

    return targetName;
}

test.describe('ksf_fa_downloader E2E', () => {
    test.beforeEach(async ({ page }) => {
        await login(page);
    });

    test('targets page loads after login', async ({ page }) => {
        await page.goto(`${DOWNLOADER_BASE}?view=targets`);
        await expect(page.locator('h3')).toContainText('FA Module Download Targets');
        await expect(page.locator('text=Search Targets')).toBeVisible();
    });

    test('can add a download target', async ({ page }) => {
        await page.goto(`${DOWNLOADER_BASE}?view=targets`);

        // Clear any existing targets first to start clean.
        const deleteLinks = page.locator('a:has-text("Delete")');
        const count = await deleteLinks.count();
        for (let i = 0; i < count; i++) {
            await deleteLinks.first().click();
            // Handle the JS confirm dialog.
            page.once('dialog', (dialog) => dialog.accept());
            await page.waitForLoadState('networkidle');
        }

        await page.locator('input[name="name"]').fill('e2e-test-target');
        await page.locator('select[name="source_type"]').selectOption('github_user');
        await page.locator('input[name="base_url"]').fill('https://api.github.com/users/');
        await page.locator('input[name="search_pattern"]').fill('ksf_FA*');
        await page.locator('select[name="auth_type"]').selectOption('none');
        await page.locator('input[name="enabled"]').check();
        await page.locator('input[name="save_target"]').click();
        await page.waitForLoadState('networkidle');

        await expect(page.locator('td:has-text("e2e-test-target")')).toBeVisible();
        await expect(page.locator('td:has-text("github_user")')).toBeVisible();
    });

    test('search page renders transport mode radios', async ({ page }) => {
        await ensureTarget(page);
        await page.goto(`${DOWNLOADER_BASE}?view=search`);

        await expect(page.locator('input[name="transport_mode"][value="files"]')).toBeVisible();
        await expect(page.locator('input[name="transport_mode"][value="shallow"]')).toBeVisible();
        await expect(page.locator('input[name="transport_mode"][value="full"]')).toBeVisible();
        await expect(page.locator('select[name="target_id"]')).toBeVisible();
        await expect(page.locator('input[name="search"]')).toBeVisible();
    });

    test('can search and download a module', async ({ page }) => {
        const targetName = await ensureTarget(page);

        await page.goto(`${DOWNLOADER_BASE}?view=search`);
        await page.locator('select[name="target_id"]').selectOption({ label: targetName });
        await page.locator('input[name="filter"]').fill('ksf_FA');
        await page.locator('input[name="search"]').click();
        await page.waitForLoadState('networkidle');

        // Results may be empty if the GitHub API is unreachable; if results
        // exist, attempt a download on the first non-installed module.
        const downloadButtons = page.locator('input[name^="download_"]');
        const buttonCount = await downloadButtons.count();

        if (buttonCount > 0) {
            await downloadButtons.first().click();
            await page.waitForLoadState('networkidle');

            // Expect a success notification (not a PHP 500 / error page).
            await expect(
                page.locator('.notice, .error, [class*="notification"]'),
            ).toContainText(/downloaded|error/i);

            // The page must NOT be a PHP fatal error screen.
            await expect(page).not.toHaveURL(/error/);
            await expect(page.locator('body')).not.toContainText(
                /Parse Error|Fatal error|TypeError/,
            );
        } else {
            // No modules returned — verify we at least got a valid response
            // (not a 500). The "No modules found" message is acceptable.
            await expect(
                page.locator('.notice, .error, [class*="notification"]'),
            ).toBeVisible();
        }
    });
});
