import { test, expect } from 'playwright/test';

const ownerState = 'e2e/.auth/owner.json';

test('@smoke owner adds an onsite manager, who is kept out of owner pages and signed out by a password reset', async ({ browser }) => {
  const email = `onsite${Date.now()}@example.com`;
  const owner = await browser.newContext({ storageState: ownerState });
  const o = await owner.newPage();

  // A duplicate address in another case is refused and the message shows.
  await o.goto('/staff');
  await o.fill('input[name="name"]', 'Dup Owner');
  await o.fill('input[name="email"]', 'TEST@example.com');
  await o.fill('aside input[name="password"] >> nth=0', 'password123');
  await o.getByRole('button', { name: 'Add staff' }).click();
  await expect(o.getByRole('alert')).toContainText('email has already been taken');

  await o.fill('input[name="name"]', 'Onsite E2E');
  await o.fill('input[name="email"]', email);
  await o.fill('aside input[name="password"] >> nth=0', 'password123');
  await o.getByRole('button', { name: 'Add staff' }).click();
  await expect(o.locator('.rn-flash')).toContainText('Onsite E2E');

  const staff = await browser.newContext();
  const s = await staff.newPage();
  await s.goto('/login');
  await s.fill('#email', email);
  await s.fill('#password', 'password123');
  await s.getByRole('button', { name: /Sign in|Log in/ }).click();
  await expect(s).not.toHaveURL(/login/);

  for (const path of ['/staff', '/settings', '/reports', '/bookings', '/courts-manage', '/dashboard']) {
    const res = await s.goto(path);
    expect(res.status(), path).toBe(403);
  }
  expect((await s.goto('/courts')).status()).toBe(200);

  // The owner resets the password: the onsite manager's open browser is signed out.
  await o.goto('/staff');
  await o.selectOption('select[name="user_id"]', { label: `Onsite E2E · ${email}` });
  await o.fill('aside input[name="password"] >> nth=1', 'another-pass-456');
  await o.getByRole('button', { name: 'Set password' }).click();
  await expect(o.locator('.rn-flash')).toContainText('New password set');

  await s.goto('/courts');
  await expect(s).toHaveURL(/login/);

  await staff.close();
  await owner.close();
});
