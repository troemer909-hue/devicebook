/** Betriebsstatus → Pill-Ton. Fristenstatus ist ein eigenes Feld (Konzept 7.4) und wird nie hiermit vermischt. */
export const OPERATING_STATUSES = ['active', 'fault', 'blocked', 'out_of_service', 'unclear'] as const;
export function operatingTone(status: string): 'ok' | 'soon' | 'over' | 'na' | 'lock' {
    return ({ active: 'ok', fault: 'over', blocked: 'lock', out_of_service: 'na', unclear: 'soon' } as const)[status as 'active'] ?? 'na';
}
