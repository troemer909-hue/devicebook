import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { i18n } from '../../i18n';
import { useToastStore } from '../../stores/toast';
import UiButton from './UiButton.vue';
import UiCheckbox from './UiCheckbox.vue';
import UiDialog from './UiDialog.vue';
import UiInput from './UiInput.vue';
import UiMenu from './UiMenu.vue';
import UiPill from './UiPill.vue';
import UiSelect from './UiSelect.vue';
import UiSwitch from './UiSwitch.vue';
import UiTable from './UiTable.vue';
import UiTabs from './UiTabs.vue';

const global = { plugins: [i18n] };

beforeEach(() => setActivePinia(createPinia()));

describe('UiButton', () => {
    it('löst click aus', async () => {
        const w = mount(UiButton, { slots: { default: 'Los' } });
        await w.trigger('click');
        expect(w.emitted('click')).toHaveLength(1);
    });
    it('ist bei loading und disabled nicht klickbar', () => {
        expect(mount(UiButton, { props: { loading: true } }).attributes('disabled')).toBeDefined();
        expect(mount(UiButton, { props: { disabled: true } }).attributes('disabled')).toBeDefined();
    });
    it('meldet Ladezustand per aria-busy', () => {
        expect(mount(UiButton, { props: { loading: true } }).attributes('aria-busy')).toBe('true');
    });
});

describe('UiInput', () => {
    it('verknüpft Label und Feld und aktualisiert v-model', async () => {
        const w = mount(UiInput, { props: { modelValue: '', label: 'Name' } });
        const input = w.get('input');
        expect(w.get('label').attributes('for')).toBe(input.attributes('id'));
        await input.setValue('Anna');
        expect(w.emitted('update:modelValue')?.[0]).toEqual(['Anna']);
    });
    it('markiert Fehler zugänglich', () => {
        const w = mount(UiInput, { props: { modelValue: '', label: 'Name', error: 'Pflicht' } });
        expect(w.get('input').attributes('aria-invalid')).toBe('true');
        expect(w.get('[role="alert"]').text()).toBe('Pflicht');
        expect(w.get('input').attributes('aria-describedby')).toBe(w.get('[role="alert"]').attributes('id'));
    });
});

describe('UiSelect / UiCheckbox / UiSwitch', () => {
    it('Select gibt den gewählten Wert aus', async () => {
        const w = mount(UiSelect, { props: { modelValue: 'a', label: 'X', options: [{ value: 'a', label: 'A' }, { value: 'b', label: 'B' }] } });
        await w.get('select').setValue('b');
        expect(w.emitted('update:modelValue')?.[0]).toEqual(['b']);
    });
    it('Checkbox schaltet um', async () => {
        const w = mount(UiCheckbox, { props: { modelValue: false, label: 'OK' } });
        await w.get('input').setValue(true);
        expect(w.emitted('update:modelValue')?.[0]).toEqual([true]);
    });
    it('Switch hat Rolle switch und kippt per Klick', async () => {
        const w = mount(UiSwitch, { props: { modelValue: false, label: 'An' } });
        expect(w.attributes('role')).toBe('switch');
        expect(w.attributes('aria-checked')).toBe('false');
        await w.trigger('click');
        expect(w.emitted('update:modelValue')?.[0]).toEqual([true]);
    });
});

describe('UiPill', () => {
    it('setzt die Tonklasse', () => {
        expect(mount(UiPill, { props: { tone: 'over' }, slots: { default: 'X' } }).classes()).toContain('over');
    });
});

describe('UiDialog', () => {
    it('ist geschlossen unsichtbar und hat geöffnet die Dialogrolle', async () => {
        const w = mount(UiDialog, { props: { open: false, title: 'T' }, global, attachTo: document.body });
        expect(document.body.querySelector('[role="dialog"]')).toBeNull();
        await w.setProps({ open: true });
        const dlg = document.body.querySelector('[role="dialog"]');
        expect(dlg?.getAttribute('aria-modal')).toBe('true');
        expect(dlg?.getAttribute('aria-labelledby')).toBeTruthy();
        w.unmount();
    });
    it('schließt mit Escape', async () => {
        const w = mount(UiDialog, { props: { open: true, title: 'T' }, global, attachTo: document.body });
        document.body.querySelector('[role="dialog"]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        expect(w.emitted('close')).toHaveLength(1);
        w.unmount();
    });
    it('Schließen-Schaltfläche ist übersetzt beschriftet', () => {
        const w = mount(UiDialog, { props: { open: true, title: 'T' }, global, attachTo: document.body });
        expect(document.body.querySelector('button[aria-label]')?.getAttribute('aria-label')).toBe('Schließen');
        w.unmount();
    });
});

describe('UiMenu', () => {
    it('öffnet per Klick, navigiert mit Pfeiltasten und wählt aus', async () => {
        const w = mount(UiMenu, { props: { label: 'M', items: [{ id: 'a', label: 'A' }, { id: 'b', label: 'B' }] }, attachTo: document.body });
        await w.get('[aria-haspopup]').trigger('click');
        await nextTick();
        const items = w.findAll('[role="menuitem"]');
        expect(items).toHaveLength(2);
        expect(document.activeElement).toBe(items[0].element);
        await w.get('[role="menu"]').trigger('keydown', { key: 'ArrowDown' });
        expect(document.activeElement).toBe(items[1].element);
        await items[1].trigger('click');
        expect(w.emitted('select')?.[0]).toEqual(['b']);
        expect(w.find('[role="menu"]').exists()).toBe(false);
        w.unmount();
    });
    it('schließt mit Escape', async () => {
        const w = mount(UiMenu, { props: { label: 'M', items: [{ id: 'a', label: 'A' }] }, attachTo: document.body });
        await w.get('[aria-haspopup]').trigger('click');
        await w.get('[role="menu"]').trigger('keydown', { key: 'Escape' });
        expect(w.find('[role="menu"]').exists()).toBe(false);
        w.unmount();
    });
});

describe('UiTabs', () => {
    const tabs = [{ id: 'a', label: 'A' }, { id: 'b', label: 'B' }, { id: 'c', label: 'C' }];
    it('markiert den aktiven Tab', () => {
        const w = mount(UiTabs, { props: { modelValue: 'b', tabs, label: 'T' } });
        const sel = w.findAll('[role="tab"]').map((t) => t.attributes('aria-selected'));
        expect(sel).toEqual(['false', 'true', 'false']);
    });
    it('wechselt mit Pfeiltasten zyklisch', async () => {
        const w = mount(UiTabs, { props: { modelValue: 'c', tabs, label: 'T' } });
        await w.get('[role="tablist"]').trigger('keydown', { key: 'ArrowRight' });
        expect(w.emitted('update:modelValue')?.[0]).toEqual(['a']);
        await w.get('[role="tablist"]').trigger('keydown', { key: 'Home' });
        expect(w.emitted('update:modelValue')?.[1]).toEqual(['a']);
    });
});

describe('UiTable', () => {
    const columns = [{ key: 'n', label: 'Name', sortable: true }, { key: 'x', label: 'X' }];
    const rows = [{ id: '1', n: 'A', x: 'a' }, { id: '2', n: 'B', x: 'b' }];
    it('zeigt aria-sort und meldet Sortierwunsch', async () => {
        const w = mount(UiTable, { props: { columns, rows, rowKey: 'id', sortKey: 'n', sortDir: 'desc', caption: 'Geräte' } });
        expect(w.findAll('th')[0].attributes('aria-sort')).toBe('descending');
        expect(w.findAll('th')[1].attributes('aria-sort')).toBeUndefined();
        await w.get('.ui-sortbtn').trigger('click');
        expect(w.emitted('sort')?.[0]).toEqual(['n']);
    });
    it('meldet Zeilenklick und nutzt Zellen-Slots', async () => {
        const w = mount(UiTable, { props: { columns, rows, rowKey: 'id', caption: 'Geräte' }, slots: { 'cell-x': '<template #cell-x="{ row }">[{{ row.x }}]</template>' } });
        expect(w.text()).toContain('[a]');
        await w.findAll('tbody tr')[1].trigger('click');
        expect(w.emitted('rowClick')?.[0][0]).toMatchObject({ id: '2' });
    });
});

describe('Toast-Store', () => {
    it('fügt hinzu und entfernt automatisch', () => {
        vi.useFakeTimers();
        const s = useToastStore();
        s.push('Hallo', 'ok', 1000);
        expect(s.items).toHaveLength(1);
        vi.advanceTimersByTime(1001);
        expect(s.items).toHaveLength(0);
        vi.useRealTimers();
    });
    it('schließt gezielt', () => {
        const s = useToastStore();
        const id = s.push('A', 'info', 0);
        s.push('B', 'info', 0);
        s.dismiss(id);
        expect(s.items.map((i) => i.message)).toEqual(['B']);
    });
});
