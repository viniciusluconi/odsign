<script setup lang="ts">
/**
 * Cabeçalho das páginas de detalhe do Superadmin (conta, usuário, integração), logo abaixo do link de voltar do
 * SuperadminLayout (`back`): o avatar ou o ícone (slot `avatar`: UiAvatar ou UiIconAvatar em lg), o nome (`title`, 20 px
 * no celular e 24 px no computador) com as pílulas de situação ao lado (slot `badges`), as linhas de dados embaixo (slot
 * padrão), as ações à direita (slot `actions`; no celular, numa linha própria embaixo) e a faixa de baixo, depois de uma
 * linha (slot `footer`: os números da conta, o "Ativa no painel" da integração). Com o `back`, o layout não mostra o
 * título da seção: o nome daqui é o h1 da página (o único), para o leitor de tela e a navegação por títulos.
 */
defineProps<{ title: string }>();
</script>

<template>
    <section class="mb-6 ods-panel">
        <div class="flex flex-col gap-4 p-4 sm:flex-row sm:items-start sm:p-6">
            <div class="flex min-w-0 flex-1 items-start gap-4">
                <slot name="avatar" />
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <h1 class="min-w-0 text-xl font-semibold break-words sm:text-2xl">{{ title }}</h1>
                        <slot name="badges" />
                    </div>
                    <slot />
                </div>
            </div>
            <div v-if="$slots.actions" class="flex shrink-0 flex-wrap items-center gap-2"><slot name="actions" /></div>
        </div>
        <div v-if="$slots.footer" class="border-t border-outline-variant px-4 py-4 sm:px-6"><slot name="footer" /></div>
    </section>
</template>
