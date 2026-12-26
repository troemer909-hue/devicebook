const { test, login, api, BASE, USER_B, STATE_B, finish } = require('../support/harness.cjs');

/** Zwei Mandanten im Browser: Mandant B sieht nichts von Mandant A, auch nicht über direkte Adressen und IDs. */
const secretB = {};
let deviceIdA;

(async () => {
    await test('Mandant A: ID eines Geräts ermitteln', async (page) => {
        await page.goto(BASE + '/');
        const r = await api(page, 'GET', '/api/v1/devices?q=E2E-SN-0001');
        deviceIdA = r.body.data[0].id;
    }, { session: true });

    await test('Mandant B: Anmeldung mit eigenem zweiten Faktor, leere Daten', async (page) => {
        await login(page, secretB, USER_B, STATE_B);
        for (const [path, ] of [['/geraete'], ['/kunden'], ['/service']]) {
            await page.goto(BASE + path);
            await page.locator('h1').first().waitFor();
            const text = await page.locator('main').innerText();
            if (/E2E Prüfgerät|E2E Kunde|E2E Display/.test(text)) throw new Error('fremde Daten sichtbar auf ' + path);
        }
    });

    await test('Mandant B: direkte Adresse und API-Aufruf für Gerät von A liefern nichts', async (page) => {
        await page.goto(BASE + '/');
        const api404 = await api(page, 'GET', `/api/v1/devices/${deviceIdA}`);
        if (api404.status !== 404 && api404.status !== 403) throw new Error('API-Status ' + api404.status);
        const search = await api(page, 'GET', '/api/v1/devices?q=E2E-SN-0001');
        if (search.body.data.length !== 0) throw new Error('Suche findet Gerät des anderen Mandanten');
        await page.goto(BASE + '/geraete/' + deviceIdA);
        await page.waitForTimeout(1500);
        const text = await page.locator('body').innerText();
        if (/E2E Prüfgerät 1/.test(text)) throw new Error('Geräteakte des anderen Mandanten sichtbar');
        const orgs = await api(page, 'GET', '/api/v1/organizations');
        if (orgs.body.data.some((o) => /E2E Kunde/.test(o.name))) throw new Error('Kunden des anderen Mandanten sichtbar');
    }, { session: STATE_B });

    await test('Mandant B: Änderungsprotokoll nennt nichts von A', async (page) => {
        await page.goto(BASE + '/');
        const r = await api(page, 'GET', '/api/v1/audit-events?per_page=100');
        const text = JSON.stringify(r.body);
        if (text.includes(deviceIdA)) throw new Error('Protokoll von B nennt Gerät von A');
    }, { session: STATE_B });

    finish();
})();
