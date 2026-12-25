import jsQR from 'jsqr';

const TOKEN = /^[A-Za-z0-9_-]{43}$/;

/** Token aus dem gescannten Text: entweder die ganze URL (…/q/<token>) oder das Token selbst. */
export function extractToken(text: string): string | null {
    const value = text.trim();
    if (TOKEN.test(value)) return value;
    const m = value.match(/\/q\/([A-Za-z0-9_-]{43})(?:[/?#]|$)/);
    return m ? m[1] : null;
}

/** Einen Kamerabild-Ausschnitt dekodieren (RGBA); gibt den Text oder null zurück. */
export function decodeFrame(data: Uint8ClampedArray, width: number, height: number): string | null {
    return jsQR(data, width, height, { inversionAttempts: 'dontInvert' })?.data ?? null;
}
