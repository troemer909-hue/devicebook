import { ref } from 'vue';

/** Meldet den Service Worker an und zeigt einen Hinweis, wenn eine neue Version bereitsteht (DB-092). */
export const updateReady = ref(false);
let waiting: ServiceWorker | null = null;

export async function registerServiceWorker(nav: Navigator = navigator): Promise<void> {
    if (!('serviceWorker' in nav)) return;
    try {
        const reg = await nav.serviceWorker.register('/sw.js');
        const check = () => {
            if (reg.waiting && nav.serviceWorker.controller) { waiting = reg.waiting; updateReady.value = true; }
        };
        check();
        reg.addEventListener('updatefound', () => reg.installing?.addEventListener('statechange', check));
    } catch {
        // ohne Service Worker läuft die App normal weiter
    }
}

export function applyUpdate(): void {
    waiting?.postMessage('skip-waiting');
    window.location.reload();
}
