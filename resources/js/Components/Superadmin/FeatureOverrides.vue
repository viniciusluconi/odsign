<script setup lang="ts">
import { computed, reactive } from 'vue';
import { Link } from '@inertiajs/vue3';
import UiButton from '@/Components/ui/UiButton.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import { useFeature } from '@/composables/useFeature';
import type { FeatureRow } from './types';

type Choice = 'inherit' | 'on' | 'off';

/**
 * Herdar / Ligar / Desligar para as funcionalidades do app (conta ou usuário): uma linha por funcionalidade, com o valor em
 * vigor e quem decidiu (o ajuste daqui, o da conta, o plano, o padrão da plataforma ou a dependência de outra), com o link
 * para mudar no nível certo, e Salvar à direita, ativo só com alteração.
 */
const props = defineProps<{ features: FeatureRow[]; hint: string; context: { scope: 'account' | 'user'; plan: string | null; accountId?: number | null } }>();
const emit = defineEmits<{ save: [values: Record<string, Choice>] }>();
const { has } = useFeature();
const saved = computed<Record<string, Choice>>(() => Object.fromEntries(props.features.map((f) => [f.key, f.override === null ? 'inherit' : f.override ? 'on' : 'off'])));
const values = reactive<Record<string, Choice>>({ ...saved.value });
const dirty = computed(() => props.features.some((f) => values[f.key] !== saved.value[f.key]));
const OPTIONS = [
    { value: 'inherit', label: 'Herdar' },
    { value: 'on', label: 'Ligar' },
    { value: 'off', label: 'Desligar' },
];
const nameOf = (key: string | null) => props.features.find((f) => f.key === key)?.name ?? key ?? '';
/** Quem decidiu o valor e onde mudar (link só com o módulo que muda aquele nível). */
function why(f: FeatureRow): { text: string; href?: string; link?: string } {
    switch (f.level) {
        case 'user':
            return { text: 'ajuste desta pessoa' };
        case 'account':
            return props.context.scope === 'account'
                ? { text: 'ajuste desta conta' }
                : { text: 'ajuste da conta', ...(props.context.accountId && has('superadmin.accounts') ? { href: route('superadmin.accounts.show', { account: props.context.accountId, tab: 'features' }), link: 'mudar na conta' } : {}) };
        case 'plan':
            return { text: `pelo plano ${props.context.plan ?? ''}`.trim(), ...(has('superadmin.plans') ? { href: route('superadmin.plans.index'), link: 'mudar em Planos' } : {}) };
        case 'requires':
            return { text: `depende de ${nameOf(f.requires)}, desligada` };
        default:
            return { text: f.base ? 'padrão da plataforma (em todos os planos)' : 'padrão da plataforma', href: route('superadmin.features.index'), link: 'ver em Funcionalidades' };
    }
}
</script>

<template>
    <p class="text-sm text-ink-700">{{ hint }}</p>
    <ul class="mt-2 grid grid-cols-1 gap-x-8 md:grid-cols-2">
        <li v-for="f in features" :key="f.key" class="flex min-h-[60px] items-center justify-between gap-3 border-b border-linha-tabela py-2.5">
            <div class="min-w-0">
                <p class="text-sm font-medium">{{ f.name }}</p>
                <p class="text-xs">
                    <span :class="f.effective ? 'text-success-600' : 'text-ink-500'">{{ f.effective ? 'Ligada' : 'Desligada' }}</span>
                    <span class="text-ink-700"> · {{ why(f).text }}</span>
                    <template v-if="why(f).href">
                        · <Link :href="why(f).href!" class="text-accent-600 hover:underline">{{ why(f).link }}</Link>
                    </template>
                </p>
            </div>
            <div class="w-32 shrink-0"><UiSelect v-model="values[f.key]" size="sm" :aria-label="f.name" :options="OPTIONS" /></div>
        </li>
    </ul>
    <div class="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end sm:gap-3">
        <span v-if="dirty" class="text-sm text-ink-700">Há alterações não salvas.</span>
        <UiButton variant="primary" class="max-sm:w-full" :disabled="!dirty" @click="emit('save', { ...values })">Salvar funcionalidades</UiButton>
    </div>
</template>
