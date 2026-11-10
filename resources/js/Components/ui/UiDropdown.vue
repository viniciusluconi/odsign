<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

export interface MenuItem {
    label: string;
    action?: () => void;
    href?: string;
    danger?: boolean;
    disabled?: boolean;
    divider?: boolean;
    hidden?: boolean;
}

withDefaults(defineProps<{ items: MenuItem[]; align?: 'left' | 'right'; label?: string }>(), { align: 'right' });
const open = ref(false);
const root = ref<HTMLElement | null>(null);

function onDoc(e: MouseEvent) {
    if (root.value && !root.value.contains(e.target as Node)) open.value = false;
}
function run(i: MenuItem) {
    open.value = false;
    if (i.disabled) return;
    if (i.href) window.location.href = i.href;
    else i.action?.();
}
onMounted(() => document.addEventListener('mousedown', onDoc));
onBeforeUnmount(() => document.removeEventListener('mousedown', onDoc));
</script>

<template>
    <div ref="root" class="relative inline-block">
        <div @click="open = !open" @keydown.esc="open = false">
            <slot :open="open" />
        </div>
        <div
            v-if="open"
            role="menu"
            :aria-label="label"
            class="absolute z-30 mt-1 min-w-[220px] overflow-hidden rounded-sm border border-ink-100 bg-white py-1 shadow-menu"
            :class="align === 'right' ? 'right-0' : 'left-0'"
        >
            <template v-for="(i, idx) in items" :key="idx">
                <div v-if="i.divider && !i.hidden" class="my-1 border-t border-ink-100" />
                <button
                    v-else-if="!i.hidden"
                    type="button"
                    role="menuitem"
                    :disabled="i.disabled"
                    class="block w-full px-4 py-2 text-left text-sm hover:bg-ink-050 disabled:opacity-40"
                    :class="i.danger ? 'text-danger-600' : 'text-ink-900'"
                    @click="run(i)"
                >
                    {{ i.label }}
                </button>
            </template>
        </div>
    </div>
</template>
