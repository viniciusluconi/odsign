<script setup lang="ts">
import UiBackLink from '@/Components/ui/UiBackLink.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import AppLayout from './AppLayout.vue';

/**
 * Páginas de Configurações: título com as ações da página à direita e, opcional, uma linha de explicação embaixo
 * (`description` ou o slot `description`, quando tem link). `width` alinha a linha do título (e suas ações) à largura do
 * conteúdo da página. `back`: página de detalhe dentro de uma seção (o pagamento, em Plano e cobrança), com o
 * `UiBackLink` acima do título, como nas outras páginas de detalhe.
 */
defineProps<{ title: string; width?: string; description?: string; back?: { href: string; label: string } }>();
</script>

<template>
    <AppLayout>
        <div class="flex">
            <section class="min-w-0 flex-1 ods-page">
                <div class="mb-6" :class="width">
                    <UiBackLink v-if="back" :href="back.href" :label="back.label" />
                    <UiPageHeader :title="title"><slot name="actions" /></UiPageHeader>
                    <p v-if="description || $slots.description" class="mt-2 max-w-3xl text-sm text-ink-700">
                        <slot name="description">{{ description }}</slot>
                    </p>
                </div>
                <slot />
            </section>
        </div>
    </AppLayout>
</template>
