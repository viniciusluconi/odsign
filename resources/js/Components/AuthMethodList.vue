<script setup lang="ts">
import { computed, type Component } from 'vue';

/**
 * Formas de autenticação de um destinatário em lista, em duas colunas: **Autenticação padrão** (link, assinatura na
 * tela e os códigos por e-mail, SMS e WhatsApp) e **Autenticação avançada** (documento pessoal e selfie). Várias
 * por pessoa desde 28/11/2026: caixas de seleção, e quem usa o componente aplica as regras da combinação (`toggle`).
 * Quem usa tira da lista a opção indisponível; a fora do plano vem desativada, com o plano no rótulo (o ⓘ do título explica).
 */
type Option = { value: string; label: string; icon?: Component; disabled?: boolean };
const props = defineProps<{ options: Option[]; selected: string[]; name: string; labelledby: string }>();
const emit = defineEmits<{ toggle: [value: string, on: boolean] }>();

const ADVANCED = ['document', 'selfie'];
const groups = computed(() => [
    { key: 'standard', title: 'Autenticação padrão', items: props.options.filter((o) => !ADVANCED.includes(o.value)) },
    { key: 'advanced', title: 'Autenticação avançada', items: props.options.filter((o) => ADVANCED.includes(o.value)) },
].filter((g) => g.items.length));
</script>

<template>
    <div role="group" :aria-labelledby="labelledby" class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
        <div v-for="g in groups" :key="g.key" class="min-w-0" role="group" :aria-labelledby="`${name}-${g.key}`">
            <p :id="`${name}-${g.key}`" class="mb-2 text-sm font-medium text-on-surface">{{ g.title }}</p>
            <!-- No toque, 44 px de uma linha à outra: cada opção com a área inteira dela. -->
            <ul class="space-y-3 pointer-coarse:space-y-6">
                <li v-for="o in g.items" :key="o.value">
                    <label class="ods-choice" :class="{ 'text-on-surface-variant': o.disabled }">
                        <input
                            type="checkbox"
                            :name="name"
                            :value="o.value"
                            :checked="selected.includes(o.value)"
                            :disabled="o.disabled"
                            class="ods-checkbox-input"
                            @change="emit('toggle', o.value, ($event.target as HTMLInputElement).checked)"
                        />
                        <span class="flex min-w-0 gap-2"><component :is="o.icon" v-if="o.icon" :size="20" class="shrink-0" :class="o.disabled ? 'text-on-surface-variant/60' : 'text-on-surface-variant'" aria-hidden="true" /><span class="min-w-0">{{ o.label }}</span></span>
                    </label>
                </li>
            </ul>
        </div>
    </div>
</template>
