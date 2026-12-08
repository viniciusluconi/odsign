<script setup lang="ts">
import UiBackLink from '@/Components/ui/UiBackLink.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import AppLayout from './AppLayout.vue';

/**
 * Páginas de Configurações: título com as ações da página à direita e, opcional, uma linha de explicação embaixo
 * (`description` ou o slot `description`, quando tem link). O conteúdo ocupa a largura toda da coluna, como no Início.
 * `back`: página de detalhe dentro de uma seção (o pagamento, em Plano e cobrança), com o `UiBackLink` acima do título,
 * como nas outras páginas de detalhe.
 */
defineProps<{ title: string; description?: string; back?: { href: string; label: string } }>();
</script>

<template>
    <AppLayout>
        <div class="flex">
            <section class="min-w-0 flex-1 ods-page">
                <UiBackLink v-if="back" :href="back.href" :label="back.label" />
                <UiPageHeader :title="title" :description="description">
                    <template v-if="$slots.description" #description><slot name="description" /></template>
                    <template v-if="$slots.actions" #default><slot name="actions" /></template>
                </UiPageHeader>
                <slot />
            </section>
        </div>
    </AppLayout>
</template>
