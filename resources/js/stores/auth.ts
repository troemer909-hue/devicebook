import { defineStore } from 'pinia';
import { api, ApiError } from '../api/client';
import { setLocale, LOCALES, type AppLocale } from '../i18n';

export interface SessionUser {
    id: string;
    name: string;
    email: string;
    locale: AppLocale;
    tenant: { id: string; name: string } | null;
    organization_scope: 'all' | 'assigned';
    organization_ids: string[] | null;
    is_platform_admin: boolean;
    permissions: string[];
    support_access: { until: string; reason?: string } | null;
}

type UserEnvelope = { data: SessionUser };

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: null as SessionUser | null,
        ready: false,
        mfaPending: false,
    }),
    getters: {
        isAuthenticated: (s) => s.user !== null,
    },
    actions: {
        can(permission: string): boolean {
            return this.user?.permissions.includes(permission) ?? false;
        },
        applyUser(user: SessionUser | null) {
            this.user = user;
            if (user && LOCALES.includes(user.locale)) setLocale(user.locale);
        },
        /** Sitzung beim Start prüfen. 401 = nicht angemeldet. */
        async fetchMe(): Promise<void> {
            try {
                const res = await api<UserEnvelope>('GET', '/api/v1/me');
                this.applyUser(res.data);
            } catch (e) {
                if (!(e instanceof ApiError) || e.status !== 401) throw e;
                this.applyUser(null);
            } finally {
                this.ready = true;
            }
        },
        /** @returns 'ok' oder 'mfa', wenn ein zweiter Faktor verlangt wird */
        async login(email: string, password: string): Promise<'ok' | 'mfa'> {
            const res = await api<UserEnvelope & { mfa_required?: boolean }>('POST', '/api/v1/auth/login', { email, password });
            if (res.mfa_required) {
                this.mfaPending = true;
                return 'mfa';
            }
            this.mfaPending = false;
            this.applyUser(res.data);
            return 'ok';
        },
        /** Zweiter Faktor (Vertrag mit DB-014: POST /api/v1/auth/mfa/verify {code}). */
        async verifyMfa(code: string): Promise<void> {
            const res = await api<UserEnvelope>('POST', '/api/v1/auth/mfa/verify', { code });
            this.mfaPending = false;
            this.applyUser(res.data);
        },
        async logout(): Promise<void> {
            try {
                await api('POST', '/api/v1/auth/logout');
            } finally {
                this.applyUser(null);
                this.mfaPending = false;
            }
        },
        /** Sitzung serverseitig beendet (401 bei einem Aufruf). */
        sessionLost() {
            this.applyUser(null);
        },
    },
});
