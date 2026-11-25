<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import UiButton from '@/Components/ui/UiButton.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiCard from '@/Components/ui/UiCard.vue';

type Area = 'reviews' | 'support';
type Provider = 'openai' | 'anthropic';
type Choice = { connection: string; model: string; effort?: string };
const props = defineProps<{ settings: Record<Area, Choice>; catalog: Record<Provider, Record<string, string>>; efforts: Record<Provider, Record<string, string>> }>();
// O esforço só se escolhe nas revisões; o atendimento usa o da integração.
const form = useForm({ reviews: { effort: 'high', ...props.settings.reviews }, support: { connection: props.settings.support.connection, model: props.settings.support.model } });
const sections: { key: Area; name: string }[] = [{ key: 'reviews', name: 'Revisões de IA' }, { key: 'support', name: 'Assistente de IA (WhatsApp e chat)' }];
const api = [{ value: 'openai_api', label: 'OpenAI · API' }, { value: 'anthropic_api', label: 'Anthropic · API' }];
const reviews = [...api, { value: 'codex', label: 'ChatGPT · assinatura Codex' }, { value: 'claude', label: 'Anthropic · assinatura Claude Code' }];
const provider = (key: Area): Provider => (['openai_api', 'codex'].includes(form[key].connection) ? 'openai' : 'anthropic');
const options = (list: Record<string, string>) => Object.entries(list).map(([value, label]) => ({ value, label }));
const models = (key: Area) => options(props.catalog[provider(key)]);
const efforts = () => options(props.efforts[provider('reviews')]);
function select(key: Area, connection: string | number | boolean | null | undefined) {
    form[key].connection = String(connection);
    const list = models(key);
    if (!list.some(m => m.value === form[key].model)) form[key].model = list[0].value;
    if (key === 'reviews' && !(form.reviews.effort in props.efforts[provider('reviews')])) form.reviews.effort = 'high';
}
</script>

<template>
    <form class="space-y-4" @submit.prevent="form.put(route('superadmin.reviews.settings'), { preserveScroll: true })">
        <UiCard v-for="section in sections" :key="section.key" :title="section.name">
            <div class="grid gap-4 sm:grid-cols-2" :class="section.key === 'reviews' && 'lg:grid-cols-3'">
                <UiSelect :model-value="form[section.key].connection" label="Provedor e conexão" :options="section.key === 'reviews' ? reviews : api" :error="form.errors[`${section.key}.connection`]" @update:model-value="select(section.key, $event)" />
                <UiSelect v-model="form[section.key].model" label="Modelo" :options="models(section.key)" :error="form.errors[`${section.key}.model`]" />
                <UiSelect v-if="section.key === 'reviews'" v-model="form.reviews.effort" label="Inteligência (esforço)" :options="efforts()" :error="form.errors['reviews.effort']" help="Mais esforço revisa com mais cuidado, mas demora e gasta mais." />
            </div>
            <p class="mt-3 text-sm text-ink-700">{{ section.key === 'reviews' ? 'A seleção vale para novas revisões e para o commit, o push e os textos da versão. Com Codex, cada pessoa usa a assinatura que conectou.' : 'O atendimento aos clientes usa a chave de API da plataforma.' }}</p>
            <UiButton v-if="section.key === 'reviews' && form.reviews.connection === 'codex'" variant="link" class="mt-2" :href="route('superadmin.integrations.index', { tab: 'openai' })">Conectar minha assinatura Codex</UiButton>
        </UiCard>
        <!-- A ação da aba: um Salvar para as duas áreas, à direita, como o rodapé dos cartões (no celular, na largura toda). -->
        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end sm:gap-3">
            <span v-if="form.isDirty" class="text-center text-sm text-ink-700">Há alterações não salvas.</span>
            <UiButton type="submit" variant="primary" class="max-sm:w-full" :loading="form.processing" :disabled="!form.isDirty">Salvar configurações</UiButton>
        </div>
    </form>
</template>
