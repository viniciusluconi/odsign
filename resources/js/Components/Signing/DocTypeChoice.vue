<script setup lang="ts">
/**
 * Qual documento a pessoa vai fotografar ou segurar (documento pessoal e selfie com documento): opções de 48 px na
 * largura toda, a escolhida no contêiner do primary com a borda primary. `name` dá o nome do grupo e o começo do id de cada opção.
 */
defineProps<{ types: Record<string, string>; legend: string; name: string }>();
const model = defineModel<string>({ required: true });
</script>

<template>
    <fieldset>
        <legend class="ods-label">{{ legend }}</legend>
        <div class="grid gap-2">
            <label
                v-for="(label, key) in types"
                :key="key"
                :for="`${name}-${key}`"
                class="flex min-h-12 items-center gap-3 rounded-lg border px-4 py-2.5 text-sm transition-colors"
                :class="model === key ? 'border-primary bg-primary-container' : 'border-outline-control hover:border-outline'"
            >
                <input :id="`${name}-${key}`" v-model="model" type="radio" :name="name" :value="key" class="h-4 w-4 shrink-0 accent-accent-600" />
                <span>{{ label }}</span>
            </label>
        </div>
    </fieldset>
</template>
