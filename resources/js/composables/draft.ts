/** Lokaler Entwurfsspeicher (localStorage): übersteht Verbindungsabbruch, Neuladen und Schließen des Browsers. */
const PREFIX = 'devicebook.draft.';

export function loadDraft<T>(key: string): T | null {
    try {
        const raw = localStorage.getItem(PREFIX + key);
        return raw ? (JSON.parse(raw) as T) : null;
    } catch {
        return null;
    }
}

export function saveDraft(key: string, value: unknown): void {
    try {
        localStorage.setItem(PREFIX + key, JSON.stringify(value));
    } catch {
        // Speicher voll oder gesperrt: der Entwurf bleibt dann nur im Arbeitsspeicher
    }
}

export function clearDraft(key: string): void {
    try {
        localStorage.removeItem(PREFIX + key);
    } catch {
        // nichts zu tun
    }
}
