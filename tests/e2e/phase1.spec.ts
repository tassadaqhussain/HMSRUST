import { expect, test, type Page } from '@playwright/test';

const HOSPITAL_URL = 'http://127.0.0.1:15173';
const SUPER_ADMIN_URL = 'http://127.0.0.1:15174';

function trackErrors(page: Page) {
  const consoleErrors: string[] = [];
  const pageErrors: string[] = [];
  page.on('console', (msg) => {
    if (msg.type() === 'error') consoleErrors.push(msg.text());
  });
  page.on('pageerror', (err) => {
    pageErrors.push(err.message);
  });
  return { consoleErrors, pageErrors };
}

async function assertNoHorizontalOverflow(page: Page) {
  const overflow = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    innerWidth: window.innerWidth,
  }));
  expect(overflow.scrollWidth).toBeLessThanOrEqual(overflow.innerWidth);
}

test.describe('Phase 1 Enterprise HMS End-to-End & Responsive Audit', () => {
  test('Super Admin onboarding, approval, provider masking, audit verification & responsive audit', async ({ page }) => {
    const { consoleErrors, pageErrors } = trackErrors(page);

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(SUPER_ADMIN_URL);

    await page.getByLabel(/platform admin email/i).fill('platform.admin@hms-platform.test');
    await page.getByLabel(/password/i).fill('PlatformAdmin#2026!');
    await page.getByRole('button', { name: /sign in to control plane/i }).click();

    await expect(page.getByRole('heading', { name: /platform operations overview/i })).toBeVisible();
    await expect(page.getByText('PostgreSQL 18:')).toBeVisible();
    await page.screenshot({ path: 'tests/e2e/screenshots/super-admin-dashboard-1440.png', fullPage: true });

    // Onboard a new hospital
    await page.getByRole('button', { name: /hospitals \(tenants\)/i }).click();
    await expect(page.getByRole('heading', { name: /hospital organizations/i })).toBeVisible();

    const uniqueCode = `E2E${Date.now().toString().slice(-4)}`;
    await page.getByRole('button', { name: /onboard hospital/i }).click();
    await page.getByLabel(/hospital code/i).fill(uniqueCode);
    await page.getByLabel(/hospital name/i).fill(`E2E Medical Center ${uniqueCode}`);
    await page.getByLabel(/operations email/i).fill(`ops@${uniqueCode.toLowerCase()}.test`);
    await page.getByLabel(/admin full name/i).fill('Dr. E2E Admin');
    await page.getByLabel(/admin email/i).fill(`admin@${uniqueCode.toLowerCase()}.test`);
    await page.getByLabel(/initial password/i).fill('StrongPass#2026!');
    await page.getByRole('button', { name: /create tenant/i }).click();

    await expect(page.getByText(`E2E Medical Center ${uniqueCode}`)).toBeVisible();

    // Approve newly onboarded hospital
    const row = page.locator('tr', { hasText: uniqueCode });
    await row.getByRole('button', { name: /approve/i }).click();
    await expect(row.getByText('active')).toBeVisible();

    // Add integration provider & verify secret masking
    const providerName = `E2E SMS Gateway ${uniqueCode}`;
    await page.getByRole('button', { name: /integration providers/i }).click();
    await page.getByRole('button', { name: /add provider/i }).click();
    await page.getByLabel(/adapter driver/i).fill('twilio');
    await page.getByLabel(/provider name/i).fill(providerName);
    await page.getByLabel(/api key \/ secret/i).fill('super-secret-token-9876');
    await page.getByRole('button', { name: /encrypt & save/i }).click();

    const provRow = page.locator('tr', { hasText: providerName });
    await expect(provRow).toBeVisible();
    await expect(provRow.getByText('••••9876')).toBeVisible();
    await expect(page.locator('body')).not.toContainText('super-secret-token-9876');

    // Verify audit chain
    await page.getByRole('button', { name: /health & audit trail/i }).click();
    await page.getByRole('button', { name: /verify platform audit chain/i }).click();
    await expect(page.getByText(/platform audit chain verified intact/i)).toBeVisible();
    await assertNoHorizontalOverflow(page);

    // Tablet & Mobile responsive checks (open drawer on tablet <1024px)
    await page.setViewportSize({ width: 768, height: 1024 });
    await page.getByRole('button', { name: /open navigation menu/i }).click();
    await page.getByRole('button', { name: /platform overview/i }).click();
    await assertNoHorizontalOverflow(page);
    await page.screenshot({ path: 'tests/e2e/screenshots/super-admin-dashboard-768.png', fullPage: true });

    await page.setViewportSize({ width: 390, height: 844 });
    await assertNoHorizontalOverflow(page);
    await page.screenshot({ path: 'tests/e2e/screenshots/super-admin-dashboard-390.png', fullPage: true });

    expect(consoleErrors).toEqual([]);
    expect(pageErrors).toEqual([]);
  });

  test('Hospital Admin full workflow, branding contrast, branches, catalog, audit & responsive audit', async ({ page }) => {
    const { consoleErrors, pageErrors } = trackErrors(page);

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(HOSPITAL_URL);

    await page.screenshot({ path: 'tests/e2e/screenshots/hospital-login-1440.png', fullPage: true });

    await page.getByLabel(/hospital code/i).fill('MGH');
    await page.getByLabel(/work email/i).fill('admin@meridian.test');
    await page.getByLabel(/password/i).fill('HospitalAdmin#2026!');
    await page.getByRole('button', { name: /sign in to hospital workspace/i }).click();

    await expect(page.getByRole('heading', { name: /hospital operations overview/i })).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Meridian Main Medical Center' })).toBeVisible();
    await page.screenshot({ path: 'tests/e2e/screenshots/hospital-dashboard-1440.png', fullPage: true });

    // Profile & Branding contrast indicator
    await page.getByRole('button', { name: 'Profile & Branding', exact: true }).click();
    await expect(page.getByText(/white-on-primary contrast:/i)).toBeVisible();
    await assertNoHorizontalOverflow(page);

    // Create Branch
    await page.getByRole('button', { name: 'Branches', exact: true }).first().click();
    const branchCode = `BR${Date.now().toString().slice(-4)}`;
    await page.getByRole('button', { name: /new branch/i }).click();
    await page.getByLabel(/branch code/i).fill(branchCode);
    await page.getByLabel(/branch name/i).fill(`Westside Annex ${branchCode}`);
    await page.getByRole('button', { name: /save branch/i }).click();
    await expect(page.getByRole('cell', { name: `Westside Annex ${branchCode}` })).toBeVisible();
    await page.screenshot({ path: 'tests/e2e/screenshots/hospital-branches-1440.png', fullPage: true });

    // Service Catalog exact decimals
    await page.getByRole('button', { name: 'Service Catalog', exact: true }).click();
    await expect(page.getByText('USD 120.00')).toBeVisible();

    // Users & Roles
    await page.getByRole('button', { name: 'Users & RBAC Roles', exact: true }).click();
    await expect(page.getByText('Dr. Sarah Jenkins')).toBeVisible();

    // Audit Trail verification
    await page.getByRole('button', { name: 'Audit Trail', exact: true }).click();
    await page.getByRole('button', { name: /verify hash chain/i }).click();
    await expect(page.getByText(/hash chain verified intact/i)).toBeVisible();
    await assertNoHorizontalOverflow(page);

    // Tablet & Mobile responsive checks
    await page.setViewportSize({ width: 768, height: 1024 });
    await assertNoHorizontalOverflow(page);
    await page.screenshot({ path: 'tests/e2e/screenshots/hospital-audit-768.png', fullPage: true });

    await page.setViewportSize({ width: 390, height: 844 });
    await assertNoHorizontalOverflow(page);
    await page.screenshot({ path: 'tests/e2e/screenshots/hospital-audit-390.png', fullPage: true });

    expect(consoleErrors).toEqual([]);
    expect(pageErrors).toEqual([]);
  });
});
