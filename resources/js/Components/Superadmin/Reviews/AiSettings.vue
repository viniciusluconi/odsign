<script setup lang="ts">
import { useForm, Link } from '@inertiajs/vue3';
import UiButton from '@/Components/ui/UiButton.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiCard from '@/Components/ui/UiCard.vue';

type Area = 'reviews' | 'support';
type Choice = { connection: string; model: string };
const props = defineProps<{ settings: Record<Area, Choice>; catalog: Record<'openai' | 'anthropic', Record<string, string>> }>();
const form = useForm({ reviews: { ...props.settings.reviews }, support: { ...props.settings.support } });
const sections: { key: Area; name: string }[] = [{ key: 'reviews', name: 'Revisões de IA' }, { key: 'support', name: 'Assistente de IA (WhatsApp e chat)' }];
const api = [{ value: 'openai_api', label: 'OpenAI · API' }, { value: 'anthropic_api', label: 'Anthropic · API' }];
const reviews = [...api, { value: 'codex', label: 'ChatGPT · assinatura Codex' }, { value: 'claude', label: 'Anthropic · assinatura Claude Code' }];
const models = (key: Area) => Object.entries(props.catalog[['openai_api', 'codex'].includes(form[key].connection) ? 'openai' : 'anthropic']).map(([value, label]) => ({ value, label }));
function select(key: Area, connection: string | number | boolean | null | undefined) {
    form[key].connection = String(connection);
    const list = models(key);
    if (!list.some(m => m.value === form[key].model)) form[key].model = list[0].value;
}
</script>

<template>
    <form class="space-y-4" @submit.prevent="form.put(route('superadmin.reviews.settings'), { preserveScroll: true })">
        <UiCard v-for="section in sections" :key="section.key" :title="section.name">
            <div class="grid gap-4 sm:grid-cols-2">
                <UiSelect :model-value="form[section.key].connection" label="Provedor e conexão" :options="section.key === 'reviews' ? reviews : api" :error="form.errors[`${section.key}.connection`]" @update:model-value="select(section.key, $event)" />
                <UiSelect v-model="form[section.key].model" label="Modelo" :options="models(section.key)" :error="form.errors[`${section.key}.model`]" />
            </div>
            <p class="mt-3 text-sm text-ink-700">{{ section.key === 'reviews' ? 'A seleção vale para novas revisões. Com Codex, cada pessoa usa a assinatura que conectou.' : 'O atendimento aos clientes usa a chave de API da plataforma.' }}</p>
            <Link v-if="section.key === 'reviews' && form.reviews.connection === 'codex'" class="text-sm text-accent-600 underline" :href="route('superadmin.integrations.index', { tab: 'openai' })">Conectar minha assinatura Codex</Link>
        </UiCard>
        <UiButton type="submit" :loading="form.processing">Salvar configurações</UiButton>
    </form>
</template>
