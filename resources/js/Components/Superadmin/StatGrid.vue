<script setup lang="ts">
/**
 * Faixa de indicadores (StatCard) no topo das páginas do Superadmin, a mesma em todas: 2 colunas no celular e, no
 * computador, uma linha só (`columns`: 4, o padrão, no computador largo; 3 já no tablet; 2 fica em 2). As colunas seguem a
 * largura da faixa medida no tamanho do texto: com ele ampliado, há menos por linha (1 no celular), para o valor não
 * quebrar no meio. Com número ímpar de cartões, o último ocupa a linha inteira enquanto a grade tem 2 colunas (nunca meio
 * cartão sozinho no celular). Margem de baixo igual em todas as páginas; quem leva a um filtro é o próprio StatCard (`href`).
 */
withDefaults(defineProps<{ columns?: 2 | 3 | 4 }>(), { columns: 4 });
</script>

<template>
    <div class="@container mb-6">
        <div
            class="grid grid-cols-1 gap-3 sm:gap-4 @xs:grid-cols-2"
            :class="{
                '@4xl:grid-cols-4 @max-4xl:[&>*:last-child:nth-child(odd)]:col-span-full': columns === 4,
                '@xl:grid-cols-3 @max-xl:[&>*:last-child:nth-child(odd)]:col-span-full': columns === 3,
                '[&>*:last-child:nth-child(odd)]:col-span-full': columns === 2,
            }"
        >
            <slot />
        </div>
    </div>
</template>
