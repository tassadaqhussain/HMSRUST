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

test.describe('Phase 2 Enterprise HMS Patient Services & Clinical E2E', () => {
  test('Patient Registration -> Identity Card -> Appointment -> Queue -> Doctor Allergy & OPD SOAP Amendment', async ({
    browser,
  }) => {
    test.setTimeout(90_000);
    const suffix = Date.now().toString().slice(-5);
    const firstName = 'Amara';
    const lastName = `Okafor${suffix}`;
    const fullName = `${firstName} ${lastName}`;
    const phone = `+1-555-8${suffix}`;

    // Context 1: Hospital Admin / Front Desk flow
    const adminContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await adminContext.newPage();
    const adminErrors = trackErrors(page);

    await loginHospital(page, 'admin@meridian.test', 'HospitalAdmin#2026!');

    // 1. Patients Directory & Multi-step Registration Wizard
    await page.getByRole('button', { name: 'Patients & MPI', exact: true }).first().click();
    await expect(page.getByRole('heading', { name: /master patient index/i })).toBeVisible();
    await assertNoHorizontalOverflow(page);
    await page.screenshot({ path: 'tests/e2e/screenshots/patient-directory-1440.png', fullPage: true });

    await page.getByRole('button', { name: /register patient/i }).click();
    await page.getByLabel(/first name/i).fill(firstName);
    await page.getByLabel(/last name/i).fill(lastName);
    await page.getByLabel(/date of birth/i).fill('1990-05-14');
    await page.getByLabel(/blood group/i).selectOption('O+');
    await page.getByLabel(/primary phone/i).fill(phone);
    await page.getByRole('button', { name: /^continue$/i }).click();

    await page.getByLabel(/emergency contact name/i).fill('Chidi Okafor');
    await page.getByLabel(/relationship/i).fill('Spouse');
    await page.getByLabel(/emergency phone/i).fill('+1-555-9001');
    await page.getByRole('button', { name: /^continue$/i }).click();

    await page.getByRole('button', { name: /complete registration/i }).click();

    // 2. Patient Workspace opens automatically after registration: Identity Header, ID Card, Allergy Alert
    await expect(page.getByRole('heading', { name: fullName })).toBeVisible();
    await expect(page.getByText('Blood: O+')).toBeVisible();

    // Patient ID Card Barcode & QR
    await page.getByRole('button', { name: /patient id card/i }).click();
    await expect(page.getByRole('img', { name: /Barcode MGH-PT-/ })).toBeVisible();
    await expect(page.getByRole('img', { name: /QR code MGH-PT-/ })).toBeVisible();
    await page.keyboard.press('Escape');
    await assertNoHorizontalOverflow(page);

    // 3. Appointment Booking with live slots
    await page.getByRole('button', { name: 'Appointments', exact: true }).first().click();
    await expect(page.getByRole('heading', { name: /appointment scheduling/i })).toBeVisible();
    await page.getByRole('button', { name: /book appointment/i }).click();

    await selectOptionByText(page.locator('#bk-br'), 'Meridian Main Medical Center');
    await selectOptionByText(page.locator('#bk-pt'), fullName);
    await selectOptionByText(page.locator('#bk-dr'), 'Dr. Amir Patel');

    await expect(page.getByText(/loading doctor availability/i)).toBeHidden();
    const firstSlot = page.locator('button:not([disabled])').filter({ hasText: /^\d{2}:\d{2}$/ }).first();
    if ((await firstSlot.count()) > 0) {
      await firstSlot.click();
    } else {
      await page.getByLabel(/custom start time/i).fill('2026-12-10T10:30');
    }
    await page.getByLabel(/reason for visit/i).fill('Baseline cardiopulmonary evaluation');
    await page.getByRole('button', { name: /confirm booking/i }).click();

    await expect(page.locator('tr', { hasText: fullName }).first()).toBeVisible();
    await assertNoHorizontalOverflow(page);
    await page.screenshot({ path: 'tests/e2e/screenshots/appointments-1440.png', fullPage: true });

    // 4. Reception & Queue Walk-In Token Issuance & Call Progression
    await page.getByRole('button', { name: 'Reception Queue', exact: true }).first().click();
    await expect(page.getByRole('heading', { name: /reception desk & priority queue/i })).toBeVisible();
    await page.getByRole('button', { name: /walk-in check-in/i }).click();
    await selectOptionByText(page.locator('#qi-br'), 'Meridian Main Medical Center');
    await selectOptionByText(page.locator('#qi-pt'), fullName);
    await selectOptionByText(page.locator('#qi-dr'), 'Dr. Amir Patel');
    await page.getByRole('button', { name: /issue queue token/i }).click();

    const queueRow = page.locator('tr', { hasText: fullName }).first();
    await expect(queueRow).toBeVisible();
    await queueRow.getByRole('button', { name: /^call$/i }).click();
    await expect(queueRow.getByText('called')).toBeVisible();
    await assertNoHorizontalOverflow(page);
    await page.screenshot({ path: 'tests/e2e/screenshots/reception-queue-1440.png', fullPage: true });

    expect(adminErrors.consoleErrors).toEqual([]);
    expect(adminErrors.pageErrors).toEqual([]);
    await adminContext.close();

    // Context 2: Attending Doctor OPD & EMR Clinical Safety workflow
    const docContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const docPage = await docContext.newPage();
    const docErrors = trackErrors(docPage);

    await loginHospital(docPage, 'doctor@meridian.test', 'Clinician#2026!');

    // Doctor records allergy on the new patient & inspects Patient Workspace responsively
    await docPage.getByRole('button', { name: 'Patients & MPI', exact: true }).first().click();
    const docPatientRow = docPage.locator('tr', { hasText: fullName });
    await expect(docPatientRow).toBeVisible();
    await docPatientRow.getByRole('button', { name: /open chart/i }).click();
    await expect(docPage.getByRole('heading', { name: fullName })).toBeVisible();

    await docPage.getByRole('tab', { name: /allergies, problems & history/i }).click();
    await docPage.getByRole('button', { name: /add allergy/i }).click();
    await docPage.getByLabel(/^allergen/i).fill('Latex');
    await docPage.getByLabel(/^severity/i).selectOption('severe');
    await docPage.getByLabel(/^reaction/i).fill('Contact urticaria');
    await docPage.getByRole('button', { name: /save allergy/i }).click();

    await expect(docPage.getByText(/Allergy: Latex \(severe\)/i)).toBeVisible();
    await assertNoHorizontalOverflow(docPage);
    await docPage.screenshot({ path: 'tests/e2e/screenshots/patient-workspace-1440.png', fullPage: true });

    await docPage.setViewportSize({ width: 768, height: 1024 });
    await assertNoHorizontalOverflow(docPage);
    await docPage.setViewportSize({ width: 390, height: 844 });
    await assertNoHorizontalOverflow(docPage);
    await docPage.screenshot({ path: 'tests/e2e/screenshots/patient-workspace-390.png', fullPage: true });
    await docPage.setViewportSize({ width: 1440, height: 900 });

    await docPage.getByRole('button', { name: 'OPD & EMR Workspace', exact: true }).first().click();
    await expect(docPage.getByRole('heading', { name: /outpatient department \(opd\) workspace/i })).toBeVisible();

    // Start new encounter for Amara Okafor
    await docPage.getByRole('button', { name: /new opd encounter/i }).click();
    await selectOptionByText(docPage.locator('#en-br'), 'Meridian Main Medical Center');
    await selectOptionByText(docPage.locator('#en-pt'), fullName);
    await selectOptionByText(docPage.locator('#en-dr'), 'Dr. Amir Patel');
    await docPage.getByLabel(/chief complaint/i).fill('Mild exertional dyspnea x 3 days');
    await docPage.getByRole('button', { name: /^start encounter$/i }).click();

    await expect(docPage.getByText(new RegExp(`MGH-ENC-.*— ${fullName}`))).toBeVisible();
    await expect(docPage.getByText(/Latex \(severe\)/i)).toBeVisible();

    // Create SOAP draft, Sign it (immutable), and issue Versioned Amendment (v2)
    await docPage.getByLabel(/^subjective$/i).fill('Intermittent dry cough and dyspnea.');
    await docPage.getByLabel(/^objective$/i).fill('SpO2 98% RA, lungs clear bilaterally.');
    await docPage.getByLabel(/^assessment$/i).fill('Reactive airway hyperresponsiveness.');
    await docPage.getByLabel(/^plan$/i).fill('Trial albuterol MDI PRN, avoid latex exposure.');
    await docPage.getByRole('button', { name: /save soap draft/i }).click();

    await expect(docPage.getByText(/soap v1/i)).toBeVisible();
    await docPage.getByRole('button', { name: /^sign note$/i }).click();
    await expect(docPage.getByRole('button', { name: /^amend$/i }).first()).toBeVisible();

    await docPage.getByRole('button', { name: /^amend$/i }).first().click();
    await docPage.getByLabel(/amendment reason/i).fill('Added outpatient spirometry follow-up');
    await docPage.getByLabel(/updated plan/i).fill('Trial albuterol MDI PRN, schedule PFT spirometry in 2 weeks.');
    await docPage.getByRole('button', { name: /sign amendment/i }).click();

    await expect(docPage.getByText(/amendment v2/i)).toBeVisible();
    await expect(docPage.getByText(/Amendment Reason: Added outpatient spirometry follow-up/i)).toBeVisible();
    await assertNoHorizontalOverflow(docPage);
    await docPage.screenshot({ path: 'tests/e2e/screenshots/opd-workspace-1440.png', fullPage: true });

    // Open Full Chart -> Verify Timeline & Access History tabs
    await docPage.getByRole('button', { name: /open full chart/i }).click();
    await expect(docPage.getByRole('heading', { name: fullName })).toBeVisible();
    await expect(docPage.getByText(/Chronological Patient Timeline/i)).toBeVisible();
    await docPage.getByRole('tab', { name: /access history/i }).click();
    await expect(docPage.getByRole('cell', { name: /view/i }).first()).toBeVisible();

    expect(docErrors.consoleErrors).toEqual([]);
    expect(docErrors.pageErrors).toEqual([]);
    await docContext.close();
  });
});
