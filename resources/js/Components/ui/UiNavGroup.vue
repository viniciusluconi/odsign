<script setup lang="ts">
import { useId } from 'vue';
import { ChevronRight } from '@/icons';
import UiCollapse from './UiCollapse.vue';

/**
 * Grupo do menu lateral que abre os subitens (Envelopes › Pastas, Superadmin › Clientes), no AppLayout e no
 * SuperadminLayout: o botão com o ícone (slot `icon`, 20 px na coluna dos outros itens), o rótulo, um contador (slot
 * `badge`) e a seta de expandir à esquerda, como na árvore do Explorador do Windows 11, e os subitens recuados no slot padrão, na expansão do UiCollapse. `v-model:open` abre e fecha;
 * `active` marca a seção da página aberta (a barra ultramar quando fechado); `nested` para um grupo dentro de outro.
 */
defineProps<{ label: string; active?: boolean; nested?: boolean }>();
const open = defineModel<boolean>('open', { default: false });
const id = useId();
</script>

<template>
    <div>
        <button type="button" class="ods-nav-item ods-subnav-toggle" :class="{ 'ods-subnav-item': nested }" :aria-expanded="open" :aria-controls="id" :data-section-active="active" @click="open = !open">
            <span class="ods-tree-chevron" aria-hidden="true"><ChevronRight :size="16" /></span>
            <slot name="icon" /><span class="min-w-0 flex-1 truncate">{{ label }}</span><slot name="badge" />
        </button>
        <UiCollapse :id="id" :open="open"><div class="ods-subnav"><slot /></div></UiCollapse>
    </div>
</template>
