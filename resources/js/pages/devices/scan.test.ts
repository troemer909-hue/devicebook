import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { extractToken } from '../../composables/qr';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import QrResolvePage from './QrResolvePage.vue';
import ScanPage from './ScanPage.vue';

const TOKEN = 'aB3_-xyz0123456789ABCDEFGHIJKLMNOPQRSTUVWXY';
const me = (): SessionUser => ({
    id: 'u', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions: ['devices.view'], support_access: null,
});
function stubResolve(status: number, deviceId = 'd1') {
    const calls: { url: string; body: any }[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        calls.push({ url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        return { status, ok: status < 400, json: async () => (status < 400 ? { data: { device_id: deviceId } } : { message: 'neutral' }) } as Response;
    }));
    return calls;
}
function camera(impl: () => Promise<unknown>) {
    Object.defineProperty(globalThis.navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: vi.fn(impl) } });
}
async function mountPage(component: any, path: string) {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = me();
    const stubC = { template: '<i/>' };
    const router = createRouter({ history: createMemoryHistory(), routes: [
        { path: '/scan', name: 'scan', component: stubC }, { path: '/q/:token', name: 'qr', component: stubC }, { path: '/geraete/:id', name: 'device', component: stubC },
    ] });
    await router.push(path);
    const w = mount(component, { global: { plugins: [pinia, i18n, router] }, attachTo: document.body });
    await flushPromises();
    return { w, router };
}
const set = (el: Element | null, v: string) => { const i = el as HTMLInputElement; i.value = v; i.dispatchEvent(new Event('input')); i.dispatchEvent(new Event('change')); };

beforeEach(() => { i18n.global.locale.value = 'de'; });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; Reflect.deleteProperty(globalThis.navigator, 'mediaDevices'); });

describe('Token aus dem Scan', () => {
    it('erkennt URL und rohes Token, lehnt Fremdes ab', () => {
        expect(extractToken(`https://app.example.test/q/${TOKEN}`)).toBe(TOKEN);
        expect(extractToken(`  /q/${TOKEN}?x=1 `)).toBe(TOKEN);
        expect(extractToken(TOKEN)).toBe(TOKEN);
        expect(extractToken('https://example.test/q/zu-kurz')).toBeNull();
        expect(extractToken(`https://example.test/x/${TOKEN}`)).toBeNull();
        expect(extractToken('')).toBeNull();
    });
});

describe('Scan-Seite', () => {
    it('fragt nach der Kamera; bei Ablehnung bleibt die manuelle Eingabe', async () => {
        camera(() => Promise.reject(Object.assign(new Error('x'), { name: 'NotAllowedError' })));
        const { w } = await mountPage(ScanPage, '/scan');
        expect(w.find('[data-test=denied]').exists()).toBe(true);
        expect(w.find('[data-test=retry-camera]').exists()).toBe(true);
        expect(w.find('[data-test=manual]').exists()).toBe(true);
    });

    it('meldet fehlende Kamera und nicht unterstützte Umgebung getrennt', async () => {
        camera(() => Promise.reject(Object.assign(new Error('x'), { name: 'NotFoundError' })));
        expect((await mountPage(ScanPage, '/scan')).w.find('[data-test=none]').exists()).toBe(true);
        document.body.innerHTML = '';
        Reflect.deleteProperty(globalThis.navigator, 'mediaDevices');
        expect((await mountPage(ScanPage, '/scan')).w.find('[data-test=unsupported]').exists()).toBe(true);
        document.body.innerHTML = '';
        camera(() => Promise.reject(new Error('kaputt')));
        expect((await mountPage(ScanPage, '/scan')).w.find('[data-test=camera-error]').exists()).toBe(true);
    });

    it('beendet die Kamera beim Verlassen der Seite', async () => {
        const stopped = vi.fn();
        camera(async () => ({ getTracks: () => [{ stop: stopped }] }));
        const { w } = await mountPage(ScanPage, '/scan');
        w.unmount();
        expect(stopped).toHaveBeenCalled();
    });

    it('löst eine manuelle Eingabe auf und öffnet die Geräteakte', async () => {
        const calls = stubResolve(200, 'dev-9');
        const { w, router } = await mountPage(ScanPage, '/scan');
        set(w.find('[data-test=manual] input').element, `https://x.test/q/${TOKEN}`);
        await flushPromises();
        await w.find('[data-test=manual-submit]').trigger('click');
        await flushPromises();
        expect(calls[0]).toMatchObject({ url: '/api/v1/qr/resolve', body: { token: TOKEN } });
        expect(router.currentRoute.value.name).toBe('device');
        expect(router.currentRoute.value.params.id).toBe('dev-9');
    });

    it('zeigt bei ungültigem Format, unbekanntem Code und Begrenzung die richtige Meldung', async () => {
        const { w } = await mountPage(ScanPage, '/scan');
        set(w.find('[data-test=manual] input').element, 'irgendwas');
        await flushPromises();
        await w.find('[data-test=manual-submit]').trigger('click');
        expect(w.find('[data-test=message]').text()).toContain('kein gültiger DeviceBook-Code');
        stubResolve(404);
        set(w.find('[data-test=manual] input').element, TOKEN);
        await flushPromises();
        await w.find('[data-test=manual-submit]').trigger('click');
        await flushPromises();
        expect(w.find('[data-test=message]').text()).toBe('Dieser Code ist nicht gültig oder nicht verfügbar.');
        stubResolve(429);
        await w.find('[data-test=manual-submit]').trigger('click');
        await flushPromises();
        expect(w.find('[data-test=message]').text()).toContain('Zu viele Versuche');
    });
});

describe('QR-Ziel /q/:token', () => {
    it('leitet nach erfolgreicher Auflösung zur Geräteakte weiter', async () => {
        const calls = stubResolve(200, 'dev-3');
        const { router } = await mountPage(QrResolvePage, `/q/${TOKEN}`);
        expect(calls[0].body).toEqual({ token: TOKEN });
        expect(router.currentRoute.value.name).toBe('device');
        expect(router.currentRoute.value.params.id).toBe('dev-3');
    });

    it('zeigt für jede Ablehnung dieselbe neutrale Seite ohne Gerätedaten', async () => {
        stubResolve(404);
        const { w } = await mountPage(QrResolvePage, `/q/${TOKEN}`);
        expect(w.find('[data-test=invalid]').text()).toContain('nicht gültig oder nicht verfügbar');
        expect(w.text()).not.toContain('dev');
    });
});
