<script setup lang="ts">
import { computed } from 'vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTogglePill from '@/Components/ui/UiTogglePill.vue';

export interface TeamModule {
    key: string;
    name: string;
    description: string;
}
export interface AccessPreset {
    key: string;
    label: string;
    modules: string[];
}

/**
 * Perfil de acesso de um membro da equipe Superadmin (Permissões e Adicionar à equipe): os perfis prontos em pílulas
 * (UiTogglePill, o escolhido em Névoa; qualquer ajuste vira "Personalizado", com a borda tracejada) e a chave de cada módulo. `modelValue` é o mapa
 * módulo → ligado; `locked` desabilita a chave de um módulo (ninguém tira o próprio acesso à Equipe).
 */
const props = defineProps<{ modules: TeamModule[]; presets: AccessPreset[]; locked?: string | null; idPrefix: string }>();
const model = defineModel<Record<string, boolean>>({ required: true });
const enabled = computed(() => props.modules.filter((m) => model.value[m.key]).map((m) => m.key));
const current = computed(() => props.presets.find((p) => p.modules.length === enabled.value.length && p.modules.every((m) => enabled.value.includes(m)))?.label ?? 'Personalizado');
function apply(p: AccessPreset) {
    model.value = Object.fromEntries(props.modules.map((m) => [m.key, p.modules.includes(m.key) || (m.key === props.locked && !!model.value[m.key])]));
}
const set = (key: string, on: boolean) => (model.value = { ...model.value, [key]: on });
</script>

<template>
    <div class="space-y-6">
        <section :aria-labelledby="`${idPrefix}-preset`">
            <h3 :id="`${idPrefix}-preset`" class="mb-2 font-sans text-sm font-medium">Perfil de acesso</h3>
            <div class="flex flex-wrap gap-2" role="group" :aria-labelledby="`${idPrefix}-preset`">
                <UiTogglePill v-for="p in presets" :key="p.key" :pressed="current === p.label" @click="apply(p)">{{ p.label }}</UiTogglePill>
                <!-- Não é botão: diz que os módulos escolhidos não batem com nenhum perfil pronto. -->
                <span v-if="current === 'Personalizado'" class="inline-flex h-8 items-center rounded-full border border-dashed border-accent-600 bg-accent-100 px-3 text-sm font-medium text-accent-600">Personalizado</span>
            </div>
        </section>
        <section :aria-labelledby="`${idPrefix}-modules`">
            <h3 :id="`${idPrefix}-modules`" class="mb-2 font-sans text-sm font-medium">Módulos</h3>
            <ul class="divide-y divide-outline-variant rounded-lg border border-outline-variant">
                <li v-for="mod in modules" :key="mod.key" class="flex items-center justify-between gap-3 px-4 py-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium">{{ mod.name }}</p>
                        <p class="text-xs text-on-surface-variant">{{ mod.description }}</p>
                    </div>
                    <UiSwitch :model-value="!!model[mod.key]" :disabled="mod.key === locked" :aria-label="mod.name" @update:model-value="(v) => set(mod.key, !!v)" />
                </li>
            </ul>
            <p class="ods-help mt-2">Painel, Funcionalidades e Log de atividades ficam sempre disponíveis para a equipe.</p>
        </section>
    </div>
</template>
