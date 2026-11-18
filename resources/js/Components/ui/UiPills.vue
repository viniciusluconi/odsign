<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/**
 * Visões de uma lista em pílulas, no topo da página (ex.: Todos · Meus · Lixeira, em Modelos): cada pílula é um link (a
 * visão fica na URL, como ?view=) e a ativa leva aria-current. Mesmo desenho das pílulas de canal do Chat do Superadmin;
 * no celular, a linha rola de lado sem alargar a página. Pílula de 32 px com a área de toque de 40 (ods-hit), que cabe
 * no recuo de 4 px da linha.
 */
defineProps<{ items: { key: string; label: string; href: string; count?: number }[]; active: string; label: string }>();
</script>

<template>
    <nav :aria-label="label" class="scrollbar-none relative -m-1 flex gap-2 overflow-x-auto p-1">
        <Link
            v-for="i in items"
            :key="i.key"
            :href="i.href"
            class="ods-hit inline-flex h-8 shrink-0 items-center gap-1 rounded-full px-3.5 text-sm whitespace-nowrap transition-colors"
            :class="i.key === active ? 'bg-accent-100 font-medium text-accent-600' : 'bg-white text-ink-700 ring-1 ring-inset ring-panel-edge hover:bg-surface-tint'"
            :aria-current="i.key === active ? 'page' : undefined"
        >
            {{ i.label }}<span v-if="i.count !== undefined" class="tabular-nums">{{ i.count }}</span>
        </Link>
    </nav>
</template>
