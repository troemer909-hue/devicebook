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

/** Datei-Upload (Mehrteil) mit Fortschritt; Sanctum-Cookie und CSRF wie bei api(). */
export async function apiUpload<T = unknown>(path: string, form: FormData, onProgress?: (percent: number) => void, retried = false): Promise<T> {
    if (xsrfToken() === null) await ensureCsrfCookie();
    const token = xsrfToken();
    return new Promise<T>((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', path);
        xhr.withCredentials = true;
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('Accept-Language', String(i18n.global.locale.value));
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        if (token) xhr.setRequestHeader('X-XSRF-TOKEN', token);
        xhr.upload.onprogress = (e) => {
            if (e.lengthComputable) onProgress?.(Math.round((e.loaded / e.total) * 100));
        };
        xhr.onerror = () => reject(new ApiError(0, 'network'));
        xhr.onload = async () => {
            if (xhr.status === 419 && !retried) {
                await ensureCsrfCookie();
                apiUpload<T>(path, form, onProgress, true).then(resolve, reject);
                return;
            }
            let data: { message?: string; errors?: Record<string, string[]> } = {};
            try {
                data = JSON.parse(xhr.responseText);
            } catch {
                data = {};
            }
            if (xhr.status >= 200 && xhr.status < 300) resolve(data as T);
            else reject(new ApiError(xhr.status, data.message ?? xhr.statusText, data.errors ?? {}));
        };
        xhr.send(form);
    });
}

/** Datei über die berechtigte Abruf-Route laden (Cookie-Sitzung); Fehlertexte der API werden als ApiError weitergegeben. */
export async function fetchBlob(path: string): Promise<Blob> {
    const res = await fetch(path, { credentials: 'same-origin', headers: { Accept: '*/*', 'Accept-Language': String(i18n.global.locale.value), 'X-Requested-With': 'XMLHttpRequest' } });
    if (!res.ok) {
        const data = await res.json().catch(() => ({}));
        throw new ApiError(res.status, data.message ?? res.statusText, data.errors ?? {});
    }
    return res.blob();
}
