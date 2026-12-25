import type { RouteLocationNormalized, RouteLocationRaw } from 'vue-router';

/** Minimale Sicht auf den Auth-Store (leichter zu testen). */
export interface GuardAuth {
    ready: boolean;
    isAuthenticated: boolean;
    mfaPending: boolean;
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
        layout?: 'auth' | 'app';
    }
}

/** Routen-Wächter: true = weiter, sonst Umleitung. */
export async function resolveAccess(to: RouteLocationNormalized, auth: GuardAuth): Promise<true | RouteLocationRaw> {
    if (!auth.ready) await auth.fetchMe();

    if (to.meta.requiresMfaPending && !auth.mfaPending) return { name: 'login' };

    if (!to.meta.public && !auth.isAuthenticated) {
        return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : undefined };
    }
    if (to.meta.guestOnly && auth.isAuthenticated) return { name: 'dashboard' };
    if (to.meta.permission && !auth.can(to.meta.permission)) return { name: 'forbidden' };

    return true;
}
