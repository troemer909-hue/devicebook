import { describe, expect, it } from 'vitest';
import de from './de.json';
import en from './en.json';
import ru from './ru.json';
import tr from './tr.json';

function keys(obj: Record<string, unknown>, prefix = ''): string[] {
    return Object.entries(obj).flatMap(([k, v]) =>
        typeof v === 'object' && v !== null ? keys(v as Record<string, unknown>, `${prefix}${k}.`) : [`${prefix}${k}`],
    );
}

describe('Systemtexte', () => {
    const reference = keys(de).sort();
    it.each([['en', en], ['ru', ru], ['tr', tr]])('%s enthält exakt dieselben Schlüssel wie de', (_name, messages) => {
        expect(keys(messages as Record<string, unknown>).sort()).toEqual(reference);
    });
    it('enthält keine leeren Texte', () => {
        for (const m of [de, en, ru, tr]) {
            for (const k of keys(m)) {
                const value = k.split('.').reduce<any>((o, p) => o[p], m);
                expect(String(value).trim().length).toBeGreaterThan(0);
            }
        }
    });
});
