import { defineStore } from 'pinia';

export interface ToastItem { id: number; message: string; tone: 'info' | 'ok' | 'error' }

let counter = 0;

export const useToastStore = defineStore('toast', {
    state: () => ({ items: [] as ToastItem[] }),
    actions: {
        push(message: string, tone: ToastItem['tone'] = 'info', timeoutMs = 5000): number {
            const id = ++counter;
            this.items.push({ id, message, tone });
            if (timeoutMs > 0) setTimeout(() => this.dismiss(id), timeoutMs);
            return id;
        },
        dismiss(id: number) {
            this.items = this.items.filter((i) => i.id !== id);
        },
    },
});
