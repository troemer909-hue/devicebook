import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import SupportBanner from './SupportBanner.vue';

const user = (support: SessionUser['support_access'], platform = true): SessionUser => ({
    id: 'p', name: 'P', email: 'p@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: platform,
    mfa_enabled: false, mfa_required: false, permissions: [], support_access: support,
});
afterEach(() => vi.unstubAllGlobals());

describe('Support-Hinweisleiste', () => {
    it('zeigt Mandant und beendet den Zugriff', async () => {
        document.cookie = 'XSRF-TOKEN=abc';
        const fetchMock = vi.fn(async (_url: string) => ({ status: 200, ok: true, json: async () => ({ data: user(null) }) }) as Response);
        vi.stubGlobal('fetch', fetchMock);
        const pinia = createPinia();
        setActivePinia(pinia);
        useAuthStore().user = user({ until: '2026-12-31T12:00:00Z', tenant: { id: 't', name: 'Muster Service' } });
        const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<i/>' } }, { path: '/mandanten', name: 'tenants', component: { template: '<i/>' } }] });
        const w = mount(SupportBanner, { global: { plugins: [pinia, i18n, router] } });
        expect(w.text()).toContain('Mandant: Muster Service');
        await w.find('[data-test=support-leave]').trigger('click');
        await flushPromises();
        expect(String(fetchMock.mock.calls[0][0])).toBe('/api/v1/platform/support-access/leave');
        expect(useAuthStore().user!.support_access).toBeNull();
        expect(router.currentRoute.value.name).toBe('tenants');
    });

    it('ist ohne Support-Zugriff unsichtbar', () => {
        const pinia = createPinia();
        setActivePinia(pinia);
        useAuthStore().user = user(null);
        const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<i/>' } }] });
        expect(mount(SupportBanner, { global: { plugins: [pinia, i18n, router] } }).html()).toBe('<!--v-if-->');
    });
});
