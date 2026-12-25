<script setup lang="ts">
import { nextTick, ref, useId } from 'vue';

defineProps<{ label: string; items: { id: string; label: string }[] }>();
const emit = defineEmits<{ select: [id: string] }>();
const open = ref(false);
const root = ref<HTMLElement | null>(null);
const menuId = useId();

function entries(): HTMLElement[] {
    return [...(root.value?.querySelectorAll<HTMLElement>('[role="menuitem"]') ?? [])];
}
async function show() {
    open.value = true;
    await nextTick();
    entries()[0]?.focus();
}
function hide(refocus = true) {
    open.value = false;
    if (refocus) root.value?.querySelector<HTMLElement>('[aria-haspopup]')?.focus();
}
function onKey(e: KeyboardEvent) {
    const list = entries();
    const i = list.indexOf(document.activeElement as HTMLElement);
    if (e.key === 'ArrowDown') { e.preventDefault(); list[(i + 1) % list.length]?.focus(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); list[(i - 1 + list.length) % list.length]?.focus(); }
    else if (e.key === 'Escape') { e.preventDefault(); hide(); }
    else if (e.key === 'Tab') hide(false);
}
function choose(id: string) {
    emit('select', id);
    hide();
}
</script>

<template>
    <div ref="root" class="ui-menu">
        <button type="button" class="ui-btn ui-btn--secondary" aria-haspopup="menu" :aria-expanded="open" :aria-controls="menuId" @click="open ? hide() : show()">
            {{ label }} ▾
        </button>
        <ul v-if="open" :id="menuId" class="ui-menu__list" role="menu" @keydown="onKey">
            <li v-for="item in items" :key="item.id" role="none">
                <button type="button" role="menuitem" class="ui-menu__item" tabindex="-1" @click="choose(item.id)">{{ item.label }}</button>
            </li>
        </ul>
    </div>
</template>
