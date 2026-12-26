<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';
import { api } from '../../api/client';

interface Item { id: string; text: string; link: string | null; read: boolean; created_at: string }

/** Glocke mit Ungelesen-Zähler (DB-090): Abfrage in festem Takt, keine Echtzeitverbindung. Eine sichtbare Zählung wird per Statusmeldung angekündigt. */
const props = defineProps<{ intervalMs?: number }>();
const { t, d } = useI18n();
const router = useRouter();
const open = ref(false);
const items = ref<Item[]>([]);
const unread = ref(0);
const announce = ref('');
let timer: ReturnType<typeof setInterval> | undefined;

async function load() {
    try {
        const r = await api<{ data: Item[]; meta: { unread: number } }>('GET', '/api/v1/notifications?limit=15');
        if (r.meta.unread > unread.value) announce.value = t('notif.newAnnounce', { n: r.meta.unread });
        items.value = r.data;
        unread.value = r.meta.unread;
    } catch {
        // Abfragefehler stören nicht; der nächste Takt versucht es erneut
    }
}
async function openItem(i: Item) {
    if (!i.read) {
        try { await api('POST', '/api/v1/notifications/read', { ids: [i.id] }); } catch { /* bleibt ungelesen */ }
        i.read = true;
        unread.value = Math.max(0, unread.value - 1);
    }
    open.value = false;
    if (i.link) await router.push(i.link);
}
async function readAll() {
    await api('POST', '/api/v1/notifications/read-all');
    items.value.forEach((i) => (i.read = true));
    unread.value = 0;
}
onMounted(() => { void load(); timer = setInterval(load, props.intervalMs ?? 60000); });
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <div class="relative">
        <button
            type="button"
            class="min-h-11 rounded-lg border px-3.5 text-sm font-medium"
            style="background: var(--surface); border-color: var(--line3); color: var(--ink)"
            :aria-expanded="open"
            aria-haspopup="true"
            data-test="bell"
            @click="open = !open"
        >🔔 <span class="sr-only">{{ t('notif.bell') }}</span><span v-if="unread > 0" class="ml-1 rounded-full px-1.5 text-xs" style="background: var(--accent, #2563eb); color: #fff" data-test="unread">{{ unread }}</span></button>
        <p class="sr-only" role="status" data-test="announce">{{ announce }}</p>
        <div v-if="open" class="absolute right-0 z-20 mt-1 w-80 max-w-[90vw] rounded-lg border p-2 shadow-lg" style="background: var(--surface); border-color: var(--line3)" role="region" :aria-label="t('notif.title')" data-test="panel">
            <div class="flex items-center justify-between px-2 pb-2">
                <strong>{{ t('notif.title') }}</strong>
                <button v-if="unread > 0" type="button" class="text-sm underline" data-test="read-all" @click="readAll">{{ t('notif.readAll') }}</button>
            </div>
            <p v-if="items.length === 0" class="px-2 py-3 text-sm" style="color: var(--muted)" data-test="empty">{{ t('notif.empty') }}</p>
            <ul v-else class="m-0 list-none p-0">
                <li v-for="i in items" :key="i.id">
                    <button type="button" class="w-full rounded px-2 py-2 text-left text-sm" :style="{ fontWeight: i.read ? 400 : 700 }" data-test="item" @click="openItem(i)">
                        {{ i.text }}<span class="block text-xs font-normal" style="color: var(--muted)">{{ d(new Date(i.created_at), 'short') }}</span>
                    </button>
                </li>
            </ul>
            <RouterLink to="/einstellungen/benachrichtigungen" class="block px-2 pt-2 text-sm underline" @click="open = false">{{ t('notif.settings') }}</RouterLink>
        </div>
    </div>
</template>
