<script setup lang="ts" generic="Row extends Record<string, unknown>">
export interface Column { key: string; label: string; sortable?: boolean }

defineProps<{
    columns: Column[];
    rows: Row[];
    rowKey: string;
    sortKey?: string;
    sortDir?: 'asc' | 'desc';
    caption: string;
}>();
const emit = defineEmits<{ sort: [key: string]; rowClick: [row: Row] }>();
</script>

<template>
    <div class="ui-tablewrap">
        <table class="ui-table">
            <caption class="sr-only">{{ caption }}</caption>
            <thead>
                <tr>
                    <th
                        v-for="c in columns"
                        :key="c.key"
                        scope="col"
                        :aria-sort="c.sortable ? (sortKey === c.key ? (sortDir === 'desc' ? 'descending' : 'ascending') : 'none') : undefined"
                    >
                        <button v-if="c.sortable" type="button" class="ui-sortbtn" @click="emit('sort', c.key)">
                            {{ c.label }} <span aria-hidden="true">{{ sortKey === c.key ? (sortDir === 'desc' ? '▼' : '▲') : '↕' }}</span>
                        </button>
                        <template v-else>{{ c.label }}</template>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="String(row[rowKey])" class="ui-row" @click="emit('rowClick', row)">
                    <td v-for="(c, i) in columns" :key="c.key">
                        <slot :name="`cell-${c.key}`" :row="row" :first="i === 0">{{ row[c.key] }}</slot>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
