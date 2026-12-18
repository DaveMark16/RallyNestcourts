import { test as setup, expect } from 'playwright/test';

// Log the owner in once and reuse the session in every staff step.
setup('owner signs in', async ({ page }) => {
  await page.goto('/login');
  await page.fill('#email', 'test@example.com');
  await page.fill('#password', 'password');
  await page.getByRole('button', { name: /Sign in|Log in/ }).click(); // old and redesigned login pages
  await expect(page).toHaveURL(/dashboard/);
  await page.context().storageState({ path: 'e2e/.auth/owner.json' });
});
