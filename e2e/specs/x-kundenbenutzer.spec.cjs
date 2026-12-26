const { test, api, BASE, finish } = require('../support/harness.cjs');

/** Kundenbenutzer eines Kunden (Rolle „Mitarbeiter“, nur Kunde Gamma): sieht nur dessen Daten; Kunde Delta desselben Mandanten bleibt verborgen. */
const USER_K = { email: 'e2e-kunde@example.test', password: 'E2e-Testpasswort-0815!' };
const STATE_K = require('path').join(require('os').tmpdir(), 'e2e-kunde-' + process.pid + '.json');
let deltaDeviceId;

async function loginK(page) {
    await page.goto(BASE + '/login');
    await page.getByLabel('E-Mail').fill(USER_K.email);
    await page.getByLabel('Passwort').fill(USER_K.password);
    await page.getByRole('button', { name: /anmelden/i }).click();
    await page.waitForURL((u) => !u.pathname.startsWith('/login'));
    await page.context().storageState({ path: STATE_K });
}

(async () => {
    await test('Mandant A (Administrator): ID des Geräts von Kunde Delta ermitteln', async (page) => {
        await page.goto(BASE + '/');
        const r = await api(page, 'GET', '/api/v1/devices?q=E2E-DELTA-1');
        deltaDeviceId = r.body.data[0]?.id;
        if (!deltaDeviceId) throw new Error('Delta-Gerät fehlt');
    }, { session: true });

    await test('Kundenbenutzer: Anmeldung ohne zweiten Faktor, sieht nur eigene Geräte', async (page) => {
        await loginK(page);
        await page.goto(BASE + '/geraete');
        await page.locator('[data-test=row-link]').filter({ hasText: 'E2E Prüfgerät 1' }).first().waitFor({ timeout: 5000 });
        const text = await page.locator('main').innerText();
        if (/E2E Delta-Gerät/.test(text)) throw new Error('Gerät des anderen Kunden sichtbar');
    });

    await test('Kundenbenutzer: Gerät und Kunde des anderen Kunden sind weder per ID noch per Suche erreichbar', async (page) => {
        await page.goto(BASE + '/');
        const byId = await api(page, 'GET', `/api/v1/devices/${deltaDeviceId}`);
        if (byId.status !== 404 && byId.status !== 403) throw new Error('Direktaufruf: HTTP ' + byId.status);
        const search = await api(page, 'GET', '/api/v1/devices?q=E2E-DELTA-1');
        if (search.body.data.length !== 0) throw new Error('Suche findet Gerät des anderen Kunden');
        const orgs = await api(page, 'GET', '/api/v1/organizations');
        const names = (orgs.body?.data ?? []).map((o) => o.name);
        if (names.includes('E2E Kunde Delta') || names.includes('E2E Kunde Beta')) throw new Error('fremde Kunden sichtbar: ' + names.join(', '));
        await page.goto(BASE + '/geraete/' + deltaDeviceId);
        await page.waitForTimeout(1500);
        if (/E2E Delta-Gerät/.test(await page.locator('body').innerText())) throw new Error('Geräteakte des anderen Kunden sichtbar');
    }, { session: STATE_K });

    await test('Kundenbenutzer: darf keine Geräte anlegen und keine Kunden verwalten (Rechte)', async (page) => {
        await page.goto(BASE + '/geraete');
        await page.locator('h1').first().waitFor();
        if (await page.locator('[data-test=create]').count()) throw new Error('„Gerät anlegen“ sichtbar');
        const create = await api(page, 'POST', '/api/v1/organizations', { name: 'Darf nicht entstehen' });
        if (create.status !== 403) throw new Error('Kunde anlegen: HTTP ' + create.status);
    }, { session: STATE_K });

    await test('Kundenbenutzer: Serviceanfrage für das eigene Gerät stellen', async (page) => {
        await page.goto(BASE + '/service/neu');
        const opt = await page.locator('[data-test=device] option', { hasText: 'E2E Prüfgerät 1' }).first().getAttribute('value');
        await page.locator('[data-test=device] select').selectOption(opt);
        await page.locator('[data-test=title] input').fill('E2E Anfrage vom Kunden');
        await page.locator('[data-test=submit]').click();
        await page.waitForURL((u) => u.pathname.startsWith('/service') && !u.pathname.endsWith('/neu'), { timeout: 10000 });
    }, { session: STATE_K });

    finish();
})();
