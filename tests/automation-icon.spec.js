import { test, expect } from '@playwright/test';

test('Verify automation icon in sidebar', async ({ page }) => {
    // Login
    await page.goto('http://127.0.0.1:8000/login');
    await page.fill('input[name="email"]', 'superadmin@gmail.com');
    await page.fill('input[name="password"]', 'password');
    await page.click('button[type="submit"]');

    // Wait for dashboard to load
    await expect(page).toHaveURL(/.*dashboard/);

    // Check for automation icon
    const automationIcon = page.locator('li.nav-item[data-bs-title="Automation"]');
    await expect(automationIcon).toBeVisible();

    // Hover to see tooltip (optional but good)
    await automationIcon.hover();
    const tooltip = page.locator('.tooltip');
    await expect(tooltip).toBeVisible();
    await expect(tooltip).toHaveText('Automation');

    // Click to open automation tab
    await automationIcon.click();
    const automationTab = page.locator('#automationTab');
    await expect(automationTab).toHaveClass(/show/);
    await expect(automationTab).toHaveClass(/active/);

    // Verify content of automation tab
    await expect(page.locator('#automationTab .menu-label').first()).toHaveText('Automation');
});
