import { defineStore } from 'pinia';
import { api } from '../api/client';

export interface OrganizationSummary { id: string; name: string; type: string }

const KEY = 'db-active-organization';

/** Kundenumschalter: reine Ansichtsauswahl. Die Zugriffsbeschränkung erzwingt der Server. */
export const useOrganizationStore = defineStore('organizations', {
    state: () => ({
        items: [] as OrganizationSummary[],
        activeId: (typeof localStorage !== 'undefined' ? localStorage.getItem(KEY) : null) as string | null,
        loaded: false,
    }),
    actions: {
        async load(): Promise<void> {
            const res = await api<{ data: OrganizationSummary[] }>('GET', '/api/v1/organizations');
            this.items = res.data;
            this.loaded = true;
            if (this.activeId && !this.items.some((o) => o.id === this.activeId)) this.select(null);
        },
        select(id: string | null) {
            this.activeId = id;
            if (id) localStorage.setItem(KEY, id);
            else localStorage.removeItem(KEY);
        },
        reset() {
            this.items = [];
            this.loaded = false;
            this.select(null);
        },
    },
});
