<script lang="ts">
import { router } from '@inertiajs/vue3';

export type PreviewStep = 'email' | 'details' | 'code' | 'home' | 'phone' | 'phone-code' | 'existing';
const href = (step: PreviewStep, extra: Record<string, string | number> = {}) => route('superadmin.settings.signup.preview', { etapa: step, ...extra });
/** Os botões das telas levam à etapa seguinte, como para quem se cadastra: nada é enviado nem gravado. */
export const showStep = (step: PreviewStep, extra?: Record<string, string | number>) => router.visit(href(step, extra));
</script>

<script setup lang="ts">
import { onMounted, useTemplateRef } from 'vue';
import { Link } from '@inertiajs/vue3';

/**
 * Faixa da pré-visualização do cadastro (Superadmin › Configurações gerais › Cadastro público), com dados de exemplo: as três
 * etapas e a proposta de 25/12/2026 para o celular, que deixa de travar o primeiro acesso e vira um convite no Início.
 */
defineProps<{ step: PreviewStep }>();
const steps: { key: PreviewStep; label: string }[] = [
    { key: 'email', label: '1. E-mail' },
    { key: 'details', label: '2. Dados' },
    { key: 'code', label: '3. Código' },
    { key: 'home', label: '4. Início' },
    { key: 'phone', label: 'Celular (opcional)' },
    { key: 'phone-code', label: 'Código do celular' },
    { key: 'existing', label: 'E-mail já cadastrado' },
];
// No celular as etapas rolam de lado: a atual começa à vista.
const bar = useTemplateRef<HTMLElement>('bar');
onMounted(() => bar.value?.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'center' }));
</script>

<template>
    <nav ref="bar" class="ods-preview-bar" aria-label="Pré-visualização do cadastro">
        <span class="font-medium">Proposta do cadastro · nada é enviado</span>
        <span class="ods-preview-steps">
            <Link v-for="s in steps" :key="s.key" :href="href(s.key)" class="ods-preview-step" :aria-current="s.key === step ? 'page' : undefined">{{ s.label }}</Link>
            <Link :href="route('superadmin.settings.general')" class="ods-preview-step">Sair da prévia</Link>
        </span>
    </nav>
</template>
