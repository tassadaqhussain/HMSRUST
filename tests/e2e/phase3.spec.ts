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

async function selectOptionByText(selectLocator: ReturnType<Page['locator']>, text: string | RegExp) {
  const option = selectLocator.locator('option', { hasText: text }).first();
  await expect(option).toBeAttached();
  const value = await option.getAttribute('value');
  expect(value).toBeTruthy();
  await selectLocator.selectOption(value!);
}

async function loginHospital(page: Page, email: string, password: string) {
  await page.goto(HOSPITAL_URL);
  await page.getByLabel(/hospital code/i).fill('MGH');
  await page.getByLabel(/work email/i).fill(email);
  await page.getByLabel(/password/i).fill(password);
  await page.getByRole('button', { name: /sign in to hospital workspace/i }).click();
  await expect(
    page.getByRole('heading', {
      name: /hospital operations overview|clinical operations dashboard|reception operations dashboard/i,
    })
  ).toBeVisible();
}

test.describe('Phase 3 Enterprise HMS Inpatient & Acute Care E2E', () => {
  test('Nurse Triage, Bed Turnover, MAR & Handover -> Doctor ED-to-IPD, Signed IPD Amendment, OT Checklist, ICU Ack & Newborn MPI', async ({
    browser,
  }) => {
    test.setTimeout(90_000);

    // 1. Nurse Session (Triage, Ward Turnover, MAR, Handover)
    const nurseContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const nPage = await nurseContext.newPage();
    const nurseErrors = trackErrors(nPage);

    await loginHospital(nPage, 'nurse@meridian.test', 'Nursing#2026!');

    // Emergency Triage Arrival
    await nPage.getByRole('button', { name: 'Emergency Dept', exact: true }).first().click();
    await expect(nPage.getByRole('heading', { name: /emergency department & triage board/i })).toBeVisible();
    await nPage.getByRole('button', { name: /triage arrival/i }).click();
    await selectOptionByText(nPage.locator('#ed-br'), 'Meridian Main Medical Center');
    await selectOptionByText(nPage.locator('#ed-pt'), 'Nadia Al-Mansoor');
    await nPage.locator('#ed-acq').selectOption('2');
    await nPage.getByLabel(/chief complaint/i).fill('Acute asthma exacerbation with wheezing');
    await nPage.getByRole('button', { name: /complete triage/i }).click();

    await expect(nPage.getByText('Acute asthma exacerbation with wheezing')).toBeVisible();
    await assertNoHorizontalOverflow(nPage);
    await nPage.screenshot({ path: 'tests/e2e/screenshots/emergency-ed-1440.png', fullPage: true });

    // Ward & Bed Board: Responsive 390px + Cleaning-to-Available Turnover
    await nPage.getByRole('button', { name: 'Ward & Bed Board', exact: true }).first().click();
    await expect(nPage.getByRole('heading', { name: /ward & bed occupancy board/i })).toBeVisible();
    await expect(nPage.getByText('USD 320.00/day')).toBeVisible();

    await nPage.setViewportSize({ width: 390, height: 844 });
    await assertNoHorizontalOverflow(nPage);
    await nPage.screenshot({ path: 'tests/e2e/screenshots/ward-bed-board-390.png', fullPage: true });
    await nPage.setViewportSize({ width: 1440, height: 900 });

    await nPage.getByRole('button', { name: /mark available/i }).first().click();
    await expect(nPage.getByText('Bed turnover status updated')).toBeVisible();
    await nPage.screenshot({ path: 'tests/e2e/screenshots/ward-bed-board-1440.png', fullPage: true });

    // IPD MAR Administration & Nursing Shift Handover Acknowledgment
    await nPage.getByRole('button', { name: 'Inpatient & ADT', exact: true }).first().click();
    await expect(nPage.getByRole('heading', { name: /inpatient department/i })).toBeVisible();
    await nPage.getByRole('button', { name: /MGH-ADM-000501/ }).first().click();

    await nPage.getByRole('tab', { name: /medication administration/i }).click();
    await nPage.getByRole('button', { name: /^administer$/i }).first().click();
    await expect(nPage.getByText('MAR dose recorded')).toBeVisible();

    await nPage.getByRole('tab', { name: /nursing care/i }).click();
    await nPage.getByRole('button', { name: /acknowledge handover/i }).first().click();
    await expect(nPage.getByText(/Ack by Nurse Hannah Lin/i)).toBeVisible();

    expect(nurseErrors.consoleErrors).toEqual([]);
    expect(nurseErrors.pageErrors).toEqual([]);
    await nurseContext.close();

    // 2. Doctor Session (ED->IPD Conversion, Signed IPD Note & Amendment, OT WHO Checklist, ICU Alert Ack, Maternity Delivery)
    const docContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const dPage = await docContext.newPage();
    const docErrors = trackErrors(dPage);

    await loginHospital(dPage, 'doctor@meridian.test', 'Clinician#2026!');

    // Convert Acute Asthma ED visit to Inpatient Admission + Bed Allocation
    await dPage.getByRole('button', { name: 'Emergency Dept', exact: true }).first().click();
    const asthmaRow = dPage.locator('tr', { hasText: 'Acute asthma exacerbation with wheezing' }).first();
    await expect(asthmaRow).toBeVisible();
    await asthmaRow.getByRole('button', { name: /admit to ipd/i }).click();

    await selectOptionByText(dPage.locator('#ed-ipd-dr'), 'Dr. Amir Patel');
    await selectOptionByText(dPage.locator('#ed-ipd-bed'), 'WARD-3A · Room 301-A · Bed 301-2');
    await dPage.getByLabel(/provisional diagnosis/i).fill('Status asthmaticus requiring nebulized bronchodilators');
    await dPage.getByRole('button', { name: /create inpatient admission/i }).click();

    // IPD Workbench opens for new admission: draft, sign, and versioned amend (v2)
    await expect(dPage.getByRole('heading', { name: /inpatient department/i })).toBeVisible();
    await expect(dPage.getByText('Nadia Al-Mansoor').first()).toBeVisible();
    await dPage.getByLabel(/clinical findings/i).fill('Diffuse expiratory wheezes, SpO2 94% on 2L NC.');
    await dPage.getByLabel(/inpatient care plan/i).fill('Continuous albuterol nebulizer and IV methylprednisolone.');
    await dPage.getByRole('button', { name: /save ward round draft/i }).click();
    await dPage.getByRole('button', { name: /sign ipd note/i }).click();
    await dPage.getByRole('button', { name: /^amend$/i }).first().click();
    await dPage.getByLabel(/amendment reason/i).fill('Added peak flow monitoring q6h');
    await dPage.getByLabel(/updated care plan/i).fill('Continue bronchodilators and check peak expiratory flow q6h.');
    await dPage.getByRole('button', { name: /sign ipd amendment/i }).click();
    await expect(dPage.getByText(/Amendment Reason: Added peak flow monitoring q6h/i)).toBeVisible();
    await assertNoHorizontalOverflow(dPage);
    await dPage.screenshot({ path: 'tests/e2e/screenshots/inpatient-adt-1440.png', fullPage: true });

    // Operation Theatre: WHO Safety Checklist -> Start Surgery
    await dPage.getByRole('button', { name: 'Operation Theatre', exact: true }).first().click();
    await expect(dPage.getByRole('heading', { name: /operation theatre \(ot\)/i })).toBeVisible();
    const surgRow = dPage.locator('tr', { hasText: 'MGH-OT-000041' }).first();
    await expect(surgRow).toBeVisible();
    await surgRow.getByRole('button', { name: /who checklist/i }).click();

    await dPage.getByLabel(/sign-in completed/i).check();
    await expect(dPage.getByText('WHO Surgical Safety Checklist updated')).toBeVisible();
    await dPage.getByLabel(/time-out completed/i).check();
    await dPage.getByRole('button', { name: /start surgery/i }).click();
    await expect(dPage.getByText(/Surgery moved to in_progress/i)).toBeVisible();
    await dPage.keyboard.press('Escape');
    await assertNoHorizontalOverflow(dPage);
    await dPage.screenshot({ path: 'tests/e2e/screenshots/ot-schedule-1440.png', fullPage: true });

    // ICU Monitoring & Critical Alert Acknowledgment
    await dPage.getByRole('button', { name: 'ICU & Telemetry', exact: true }).first().click();
    await expect(dPage.getByRole('heading', { name: /intensive care unit/i })).toBeVisible();
    await expect(dPage.getByText('PHILIPS-MX800-01').first()).toBeVisible();
    await dPage.getByRole('button', { name: /acknowledge alert/i }).first().click();
    await dPage.getByRole('button', { name: /confirm acknowledgment/i }).click();
    await expect(dPage.getByText(/Ack: Dr. Amir Patel/i)).toBeVisible();
    await assertNoHorizontalOverflow(dPage);
    await dPage.screenshot({ path: 'tests/e2e/screenshots/icu-telemetry-1440.png', fullPage: true });

    // Maternity & Newborn Delivery with automatic Baby MPI creation
    await dPage.getByRole('button', { name: 'Maternity & Newborn', exact: true }).first().click();
    await expect(dPage.getByRole('heading', { name: /maternity, labor & newborn registry/i })).toBeVisible();
    await dPage.locator('tr', { hasText: 'MGH-MAT-000015' }).getByRole('button', { name: /record delivery/i }).click();
    await dPage.getByLabel(/newborn first name/i).fill('Aria');
    await dPage.getByRole('button', { name: /save delivery & newborn/i }).click();
    await expect(dPage.locator('tr', { hasText: 'MGH-MAT-000015' }).getByText(/MGH-PT-/)).toBeVisible();
    await assertNoHorizontalOverflow(dPage);
    await dPage.screenshot({ path: 'tests/e2e/screenshots/maternity-newborn-1440.png', fullPage: true });

    expect(docErrors.consoleErrors).toEqual([]);
    expect(docErrors.pageErrors).toEqual([]);
    await docContext.close();
  });
});
