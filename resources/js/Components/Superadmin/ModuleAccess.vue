<script lang="ts">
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

/** O terminal do root fica fora de todo perfil pronto, também do Acesso total: liga-se à parte, com o perfil continuando o mesmo. */
export const APART = 'superadmin.cli';
/** O perfil pronto dos módulos ligados; nenhum: a pessoa tem um acesso só dela. */
export function presetOf(presets: AccessPreset[], enabled: string[]): AccessPreset | undefined {
    const own = enabled.filter((key) => key !== APART);
    return presets.find((p) => p.modules.length === own.length && p.modules.every((key) => own.includes(key)));
}
</script>

<script setup lang="ts">
import { computed } from 'vue';
import { Check } from '@/icons';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTogglePill from '@/Components/ui/UiTogglePill.vue';

/**
 * Perfil de acesso de um membro da equipe Superadmin (Permissões e Adicionar à equipe): os perfis prontos em chips
 * (UiTogglePill; qualquer ajuste vira "Personalizado", o chip escolhido no lugar deles) e a chave de cada módulo. `modelValue` é o mapa
 * módulo → ligado; `locked` desabilita a chave de um módulo (ninguém tira o próprio acesso à Equipe).
 */
const props = defineProps<{ modules: TeamModule[]; presets: AccessPreset[]; locked?: string | null; idPrefix: string }>();
const model = defineModel<Record<string, boolean>>({ required: true });
const enabled = computed(() => props.modules.filter((m) => model.value[m.key]).map((m) => m.key));
const current = computed(() => presetOf(props.presets, enabled.value)?.label ?? 'Personalizado');
function apply(p: AccessPreset) {
    model.value = Object.fromEntries(props.modules.map((m) => [m.key, p.modules.includes(m.key) || (m.key === props.locked && !!model.value[m.key])]));
}
const set = (key: string, on: boolean) => (model.value = { ...model.value, [key]: on });
</script>

<template>
    <div class="space-y-6">
        <section :aria-labelledby="`${idPrefix}-preset`">
            <h3 :id="`${idPrefix}-preset`" class="ods-label">Perfil de acesso</h3>
            <div class="flex flex-wrap gap-2" role="group" :aria-labelledby="`${idPrefix}-preset`">
                <UiTogglePill v-for="p in presets" :key="p.key" :pressed="current === p.label" @click="apply(p)">{{ p.label }}</UiTogglePill>
                <!-- Não é botão: diz que os módulos escolhidos não batem com nenhum perfil pronto. -->
                <span v-if="enabled.length && current === 'Personalizado'" class="ods-chip pointer-events-none" data-selected="true"><Check :size="18" aria-hidden="true" />Personalizado</span>
            </div>
        </section>
        <section :aria-labelledby="`${idPrefix}-modules`">
            <h3 :id="`${idPrefix}-modules`" class="ods-label">Módulos</h3>
            <ul class="ods-panel divide-y divide-outline-variant">
                <li v-for="mod in modules" :key="mod.key" class="ods-list-item">
                    <div class="ods-list-text">
                        <p>{{ mod.name }}</p>
                        <p class="ods-list-detail">{{ mod.description }}</p>
                    </div>
                    <UiSwitch :model-value="!!model[mod.key]" :disabled="mod.key === locked" :aria-label="mod.name" @update:model-value="(v) => set(mod.key, !!v)" />
                </li>
            </ul>
            <p class="ods-help mt-2">Hoje, Funcionalidades e Atividades ficam sempre disponíveis para a equipe.</p>
        </section>
    </div>
</template>
