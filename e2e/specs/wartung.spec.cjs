const fs = require('fs');
const { test, api, BASE, finish } = require('../support/harness.cjs');

/** Wartung: Plan über die API vorbereiten (Einrichtung), Durchführung über die Oberfläche (Kern des Tests). */
const S = { session: true };
const seed = () => JSON.parse(fs.readFileSync(process.env.E2E_SEED, 'utf8'));

(async () => {
    await test('Wartungsplan einrichten: Gerät in Betrieb, Plan mit Checkliste, Aufgabe entsteht', async (page) => {
        await page.goto(BASE + '/');
        const list = await api(page, 'GET', '/api/v1/devices?q=E2E-SN-0001');
        if (list.status !== 200) throw new Error('Geräteliste: HTTP ' + list.status + ' ' + JSON.stringify(list.body).slice(0, 200));
        const device = list.body.data[0];
        if (!device) throw new Error('Gerät aus dem vorigen Ablauf fehlt');
        const patched = await api(page, 'PATCH', `/api/v1/devices/${device.id}`, { name: device.name, commissioned_on: '2025-01-15' });
        if (patched.status !== 200) throw new Error('Inbetriebnahme setzen: HTTP ' + patched.status + ' ' + JSON.stringify(patched.body).slice(0, 200));
        const plan = await api(page, 'POST', `/api/v1/devices/${device.id}/maintenance-plans`, { deadline_requirement_id: seed().requirement_id, checklist_id: seed().checklist_id });
        if (plan.status !== 201) throw new Error('Plan anlegen: HTTP ' + plan.status + ' ' + JSON.stringify(plan.body).slice(0, 300));
    }, S);

    await test('Wartung durchführen: Kalender, Checkliste, Zusammenfassung, Abschluss', async (page) => {
        await page.goto(BASE + '/wartungen');
        await page.locator('[data-test=calendar]').waitFor();
        await page.locator('[data-test=views] button').last().click(); // Listenansicht
        await page.getByRole('link', { name: /E2E Prüfgerät 1|E2E Jahreswartung/ }).first().click();
        await page.waitForURL(/\/aufgaben\//);
        await page.locator('[data-test=step]').waitFor({ timeout: 5000 });
        await page.locator('[data-test=yes]').click();
        await page.locator('[data-test=next]').click();
        await page.locator('[data-test=summary]').waitFor();
        await page.locator('[data-test=submit]').click();
        await page.locator('[data-test=finished]').waitFor({ timeout: 8000 });
    }, S);

    await test('Nach der Durchführung entsteht die nächste Aufgabe, die erledigte ist unveränderlich', async (page) => {
        await page.goto(BASE + '/');
        const dev = (await api(page, 'GET', '/api/v1/devices?q=E2E-SN-0001')).body.data[0];
        const tasks = (await api(page, 'GET', '/api/v1/maintenance-tasks?device_id=' + dev.id + '&per_page=50')).body.data;
        const open = tasks.filter((t) => t.status === 'open');
        const done = tasks.filter((t) => t.status === 'done');
        if (open.length !== 1 || done.length !== 1) throw new Error(`offen ${open.length}, erledigt ${done.length}`);
        const again = await api(page, 'POST', `/api/v1/maintenance-tasks/${done[0].id}/complete`, { completed_on: '2026-12-26', results: {} });
        if (again.status < 400) throw new Error('erledigte Aufgabe ließ sich erneut abschließen');
    }, S);

    await test('PDF-Protokoll der erledigten Wartung über die Schaltfläche herunterladen', async (page) => {
        await page.goto(BASE + '/');
        const dev = (await api(page, 'GET', '/api/v1/devices?q=E2E-SN-0001')).body.data[0];
        const done = (await api(page, 'GET', '/api/v1/maintenance-tasks?device_id=' + dev.id + '&per_page=50')).body.data.find((t) => t.status === 'done');
        await page.goto(BASE + '/aufgaben/' + done.id);
        await page.locator('[data-test=finished]').waitFor();
        const [download] = await Promise.all([page.waitForEvent('download', { timeout: 30000 }), page.locator('[data-test=report-pdf]').click()]);
        const file = await download.path();
        const head = require('fs').readFileSync(file).subarray(0, 5).toString();
        if (head !== '%PDF-') throw new Error('Datei ist kein PDF: ' + head);
        if (require('fs').statSync(file).size < 1000) throw new Error('PDF auffällig klein');
    }, S);

    await test('Gerätestammblatt als PDF aus der Geräteakte', async (page) => {
        await page.goto(BASE + '/');
        const dev = (await api(page, 'GET', '/api/v1/devices?q=E2E-SN-0001')).body.data[0];
        await page.goto(BASE + '/geraete/' + dev.id);
        const [download] = await Promise.all([page.waitForEvent('download', { timeout: 30000 }), page.getByRole('button', { name: /Gerätestammblatt/ }).click()]);
        if (require('fs').readFileSync(await download.path()).subarray(0, 5).toString() !== '%PDF-') throw new Error('kein PDF');
    }, S);

    finish();
})();
