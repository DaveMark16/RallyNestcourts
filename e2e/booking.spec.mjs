import { test, expect } from 'playwright/test';

const day = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); };
const ownerState = 'e2e/.auth/owner.json';

// Each browser is a different customer. Booking is limited to 5 a minute per
// IP, so each context (and each retry) gets its own client IP via the proxy header.
const ip = () => ({ 'X-Forwarded-For': `10.${rnd()}.${rnd()}.${rnd()}` });
const rnd = () => 1 + Math.floor(Math.random() * 250);
test.beforeEach(async ({ context }) => { await context.setExtraHTTPHeaders(ip()); });

// Click the grid link whose picks would become exactly `picks` (adds or removes one hour).
const tap = (page, picks) => page.locator(`a.rn-slot[href*="slots=${encodeURIComponent(picks.join(','))}#"]`).click();

// Guest: pick the first free hour on a day, fill details, land on the pay page.
async function bookSlot(page, { date, name, mobile, hours = 1 }) {
  await page.goto(`/book?date=${date}`);
  await page.locator('a.rn-slot.free').first().click();
  // Tap the hour right below on the same court to add it to the pick.
  for (let h = 2; h <= hours; h++) {
    const picks = new URL(page.url()).searchParams.get('slots').split(',');
    const [court, hour] = picks.at(-1).split('-').map(Number);
    await tap(page, [...picks, `${court}-${hour + 1}`]);
  }
  await page.getByRole('link', { name: 'Continue' }).click();
  await expect(page).toHaveURL(/\/book\/details/);
  await page.fill('input[name=name]', name);
  await page.fill('input[name=mobile]', mobile);
  await page.fill('input[name=email]', 'qa@example.com');
  await page.getByRole('button', { name: /down payment/ }).click();
  await page.check('#rn-agree');
  await page.getByRole('button', { name: 'Agree and pay' }).click();
  await expect(page).toHaveURL(/\/book\/pay\/RN-/);
  return page.url().split('/').pop();
}

test('@smoke guest books, pays with GCash, finds the booking, and the slot is taken', async ({ page, browser }) => {
  const date = day(1);
  const mobile = '09170000001';
  const ref = await bookSlot(page, { date, name: 'QA Gcash', mobile, hours: 2 });
  await expect(page.getByText('₱600.00').first()).toBeVisible(); // 2 hrs x ₱300

  await page.click('#tab-gcash');
  await page.fill('input[name=gcash_number]', mobile);
  await page.getByRole('button', { name: /with GCash/ }).click();
  await expect(page).toHaveURL(new RegExp(`/book/confirmed/${ref}$`));
  await expect(page.locator('.rn-ref')).toHaveText(ref);
  await expect(page.locator('.rn-badge')).toHaveText('Down payment paid');
  await expect(page.getByText('via GCash')).toBeVisible();

  // Find my booking is prefilled from this phone's session.
  await page.getByRole('link', { name: 'Find my booking' }).click();
  await expect(page.locator('input[name=reference]')).toHaveValue(ref);
  await page.getByRole('button', { name: 'Find booking' }).click();
  await expect(page.locator('.rn-ref')).toHaveText(ref);
  await expect(page.getByText('QA Gcash')).toBeVisible();

  // Another visitor: the hours are booked, the confirmation page is not theirs, a wrong mobile finds nothing.
  const other = await browser.newContext({ extraHTTPHeaders: ip() });
  const p2 = await other.newPage();
  await p2.goto(`/book?date=${date}`);
  await expect(p2.locator('span.rn-slot.booked')).toHaveCount(2);
  expect((await p2.goto(`/book/confirmed/${ref}`)).status()).toBe(404);
  expect((await p2.goto(`/book/pay/${ref}`)).status()).toBe(404);
  await p2.goto('/find');
  await p2.fill('input[name=reference]', ref);
  await p2.fill('input[name=mobile]', '09999999999');
  await p2.getByRole('button', { name: 'Find booking' }).click();
  await expect(p2.locator('.rn-ref')).toHaveCount(0);
  await other.close();
});

test('@smoke bank transfer, reschedule request, owner approves and the booking moves', async ({ page, browser }, info) => {
  const toHour = 20 - info.retry; // a retry must not ask for the hour an earlier attempt already took
  const date = day(2);
  const newDate = day(3);
  const mobile = '09170000002';
  const ref = await bookSlot(page, { date, name: 'QA Bank', mobile });

  await page.click('#tab-bank');
  await page.fill('input[name=bank_name]', 'BPI');
  await page.fill('input[name=account_name]', 'QA Bank');
  await page.fill('input[name=account_number]', '1234567890');
  await page.fill('input[name=reference_number]', 'TRX-QA-1');
  await page.getByRole('button', { name: /by bank transfer/ }).click();
  await expect(page.locator('.rn-badge')).toHaveText('Down payment paid');
  await expect(page.getByText('via Bank transfer')).toBeVisible();

  // Ask to move it to 8 PM two days later.
  await page.goto('/find');
  await page.getByRole('button', { name: 'Find booking' }).click();
  await page.selectOption('select[name=reason]', 'rain');
  await page.fill('input[name=date]', newDate);
  await page.selectOption('select[name=start_hour]', String(toHour));
  await page.fill('input[name=note]', 'QA rain test');
  await page.getByRole('button', { name: 'Send request' }).click();
  await expect(page).toHaveURL(new RegExp(`/book/reschedule/sent/${ref}$`));

  // A second request for the same booking is refused while one waits.
  await page.goto('/find');
  await page.getByRole('button', { name: 'Find booking' }).click();
  await page.selectOption('select[name=start_hour]', String(toHour - 3));
  await page.getByRole('button', { name: 'Send request' }).click();
  await expect(page.getByText('You already asked to move this booking')).toBeVisible();

  const staff = await browser.newContext({ storageState: ownerState });
  const s = await staff.newPage();
  await s.goto('/reschedules');
  await s.locator('tr', { hasText: ref }).getByRole('link', { name: 'Review' }).click();
  await s.getByRole('button', { name: 'Approve' }).click();
  await expect(s.getByText(`Approved. ${ref} is now on`).first()).toBeVisible();
  // The confirmation should show once; the layout and the page both print it.
  await expect.soft(s.locator('.rn-flash', { hasText: `Approved. ${ref}` })).toHaveCount(1);
  await staff.close();

  await page.goto('/find');
  await page.getByRole('button', { name: 'Find booking' }).click();
  const when = new Date(newDate + 'T00:00:00');
  const label = `${when.toLocaleDateString('en-US', { weekday: 'short' })}, ${when.getDate()} ${when.toLocaleDateString('en-US', { month: 'short' })} ${when.getFullYear()}`;
  await expect(page.getByText(label)).toBeVisible();
  await expect(page.getByText(`${toHour - 12}:00 PM to ${toHour - 11}:00 PM`)).toBeVisible();
});

test('@smoke owner cancels a booking and the hour opens again', async ({ page, browser }) => {
  const date = day(4);
  const ref = await bookSlot(page, { date, name: 'QA Cancel', mobile: '09170000003' });
  await page.click('#tab-gcash');
  await page.fill('input[name=gcash_number]', '09170000003');
  await page.getByRole('button', { name: /with GCash/ }).click();
  await expect(page.locator('.rn-badge')).toHaveText('Down payment paid');

  const staff = await browser.newContext({ storageState: ownerState });
  const s = await staff.newPage();
  await s.goto(`/bookings?q=${ref}`);
  s.once('dialog', (d) => d.accept());
  await s.locator('tr', { hasText: ref }).getByRole('button', { name: 'Cancel' }).click();
  await expect(s.locator('tr', { hasText: ref })).toContainText(/cancel/i);
  await staff.close();

  await page.goto(`/book?date=${date}`);
  await expect(page.locator('span.rn-slot.booked')).toHaveCount(0);
});

test('@smoke terms popup blocks payment until accepted, then staff collects the balance', async ({ page, browser }) => {
  const date = day(9);
  await page.goto(`/book?date=${date}`);
  await page.locator('a.rn-slot.free').first().click();
  await page.getByRole('link', { name: 'Continue' }).click();
  await page.fill('input[name=name]', 'QA Terms');
  await page.fill('input[name=mobile]', '09170000006');
  await page.getByRole('button', { name: 'Pay ₱150.00 down payment' }).click();

  const dialog = page.getByRole('dialog', { name: 'Booking terms' });
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText('non-refundable');
  await expect(dialog.getByRole('button', { name: 'Agree and pay' })).toBeDisabled();
  await dialog.getByRole('button', { name: 'Back' }).click();
  await expect(dialog).toBeHidden();
  await expect(page).toHaveURL(/\/book\/details/);

  await page.getByRole('button', { name: /down payment/ }).click();
  await page.check('#rn-agree');
  await page.getByRole('button', { name: 'Agree and pay' }).click();
  await expect(page).toHaveURL(/\/book\/pay\/RN-/);
  const ref = page.url().split('/').pop();
  await page.click('#tab-gcash');
  await page.fill('input[name=gcash_number]', '09170000006');
  await page.getByRole('button', { name: 'Pay ₱150.00 with GCash' }).click();
  await expect(page.getByText('Balance due at the counter')).toBeVisible();

  const staff = await browser.newContext({ storageState: ownerState });
  const s = await staff.newPage();
  await s.goto(`/bookings?q=${ref}`);
  await s.locator('tr', { hasText: ref }).getByRole('button', { name: 'Collect ₱150.00' }).click();
  await expect(s).toHaveURL(/\/pos/);
  await expect(s.getByText(`Balance ${ref}`)).toBeVisible();
  await s.getByRole('button', { name: 'Complete sale' }).click();
  await expect(s.getByRole('dialog', { name: /Invoice/ })).toBeVisible();
  await s.goto(`/bookings?q=${ref}`);
  await expect(s.locator('tr', { hasText: ref }).getByRole('button', { name: /Collect/ })).toHaveCount(0);
  await staff.close();
});

test('@smoke a slot cannot be booked twice', async ({ page, browser }) => {
  const date = day(5);
  // Visitor A gets to the details form, visitor B books the same hour first.
  const other = await browser.newContext({ extraHTTPHeaders: ip() });
  const b = await other.newPage();
  await b.goto(`/book?date=${date}`);
  await b.locator('a.rn-slot.free').first().click();
  await b.getByRole('link', { name: 'Continue' }).click();
  const detailsUrl = b.url();

  await bookSlot(page, { date, name: 'QA First', mobile: '09170000004' });

  await b.fill('input[name=name]', 'QA Second');
  await b.fill('input[name=mobile]', '09170000005');
  await b.getByRole('button', { name: /down payment/ }).click();
  await b.check('#rn-agree');
  await b.getByRole('button', { name: 'Agree and pay' }).click();
  await expect(b.getByText(/That slot was just booked|That slot is no longer free/)).toBeVisible();
  await expect(b).not.toHaveURL(/\/book\/pay\//);
  await b.goto(detailsUrl);
  await expect(b.getByText('That slot is no longer free')).toBeVisible();
  await other.close();
});

test('@smoke Xendit callback rejects a bad token and ignores unpaid statuses', async ({ request }) => {
  const bad = await request.post('/webhooks/xendit', { headers: { 'x-callback-token': 'wrong' }, data: { id: 'inv_x', status: 'PAID' } });
  expect(bad.status()).toBe(401);
  const none = await request.post('/webhooks/xendit', { data: { id: 'inv_x', status: 'PAID' } });
  expect(none.status()).toBe(401);
  const pending = await request.post('/webhooks/xendit', { headers: { 'x-callback-token': 'e2e-callback-token' }, data: { id: 'inv_x', status: 'PENDING' } });
  expect(await pending.text()).toBe('Ignored');
  const unknown = await request.post('/webhooks/xendit', { headers: { 'x-callback-token': 'e2e-callback-token' }, data: { id: 'inv_unknown', status: 'PAID', paid_amount: 300 } });
  expect(unknown.status()).toBe(200);
});

test('@smoke guest books separate hours on two courts and pays once', async ({ page, browser }) => {
  const date = day(6);
  const mobile = '09170000006';
  await page.goto(`/book?date=${date}`);
  const courts = await page.locator('thead th').evaluateAll((ths) => ths.length - 1);
  test.skip(courts < 2, 'needs two courts in the seed');

  // Court ids come from the grid links; pick 6 PM + 7 PM on the first court and 9 PM on the second.
  const ids = [...new Set((await page.locator('a.rn-slot.free').evaluateAll((as) => as.map((a) => new URL(a.href).searchParams.get('slots'))))
    .map((s) => s.split('-')[0]))];
  const [c1, c2] = ids;
  await tap(page, [`${c1}-18`]);
  await tap(page, [`${c1}-18`, `${c1}-19`]);
  await tap(page, [`${c1}-18`, `${c1}-19`, `${c2}-21`]);
  await tap(page, [`${c1}-18`, `${c1}-19`, `${c2}-21`, `${c2}-9`]);
  await expect(page.locator('.rn-slot.sel')).toHaveCount(4);
  // Tapping a selected hour removes it.
  await tap(page, [`${c1}-18`, `${c1}-19`, `${c2}-21`]);
  await expect(page.locator('.rn-slot.sel')).toHaveCount(3);
  await expect(page.locator('.rn-pick')).toContainText('6:00 PM to 8:00 PM');
  await expect(page.locator('.rn-pick')).toContainText('9:00 PM to 10:00 PM');
  await expect(page.locator('.rn-pick')).toContainText('₱900.00');

  await page.getByRole('link', { name: 'Continue' }).click();
  await page.fill('input[name=name]', 'QA Multi');
  await page.fill('input[name=mobile]', mobile);
  await page.getByRole('button', { name: /down payment/ }).click();
  await page.check('#rn-agree');
  await page.getByRole('button', { name: 'Agree and pay' }).click();
  await expect(page).toHaveURL(/\/book\/pay\/RN-/);
  const ref = page.url().split('/').pop();
  await expect(page.getByText('₱900.00')).toBeVisible();

  await page.click('#tab-gcash');
  await page.fill('input[name=gcash_number]', mobile);
  await page.getByRole('button', { name: /with GCash/ }).click();
  await expect(page).toHaveURL(new RegExp(`/book/confirmed/${ref}$`));
  await expect(page.getByText('₱450.00 via GCash')).toBeVisible();
  await expect(page.getByText('9:00 PM to 10:00 PM')).toBeVisible();

  // Find my booking lists the other court booked with it.
  await page.getByRole('link', { name: 'Find my booking' }).click();
  await page.getByRole('button', { name: 'Find booking' }).click();
  await expect(page.getByText('Booked and paid together')).toBeVisible();

  const other = await browser.newContext({ extraHTTPHeaders: ip() });
  const p2 = await other.newPage();
  await p2.goto(`/book?date=${date}`);
  await expect(p2.locator('span.rn-slot.booked')).toHaveCount(3);
  await other.close();
});

test('@smoke a customer cannot pick more than 6 hours at once', async ({ page }) => {
  const date = day(7);
  await page.goto(`/book?date=${date}`);
  const c = new URL(await page.locator('a.rn-slot.free').first().getAttribute('href'), 'http://x').searchParams.get('slots').split('-')[0];
  const picks = [];
  for (let h = 8; h < 14; h++) { picks.push(`${c}-${h}`); await tap(page, picks); }
  await expect(page.locator('.rn-slot.sel')).toHaveCount(6);
  // Free hours stop being links once the cap is reached.
  await expect(page.locator('a.rn-slot.free')).toHaveCount(0);
  await expect(page.locator('.rn-pick')).toContainText('₱1,800.00');
});

test('@smoke one visitor cannot hold more than 12 unpaid hours', async ({ page }) => {
  const date = day(8);
  await page.goto(`/book?date=${date}`);
  const ids = [...new Set((await page.locator('a.rn-slot.free').evaluateAll((as) => as.map((a) => new URL(a.href).searchParams.get('slots'))))
    .map((s) => s.split('-')[0]))];
  test.skip(ids.length < 2, 'needs two courts in the seed');

  const hold = async (slots) => {
    await page.goto(`/book/details?date=${date}&slots=${slots}`);
    await page.fill('input[name=name]', 'QA Hoarder');
    await page.fill('input[name=mobile]', '09170000008');
    await page.getByRole('button', { name: /down payment/ }).click();
    await page.check('#rn-agree');
    await page.getByRole('button', { name: 'Agree and pay' }).click();
  };
  const six = (c) => [8, 9, 10, 11, 12, 13].map((h) => `${c}-${h}`).join(',');

  await hold(six(ids[0]));
  await expect(page).toHaveURL(/\/book\/pay\/RN-/);
  await hold(six(ids[1]));
  await expect(page).toHaveURL(/\/book\/pay\/RN-/);
  await hold(`${ids[0]}-20`);
  await expect(page.getByText('many unpaid hours on hold')).toBeVisible();
});
