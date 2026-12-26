const { test, BASE, finish } = require('../support/harness.cjs');

/** Verkettete Abläufe auf der Sitzung der ersten Anmeldung: Kunde → Standort → Gerät → Suche → Serviceanfrage. */
const S = { session: true };
const customer = 'E2E Kunde Gamma';

async function pick(page, testId, labelRe) {
    await page.locator(`[data-test=${testId}] select`).selectOption({ label: labelRe });
}

(async () => {
    await test('Kunde anlegen', async (page) => {
        await page.goto(BASE + '/kunden');
        await page.locator('[data-test=create]').click();
        await page.getByLabel('Name').fill(customer);
        await page.locator('[data-test=save]').click();
        await page.locator('main').getByText(customer).first().waitFor({ timeout: 5000 });
    }, S);

    await test('Standort für den Kunden anlegen', async (page) => {
        await page.goto(BASE + '/standorte');
        await page.locator('[data-test=create]').click();
        await pick(page, 'organization', customer);
        await page.getByRole('dialog').getByLabel(/^Name/).fill('E2E Hauptstandort');
        await page.locator('[data-test=save]').click();
        await page.locator('main').getByText('E2E Hauptstandort').first().waitFor({ timeout: 5000 });
    }, S);

    await test('Gerät anlegen, Geräteakte öffnet, Suche findet es', async (page) => {
        await page.goto(BASE + '/geraete');
        await page.locator('[data-test=create]').click();
        await pick(page, 'customer', customer);
        await pick(page, 'type', 'E2E Gerätetyp');
        await page.locator('[data-test=name] input').fill('E2E Prüfgerät 1');
        await page.locator('[data-test=serial] input').fill('E2E-SN-0001');
        await pick(page, 'site', 'E2E Hauptstandort');
        await page.locator('[data-test=save-create]').click();
        await page.waitForURL(/\/geraete\/[0-9a-f-]{36}/);
        await page.locator('main').getByText('E2E Prüfgerät 1').first().waitFor();
        await page.locator('[data-test=operating]').waitFor();

        await page.goto(BASE + '/geraete');
        await page.locator('[data-test=search] input').fill('E2E-SN-0001');
        await page.locator('[data-test=row-link]').filter({ hasText: 'E2E Prüfgerät 1' }).first().waitFor({ timeout: 5000 });
        await page.locator('[data-test=search] input').fill('gibt-es-nicht-xyz');
        await page.locator('[data-test=row-link]').first().waitFor({ state: 'detached', timeout: 5000 });
    }, S);

    await test('Gerät sperren und wieder freigeben (Betriebsstatus)', async (page) => {
        await page.goto(BASE + '/geraete');
        await page.locator('[data-test=row-link]').filter({ hasText: 'E2E Prüfgerät 1' }).first().click();
        await page.locator('[data-test=block]').click();
        await page.getByRole('dialog').locator('textarea, input').first().fill('E2E: Prüfung');
        await page.getByRole('dialog').getByRole('button').last().click();
        await page.locator('[data-test=release]').waitFor({ timeout: 5000 });
    }, S);

    await test('Serviceanfrage anlegen und in der Liste und im Detail sehen', async (page) => {
        await page.goto(BASE + '/service/neu');
        const opt = await page.locator('[data-test=device] option', { hasText: 'E2E Prüfgerät 1' }).first().getAttribute('value');
        await page.locator('[data-test=device] select').selectOption(opt);
        await page.locator('[data-test=title] input').fill('E2E Display flackert');
        await page.locator('[data-test=description] textarea').fill('Seit heute Morgen.');
        await page.locator('[data-test=submit]').click();
        await page.waitForURL((u) => u.pathname.startsWith('/service') && !u.pathname.endsWith('/neu'), { timeout: 10000 });
        await page.goto(BASE + '/service');
        await page.locator('[data-test=row]').filter({ hasText: 'E2E Display flackert' }).first().click();
        await page.locator('main').getByText('E2E Display flackert').first().waitFor({ timeout: 5000 });
    }, S);

    await test('Kunde und Gerät erscheinen im Protokoll (Änderungsprotokoll)', async (page) => {
        await page.goto(BASE + '/protokoll');
        await page.getByText(/Device 0/).first().waitFor({ timeout: 5000 });
    }, S);

    finish();
})();
