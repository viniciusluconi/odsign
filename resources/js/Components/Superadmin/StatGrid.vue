<script setup lang="ts">
/**
 * Faixa de indicadores (StatCard) no topo das páginas do Superadmin, a mesma em todas: 2 colunas no celular e, no
 * computador, uma linha só (`columns`: 4, o padrão, a partir do xl; 3 já a partir do sm; 2 fica em 2). Com número
 * ímpar de cartões, o último ocupa a linha inteira enquanto a grade tem 2 colunas (nunca meio cartão sozinho no
 * celular). Margem de baixo igual em todas as páginas; quem leva a um filtro é o próprio StatCard (`href`).
 */
withDefaults(defineProps<{ columns?: 2 | 3 | 4 }>(), { columns: 4 });
</script>

<template>
    <div
        class="mb-6 grid grid-cols-2 gap-3 sm:gap-4"
        :class="{
            'xl:grid-cols-4 max-xl:[&>*:last-child:nth-child(odd)]:col-span-2': columns === 4,
            'sm:grid-cols-3 max-sm:[&>*:last-child:nth-child(odd)]:col-span-2': columns === 3,
            '[&>*:last-child:nth-child(odd)]:col-span-2': columns === 2,
        }"
    >
        <slot />
    </div>
</template>
