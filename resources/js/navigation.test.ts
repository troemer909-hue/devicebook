import { describe, expect, it } from 'vitest';
import { NAVIGATION, visibleNavigation } from './navigation';

const keys = (perms: string[]) => visibleNavigation((p) => perms.includes(p)).map((i) => i.key);

describe('Navigation', () => {
    it('zeigt ohne Berechtigungen nur das Dashboard', () => {
        expect(keys([])).toEqual(['dashboard']);
    });

    it('zeigt Menüpunkte nur mit passender Berechtigung', () => {
        expect(keys(['users.view', 'audit.view'])).toEqual(['dashboard', 'users', 'audit']);
        expect(keys(['organizations.view'])).toContain('customers');
        expect(keys(['organizations.view'])).not.toContain('users');
    });

    it('jeder Menüpunkt außer dem Dashboard ist durch eine Berechtigung geschützt', () => {
        expect(NAVIGATION.filter((i) => !i.permission).map((i) => i.key)).toEqual(['dashboard']);
    });
});
