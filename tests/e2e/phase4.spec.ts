import { expect, test, type Page } from '@playwright/test';

const HOSPITAL_URL = 'http://127.0.0.1:15173';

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
  expect(overflow.scrollWidth).toBeLessThanOrEqual(overflow.innerWidth + 1);
}

async function loginHospital(page: Page, email: string, password: string) {
  await page.goto(HOSPITAL_URL);
  await page.getByLabel(/hospital code/i).fill('MGH');
  await page.getByLabel(/work email/i).fill(email);
  await page.getByLabel(/password/i).fill(password);
  await page.getByRole('button', { name: /sign in to hospital workspace/i }).click();
  await expect(
    page.getByRole('heading', {
      name: /hospital operations overview|clinical operations dashboard|reception operations dashboard|hospital staff workspace/i,
    })
  ).toBeVisible();
}

test.describe('Phase 4 Enterprise HMS Diagnostics, Pharmacy, Blood Bank & Devices E2E', () => {
  test('Pharmacist FEFO Dispense -> Lab Tech Critical Result -> Radiologist Report -> Doctor Verify & Blood Bank -> Admin Device Heartbeat', async ({
    browser,
  }) => {
    test.setTimeout(120_000);

    // 1. Pharmacist Session: FEFO Dispense seeded signed Rx MGH-RX-000120 + Mobile 390px Check
    const pharmContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const pPage = await pharmContext.newPage();
    const pharmErrors = trackErrors(pPage);

    await loginHospital(pPage, 'pharmacist@meridian.test', 'Pharma#2026!');
    await pPage.getByRole('button', { name: 'Pharmacy & Rx', exact: true }).first().click();
    await expect(pPage.getByRole('heading', { name: /prescriptions & fefo pharmacy dispensing/i })).toBeVisible();

    const rxRow = pPage.locator('tr', { hasText: 'MGH-RX-000120' }).first();
    await expect(rxRow).toBeVisible();
    await rxRow.getByRole('button', { name: /dispense fefo/i }).click();
    await expect(pPage.getByText('MET-2027-01')).toBeVisible();
    await pPage.getByRole('button', { name: /confirm fefo dispense/i }).click();
    await expect(pPage.getByText(/Dispensed via FEFO/i)).toBeVisible();
    await expect(rxRow.getByText('dispensed', { exact: true })).toBeVisible();
    await assertNoHorizontalOverflow(pPage);
    await pPage.screenshot({ path: 'tests/e2e/screenshots/pharmacy-fefo-1440.png', fullPage: true });

    await pPage.setViewportSize({ width: 390, height: 844 });
    await assertNoHorizontalOverflow(pPage);
    await pPage.screenshot({ path: 'tests/e2e/screenshots/pharmacy-fefo-390.png', fullPage: true });

    expect(pharmErrors.consoleErrors).toEqual([]);
    expect(pharmErrors.pageErrors).toEqual([]);
    await pharmContext.close();

    // 2. Lab Technician Session: Enter Critical Potassium Result on MGH-LAB-000890
    const labContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const lPage = await labContext.newPage();
    const labErrors = trackErrors(lPage);

    await loginHospital(lPage, 'lab@meridian.test', 'LabTech#2026!');
    await lPage.getByRole('button', { name: 'Laboratory (LIS)', exact: true }).first().click();
    await expect(lPage.getByRole('heading', { name: /laboratory information system/i })).toBeVisible();

    const labRow = lPage.locator('tr', { hasText: 'MGH-LAB-000890' }).first();
    await expect(labRow).toBeVisible();
    await labRow.getByRole('button', { name: /enter result/i }).click();
    await lPage.getByPlaceholder('e.g. 6.4').fill('22.4');
    await lPage.locator('select').last().selectOption('critical');
    await lPage.getByRole('button', { name: /save result/i }).click();
    await expect(lPage.getByText(/Result recorded; awaiting clinician verification/i)).toBeVisible();
    await expect(labRow.getByText('22.4 10^9/L')).toBeVisible();

    expect(labErrors.consoleErrors).toEqual([]);
    expect(labErrors.pageErrors).toEqual([]);
    await labContext.close();

    // 3. Radiologist Session: Report & Verify seeded imaging study MGH-RAD-000310
    const radContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const rPage = await radContext.newPage();
    const radErrors = trackErrors(rPage);

    await loginHospital(rPage, 'radiology@meridian.test', 'Imaging#2026!');
    await rPage.getByRole('button', { name: 'Radiology (RIS)', exact: true }).first().click();
    await expect(rPage.getByRole('heading', { name: /radiology information system/i })).toBeVisible();

    const radRow = rPage.locator('tr', { hasText: 'MGH-RAD-000310' }).first();
    await expect(radRow).toBeVisible();
    await radRow.getByRole('button', { name: /report & verify/i }).click();
    const textareas = rPage.locator('textarea');
    await textareas.nth(0).fill('Lungs are clear bilaterally without focal consolidation or pleural effusion.');
    await textareas.nth(1).fill('No acute cardiopulmonary process.');
    await rPage.getByRole('button', { name: /submit report/i }).click();
    await expect(rPage.getByText(/Radiology report signed & verified/i)).toBeVisible();
    await expect(radRow.getByText('No acute cardiopulmonary process.')).toBeVisible();
    await assertNoHorizontalOverflow(rPage);
    await rPage.screenshot({ path: 'tests/e2e/screenshots/radiology-ris-1440.png', fullPage: true });

    expect(radErrors.consoleErrors).toEqual([]);
    expect(radErrors.pageErrors).toEqual([]);
    await radContext.close();

    // 4. Doctor Session: Verify & Acknowledge Critical Lab + Blood Bank Transfusion Cross-Match
    const docContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const dPage = await docContext.newPage();
    const docErrors = trackErrors(dPage);

    await loginHospital(dPage, 'doctor@meridian.test', 'Clinician#2026!');

    await dPage.getByRole('button', { name: 'Laboratory (LIS)', exact: true }).first().click();
    const dLabRow = dPage.locator('tr', { hasText: 'MGH-LAB-000890' }).first();
    await expect(dLabRow).toBeVisible();
    await dLabRow.getByRole('button', { name: /verify result/i }).click();
    await expect(dPage.getByText(/Lab result verified and locked immutable/i)).toBeVisible();
    await dLabRow.getByRole('button', { name: /acknowledge critical/i }).click();
    await expect(dLabRow.getByText('Critical Ack')).toBeVisible();
    await assertNoHorizontalOverflow(dPage);
    await dPage.screenshot({ path: 'tests/e2e/screenshots/lab-lis-1440.png', fullPage: true });

    // Blood Bank: Request Transfusion -> Confirm Compatible XM -> Start -> Complete
    await dPage.getByRole('button', { name: 'Blood Bank', exact: true }).first().click();
    await expect(dPage.getByRole('heading', { name: /blood bank & transfusion safety/i })).toBeVisible();
    await expect(dPage.getByText('MGH-UNIT-O-POS-01')).toBeVisible();
    await dPage.getByRole('button', { name: /request transfusion/i }).click();
    const drawerSelects = dPage.locator('[role="dialog"] select');
    await drawerSelects.nth(1).selectOption({ index: 1 });
    await drawerSelects.nth(2).selectOption({ index: 1 });
    await dPage.getByRole('button', { name: /submit request/i }).click();
    await expect(dPage.getByText(/Transfusion requested/i)).toBeVisible();

    await dPage.getByRole('button', { name: /confirm compatible xm/i }).first().click();
    await expect(dPage.getByText(/XM: compatible/i).first()).toBeVisible();
    await dPage.getByRole('button', { name: /start transfusion/i }).first().click();
    await expect(dPage.getByRole('button', { name: /complete transfusion/i }).first()).toBeVisible();
    await assertNoHorizontalOverflow(dPage);
    await dPage.screenshot({ path: 'tests/e2e/screenshots/blood-bank-1440.png', fullPage: true });

    expect(docErrors.consoleErrors).toEqual([]);
    expect(docErrors.pageErrors).toEqual([]);
    await docContext.close();

    // 5. Hospital Admin Session: Medical Device Gateway Heartbeat Ingestion
    const adminContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const aPage = await adminContext.newPage();
    const adminErrors = trackErrors(aPage);

    await loginHospital(aPage, 'admin@meridian.test', 'HospitalAdmin#2026!');
    await aPage.getByRole('button', { name: 'Device Gateway', exact: true }).first().click();
    await expect(aPage.getByRole('heading', { name: /medical device integration gateway/i })).toBeVisible();
    await expect(aPage.getByText('ROCHE-COBAS-6000').first()).toBeVisible();
    await aPage.getByRole('button', { name: /send test heartbeat/i }).first().click();
    await expect(aPage.getByText(/Gateway heartbeat ingestion accepted/i)).toBeVisible();
    await assertNoHorizontalOverflow(aPage);
    await aPage.screenshot({ path: 'tests/e2e/screenshots/devices-gateway-1440.png', fullPage: true });

    expect(adminErrors.consoleErrors).toEqual([]);
    expect(adminErrors.pageErrors).toEqual([]);
    await adminContext.close();
  });
});
