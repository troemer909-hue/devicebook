const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const { totp } = require('./totp.cjs');

const BASE = process.env.E2E_BASE || 'http://127.0.0.1:8791';
const ARTIFACTS = path.join(__dirname, '..', 'artifacts');
const STATE = process.env.E2E_STATE || path.join(require('os').tmpdir(), 'devicebook-e2e-state-' + process.pid + '.json');
const USER = { email: 'e2e-admin@example.test', password: 'E2e-Testpasswort-0815!' };

let failures = 0;
async function test(name, fn, opts = {}) {
    const browser = await chromium.launch();
    const ctx = await browser.newContext({ viewport: opts.viewport ?? { width: 1280, height: 900 }, locale: 'de-DE', storageState: opts.session ? STATE : undefined });
    const page = await ctx.newPage();
    const errors = [];
    const bad = [];
    page.on('response', (r) => { if (r.status() >= 400) bad.push(r.status() + ' ' + r.request().method() + ' ' + new URL(r.url()).pathname); });
    page.on('pageerror', (e) => errors.push(e.message));
    page.on('console', (m) => m.type() === 'error' && !/Failed to load resource/.test(m.text()) && errors.push(m.text()));
    try {
        await fn(page, ctx);
        if (errors.length) throw new Error('Konsolenfehler: ' + errors.join(' | '));
        console.log('ok   ' + name);
    } catch (e) {
        failures++;
        fs.mkdirSync(ARTIFACTS, { recursive: true });
        await page.screenshot({ path: path.join(ARTIFACTS, name.replace(/\W+/g, '_') + '.png') }).catch(() => {});
        console.log('FAIL ' + name + '\n     ' + String(e.message).split('\n')[0] + '\n     URL: ' + page.url() + (bad.length ? '\n     HTTP: ' + bad.slice(0, 5).join(', ') : ''));
    } finally {
        await browser.close();
    }
}

/** Meldet an; beim ersten Mal wird der zweite Faktor über die Oberfläche eingerichtet. Gibt das TOTP-Geheimnis zurück. */
async function login(page, secretRef) {
    await page.goto(BASE + '/login');
    await page.getByLabel('E-Mail').fill(USER.email);
    await page.getByLabel('Passwort').fill(USER.password);
    await page.getByRole('button', { name: /anmelden/i }).click();
    await page.waitForURL(/mfa/);
    if (page.url().includes('mfa-einrichtung')) {
        const secret = (await page.locator('[data-test=secret]').innerText()).trim();
        secretRef.secret = secret;
        await page.getByLabel(/code/i).fill(totp(secret));
        await page.getByRole('button', { name: /Bestätigen und aktivieren/ }).click();
        await page.locator('[data-test=recovery-codes]').waitFor();
        await page.locator('button.btn, button').filter({ hasText: /\S/ }).last().click();
    } else {
        await page.getByLabel(/code/i).fill(totp(secretRef.secret));
        await page.getByRole('button', { name: /bestätigen|anmelden|prüfen/i }).first().click();
    }
    await page.waitForURL((u) => !u.pathname.startsWith('/login'));
    await page.context().storageState({ path: STATE });
}

process.on('exit', () => { if (!process.env.E2E_STATE) fs.rmSync(STATE, { force: true }); });
module.exports = { test, login, BASE, USER, finish: () => process.exit(failures ? 1 : 0) };
