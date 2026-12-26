const { test, login, BASE, finish } = require('../support/harness.cjs');
const secretRef = {};

(async () => {
    await test('Falsches Passwort wird abgewiesen', async (page) => {
        await page.goto(BASE + '/login');
        await page.getByLabel('E-Mail').fill('e2e-admin@example.test');
        await page.getByLabel('Passwort').fill('falsches-Passwort-123');
        await page.getByRole('button', { name: /anmelden/i }).click();
        await page.locator('[role=alert], [data-test=error], .text-\\[var\\(--danger\\)\\]').first().waitFor({ timeout: 5000 });
        if (!page.url().includes('/login')) throw new Error('Weiterleitung trotz falschem Passwort');
    });

    await test('Anmeldung mit Einrichtung des zweiten Faktors und Startseite', async (page) => {
        await login(page, secretRef);
        await page.locator('h1').first().waitFor();
    });

    // Die Sitzung der ersten Anmeldung wird wiederverwendet (ein TOTP-Code darf nicht zweimal im selben 30-s-Fenster benutzt werden)
    await test('Navigation: Kunden, Geräte, Service, Garantien, Berichte laden ohne Fehler', async (page) => {
        for (const [path, ] of [['/kunden'], ['/geraete'], ['/service'], ['/garantien'], ['/berichte'], ['/einstellungen']]) {
            await page.goto(BASE + path);
            await page.locator('h1').first().waitFor({ timeout: 5000 });
            if (page.url().includes('/login')) throw new Error('unerwartet abgemeldet bei ' + path);
        }
    }, { session: true });

    await test('Kunde über die Oberfläche anlegen und in der Liste sehen', async (page) => {
        await page.goto(BASE + '/kunden');
        await page.locator('[data-test=create]').click();
        await page.getByLabel('Name').fill('E2E Kunde Beta');
        await page.getByRole('dialog').getByRole('button').filter({ hasText: /speichern|anlegen/i }).first().click();
        await page.getByText('E2E Kunde Beta').first().waitFor({ timeout: 5000 });
    }, { session: true });

    await test('Mobil (390 px): Startseite ohne horizontales Scrollen', async (page) => {
        await page.goto(BASE + '/');
        await page.locator('h1').first().waitFor();
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
        if (overflow) throw new Error('horizontales Scrollen auf der Startseite');
    }, { viewport: { width: 390, height: 800 }, session: true });

    await test('Abmelden führt zur Anmeldung und schützt Seiten', async (page) => {
        await page.goto(BASE + '/');
        await page.locator('h1').first().waitFor();
        await page.getByRole('button', { name: /abmelden/i }).first().click().catch(async () => {
            await page.getByRole('button', { name: /menü|konto|profil/i }).first().click();
            await page.getByRole('button', { name: /abmelden/i }).first().click();
        });
        await page.waitForURL(/login/);
        await page.goto(BASE + '/geraete');
        await page.waitForURL(/login/);
    }, { session: true });
    finish();
})();
