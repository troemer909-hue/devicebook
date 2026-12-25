import { defineStore } from 'pinia';
import { api, ApiError } from '../api/client';
import { setLocale, LOCALES, type AppLocale } from '../i18n';

export interface SessionUser {
    id: string;
    name: string;
    email: string;
    locale: AppLocale;
    tenant: { id: string; name: string; operating_mode?: 'service' | 'own_operation' } | null;
    organization_scope: 'all' | 'assigned';
    organization_ids: string[] | null;
    is_platform_admin: boolean;
    mfa_enabled: boolean;
    mfa_required: boolean;
    permissions: string[];
    support_access: { until: string; reason?: string; grant_id?: string; tenant?: { id: string; name: string | null } } | null;
}

type UserEnvelope = { data: SessionUser };

export interface MfaSetupData { secret: string; otpauth_uri: string; qr_svg: string }

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: null as SessionUser | null,
        ready: false,
        mfaPending: false,
        mfaSetup: false,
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
        /** @returns 'ok', 'mfa' (Code erforderlich) oder 'mfa-setup' (Rolle verlangt den zweiten Faktor, er ist noch nicht eingerichtet) */
        async login(email: string, password: string): Promise<'ok' | 'mfa' | 'mfa-setup'> {
            const res = await api<UserEnvelope & { mfa_required?: boolean; mfa_setup_required?: boolean }>('POST', '/api/v1/auth/login', { email, password });
            if (res.mfa_required || res.mfa_setup_required) {
                this.mfaPending = true;
                this.mfaSetup = !!res.mfa_setup_required;
                return res.mfa_setup_required ? 'mfa-setup' : 'mfa';
            }
            this.mfaPending = false;
            this.mfaSetup = false;
            this.applyUser(res.data);
            return 'ok';
        },
        /** Zweiter Faktor: Code aus der App oder Wiederherstellungscode. */
        async verifyMfa(code: string): Promise<void> {
            const res = await api<UserEnvelope>('POST', '/api/v1/auth/mfa/verify', { code });
            this.mfaPending = false;
            this.applyUser(res.data);
        },
        /** Einrichtung beginnen (Secret, otpauth-URI und QR-Code als SVG). */
        async startMfaSetup(): Promise<MfaSetupData> {
            return api<MfaSetupData>('POST', '/api/v1/auth/mfa/setup');
        },
        /** Einrichtung bestätigen. Bei einer angefangenen Anmeldung ist der Benutzer danach angemeldet. */
        async confirmMfaSetup(code: string): Promise<string[]> {
            const res = await api<{ recovery_codes: string[]; user?: SessionUser }>('POST', '/api/v1/auth/mfa/confirm', { code });
            if (res.user) {
                this.mfaPending = false;
                this.mfaSetup = false;
                this.applyUser(res.user);
            }
            return res.recovery_codes;
        },
        /** Eigene Stammdaten ändern (Sprache wirkt sofort). */
        async updateProfile(changes: { locale?: AppLocale; name?: string }): Promise<void> {
            const res = await api<UserEnvelope>('PATCH', '/api/v1/profile', changes);
            this.applyUser(res.data);
        },
        /** Neue Wiederherstellungscodes (Passwort zur Bestätigung). Die alten werden ungültig. */
        async regenerateRecoveryCodes(password: string): Promise<string[]> {
            const res = await api<{ recovery_codes: string[] }>('POST', '/api/v1/auth/mfa/recovery-codes', { password });
            return res.recovery_codes;
        },
        async disableMfa(password: string): Promise<void> {
            await api('DELETE', '/api/v1/auth/mfa', { password });
            await this.fetchMe();
        },
        /** Support-Zugriff betreten (Plattformverwaltung); danach Sitzung neu laden. */
        async enterSupport(tenantId: string, grantId: string): Promise<void> {
            await api('POST', '/api/v1/platform/support-access/enter', { tenant_id: tenantId, grant_id: grantId });
            await this.fetchMe();
        },
        async leaveSupport(): Promise<void> {
            const res = await api<{ data: SessionUser }>('POST', '/api/v1/platform/support-access/leave');
            this.applyUser(res.data);
        },
        async logout(): Promise<void> {
            try {
                await api('POST', '/api/v1/auth/logout');
            } finally {
                this.applyUser(null);
                this.mfaPending = false;
                this.mfaSetup = false;
            }
        },
        /** Sitzung serverseitig beendet (401 bei einem Aufruf). */
        sessionLost() {
            this.applyUser(null);
        },
    },
});
