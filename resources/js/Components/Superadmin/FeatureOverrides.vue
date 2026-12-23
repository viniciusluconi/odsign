<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import UiCard from '@/Components/ui/UiCard.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import { useFeature } from '@/composables/useFeature';
import SaveActions from './SaveActions.vue';
import type { FeatureRow } from './types';

type Choice = 'inherit' | 'on' | 'off';

/**
 * Herdar / Ligar / Desligar para as funcionalidades do app (conta ou usuário): uma linha por funcionalidade, com o valor em
 * vigor e quem decidiu (o ajuste daqui, o da conta, o plano, o padrão da plataforma ou a dependência de outra), com o link
 * para mudar no nível certo. É o próprio cartão (UiCard: `title`, a dica em `description`) com Salvar no rodapé, ativo só
 * com alteração.
 */
const props = defineProps<{ title: string; features: FeatureRow[]; hint: string; context: { scope: 'account' | 'user'; plan: string | null; accountId?: number | null } }>();
const emit = defineEmits<{ save: [values: Record<string, Choice>] }>();
const { has } = useFeature();
const saved = computed<Record<string, Choice>>(() => Object.fromEntries(props.features.map((f) => [f.key, f.override === null ? 'inherit' : f.override ? 'on' : 'off'])));
const values = reactive<Record<string, Choice>>({ ...saved.value });
watch(saved, (now) => Object.assign(values, now));
/** Só o que mudou aqui vai no pedido: o que outra pessoa ajustou enquanto a página estava aberta continua valendo. */
const changed = computed(() => props.features.filter((f) => values[f.key] !== saved.value[f.key]));
const dirty = computed(() => !!changed.value.length);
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
    <UiCard :title="title" :description="hint">
        <ul class="grid grid-cols-1 gap-x-8 md:grid-cols-2">
            <li v-for="f in features" :key="f.key" class="flex min-h-14 items-center justify-between gap-3 border-b border-outline-variant py-2.5">
                <div class="min-w-0">
                    <p class="text-sm font-medium">{{ f.name }}</p>
                    <p class="text-xs">
                        <span :class="f.effective ? 'text-success-600' : 'text-on-surface-variant'">{{ f.effective ? 'Ligada' : 'Desligada' }}</span>
                        <span class="text-on-surface-variant"> · {{ why(f).text }}</span>
                        <template v-if="why(f).href">
                            · <Link :href="why(f).href!" class="text-accent-600 hover:underline">{{ why(f).link }}</Link>
                        </template>
                    </p>
                </div>
                <div class="w-32 shrink-0"><UiSelect v-model="values[f.key]" size="sm" :aria-label="f.name" :options="OPTIONS" /></div>
            </li>
        </ul>
        <template #footer><SaveActions :dirty="dirty" label="Salvar funcionalidades" @save="emit('save', Object.fromEntries(changed.map((f) => [f.key, values[f.key]])))" /></template>
    </UiCard>
</template>
