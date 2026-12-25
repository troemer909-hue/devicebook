import type { RouteLocationNormalized, RouteLocationRaw } from 'vue-router';

/** Minimale Sicht auf den Auth-Store (leichter zu testen). */
export interface GuardAuth {
    ready: boolean;
    isAuthenticated: boolean;
    mfaPending: boolean;
    mfaSetup: boolean;
    fetchMe(): Promise<void>;
    can(permission: string): boolean;
}

declare module 'vue-router' {
    interface RouteMeta {
        /** Ohne Anmeldung erreichbar. */
        public?: boolean;
        /** Nur für nicht angemeldete Benutzer (z. B. Login). */
        guestOnly?: boolean;
        /** Benötigte Berechtigung. */
        permission?: string;
        /** Seite nur mit angefangener Anmeldung (zweiter Faktor). */
        requiresMfaPending?: boolean;
        /** Einrichtung des zweiten Faktors (Pflicht der Rolle) statt Code-Eingabe. */
        mfaSetupPage?: boolean;
        layout?: 'auth' | 'app';
    }
}

/** Routen-Wächter: true = weiter, sonst Umleitung. */
export async function resolveAccess(to: RouteLocationNormalized, auth: GuardAuth): Promise<true | RouteLocationRaw> {
    if (!auth.ready) await auth.fetchMe();

    // Zweiter Faktor: nur mit angefangener Anmeldung, und die richtige der beiden Seiten
    if (to.meta.requiresMfaPending) {
        if (!auth.mfaPending) return { name: 'login' };
        if (auth.mfaSetup && !to.meta.mfaSetupPage) return { name: 'login-mfa-setup' };
        if (!auth.mfaSetup && to.meta.mfaSetupPage) return { name: 'login-mfa' };
    }

    if (!to.meta.public && !auth.isAuthenticated) {
        return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : undefined };
    }
    if (to.meta.guestOnly && auth.isAuthenticated) return { name: 'dashboard' };
    if (to.meta.permission && !auth.can(to.meta.permission)) return { name: 'forbidden' };

    return true;
}
