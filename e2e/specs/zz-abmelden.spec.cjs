const { test, BASE, finish } = require('../support/harness.cjs');

(async () => {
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
