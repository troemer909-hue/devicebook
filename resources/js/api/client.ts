import { i18n } from '../i18n';

export class ApiError extends Error {
    constructor(
        public status: number,
        message: string,
        public errors: Record<string, string[]> = {},
    ) {
        super(message);
    }
}

function xsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : null;
}

export async function ensureCsrfCookie(): Promise<void> {
    await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
}

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

/** Aufruf der API (Sanctum-Cookie-Sitzung, CSRF, Sprache). Wirft ApiError bei Fehlerstatus. */
export async function api<T = unknown>(method: Method, path: string, body?: unknown, retried = false): Promise<T> {
    if (method !== 'GET' && xsrfToken() === null) await ensureCsrfCookie();

    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Accept-Language': String(i18n.global.locale.value),
        'X-Requested-With': 'XMLHttpRequest',
    };
    const token = xsrfToken();
    if (token) headers['X-XSRF-TOKEN'] = token;
    if (body !== undefined) headers['Content-Type'] = 'application/json';

    const res = await fetch(path, {
        method,
        credentials: 'same-origin',
        headers,
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    // Abgelaufenes CSRF-Token: einmal neu holen und wiederholen
    if (res.status === 419 && !retried) {
        await ensureCsrfCookie();
        return api<T>(method, path, body, true);
    }
    if (res.status === 204) return undefined as T;

    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new ApiError(res.status, data.message ?? res.statusText, data.errors ?? {});
    return data as T;
}
