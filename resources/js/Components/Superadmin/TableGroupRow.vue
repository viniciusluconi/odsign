<script setup lang="ts">
/**
 * Linha de grupo dentro de uma `.ods-table` (um `<tbody>` por grupo): o nome do grupo em caixa-alta, em grafite, na
 * largura da tabela (`colspan`), anunciado como cabeçalho do grupo (scope="rowgroup"). `first`: o primeiro grupo, sem o
 * respiro de cima que separa os seguintes. Integrações › Visão geral e as Mensagens do WhatsApp e do SMS.
 */
defineProps<{ label: string; colspan: number; first?: boolean }>();
</script>

<template>
    <tr>
        <th :colspan="colspan" scope="rowgroup" class="bg-surface tracking-wide text-ink-700 uppercase">
            <span class="block" :class="{ 'pt-4': !first }">{{ label }}</span>
        </th>
    </tr>
</template>
