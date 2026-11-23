<script setup lang="ts">
import { useId } from 'vue';
import { ChevronDown } from '@/icons';
import UiCollapse from './UiCollapse.vue';

/**
 * Grupo do menu lateral que abre os subitens (Envelopes › Pastas, Superadmin › Clientes), no AppLayout e no
 * SuperadminLayout: o botão com o ícone (slot `icon`, 20 px na coluna dos outros itens), o rótulo, um contador (slot
 * `badge`) e a seta, e os subitens recuados no slot padrão, na expansão do UiCollapse. `v-model:open` abre e fecha;
 * `active` marca a seção da página aberta (a barra ultramar quando fechado); `nested` para um grupo dentro de outro.
 */
defineProps<{ label: string; active?: boolean; nested?: boolean }>();
const open = defineModel<boolean>('open', { default: false });
const id = useId();
</script>

<template>
    <div>
        <button type="button" class="ods-nav-item ods-subnav-toggle" :class="{ 'ods-subnav-item': nested }" :aria-expanded="open" :aria-controls="id" :data-section-active="active" @click="open = !open">
            <slot name="icon" /><span class="min-w-0 flex-1 truncate">{{ label }}</span><slot name="badge" />
            <ChevronDown :size="16" class="shrink-0 transition-transform" :class="{ 'rotate-180': open }" />
        </button>
        <UiCollapse :id="id" :open="open"><div class="ods-subnav"><slot /></div></UiCollapse>
    </div>
</template>
