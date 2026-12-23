<script setup lang="ts">
import { computed, reactive } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Lock } from '@/icons';
import UiInput from '@/Components/ui/UiInput.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import { cardBrand, cvvLength, expiryValid, luhn, maskCardNumber, maskCep, maskExpiry } from '@/lib/card';
import { http, HttpError } from '@/lib/http';
import { normalizePhone, phoneFieldValue } from '@/lib/phone';
import { maskTaxId, taxIdValid } from '@/lib/taxId';

/**
 * O cartão guardado para as faturas do uso: os dados vão ao Asaas, que devolve um código, e saem da memória da página assim que são
 * enviados. Quem mostra a janela chama `save()`: devolve o erro para mostrar, ou null quando o cartão foi guardado.
 */
const props = defineProps<{ document: string | null; needsDocument: boolean; phone: string | null }>();
const appName = usePage().props.app.name;
const form = reactive({
    card_number: '',
    card_expiry: '',
    card_cvv: '',
    card_name: '',
    holder_document: props.needsDocument ? '' : maskTaxId(props.document, true),
    holder_postal_code: '',
    holder_address_number: '',
    holder_phone: phoneFieldValue(props.phone),
});
const errors = reactive<Record<string, string>>({});
const brand = computed(() => cardBrand(form.card_number));

function clientErrors(): Record<string, string> {
    const e: Record<string, string> = {};
    if (!luhn(form.card_number)) e.card_number = 'Confira o número do cartão.';
    if (!expiryValid(form.card_expiry)) e.card_expiry = 'Validade inválida ou vencida (use MM/AA).';
    if (form.card_cvv.length !== cvvLength(brand.value)) e.card_cvv = `O código de segurança tem ${cvvLength(brand.value)} dígitos.`;
    if (form.card_name.trim().length < 3) e.card_name = 'Informe o nome como está no cartão.';
    if (!taxIdValid(form.holder_document)) e.holder_document = 'Informe um CPF ou CNPJ válido.';
    if (form.holder_postal_code.replace(/\D/g, '').length !== 8) e.holder_postal_code = 'Informe um CEP válido (8 dígitos).';
    if (!form.holder_address_number.trim()) e.holder_address_number = 'Informe o número.';
    if (!normalizePhone(form.holder_phone)) e.holder_phone = 'Informe um celular válido com DDD.';
    return e;
}
async function save(): Promise<{ message: string; field: boolean } | null> {
    Object.keys(errors).forEach((k) => delete errors[k]);
    Object.assign(errors, clientErrors());
    if (Object.keys(errors).length) return { message: 'Revise os campos destacados.', field: true };
    try {
        // Conta sem CPF ou CNPJ: vale o do titular, que é quem paga.
        await http(route('settings.plan.card'), 'POST', { ...form, ...(props.needsDocument ? { document: form.holder_document } : {}) });
        Object.assign(form, { card_number: '', card_expiry: '', card_cvv: '' });
        return null;
    } catch (e) {
        form.card_cvv = '';
        if (!(e instanceof HttpError)) return { message: 'Não foi possível guardar o cartão agora. Tente de novo.', field: false };
        for (const [key, list] of Object.entries(e.errors)) errors[key === 'document' ? 'holder_document' : key] = list[0];
        const field = Object.keys(errors).length > 0;
        return { message: field ? 'Revise os campos destacados.' : e.message, field };
    }
}
defineExpose({ save });
</script>

<template>
    <div class="space-y-6">
        <UiInput
            :model-value="form.card_number"
            label="Número do cartão de crédito"
            required
            inputmode="numeric"
            autocomplete="cc-number"
            placeholder="0000 0000 0000 0000"
            :error="errors.card_number"
            @update:model-value="(v) => (form.card_number = maskCardNumber(String(v ?? '')))"
        />
        <div class="grid grid-cols-2 gap-x-4 gap-y-6">
            <UiInput
                :model-value="form.card_expiry"
                label="Validade"
                required
                inputmode="numeric"
                autocomplete="cc-exp"
                placeholder="MM/AA"
                :error="errors.card_expiry"
                @update:model-value="(v) => (form.card_expiry = maskExpiry(String(v ?? ''), form.card_expiry))"
            />
            <UiInput
                :model-value="form.card_cvv"
                label="CVV"
                required
                inputmode="numeric"
                autocomplete="cc-csc"
                :placeholder="brand === 'amex' ? '0000' : '000'"
                :error="errors.card_cvv"
                @update:model-value="(v) => (form.card_cvv = String(v ?? '').replace(/\D/g, '').slice(0, 4))"
            />
        </div>
        <UiInput v-model="form.card_name" label="Nome impresso no cartão" required autocomplete="cc-name" :error="errors.card_name" />
        <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
            <UiInput
                :model-value="form.holder_document"
                label="CPF ou CNPJ do titular"
                required
                autocomplete="off"
                placeholder="000.000.000-00"
                :error="errors.holder_document"
                @update:model-value="(v) => (form.holder_document = maskTaxId(String(v ?? ''), true))"
            />
            <UiPhoneInput v-model="form.holder_phone" label="Celular" required autocomplete="tel-national" :error="errors.holder_phone" />
            <UiInput
                :model-value="form.holder_postal_code"
                label="CEP"
                required
                inputmode="numeric"
                autocomplete="postal-code"
                placeholder="00000-000"
                :error="errors.holder_postal_code"
                @update:model-value="(v) => (form.holder_postal_code = maskCep(String(v ?? '')))"
            />
            <UiInput v-model="form.holder_address_number" label="Número do endereço" required maxlength="10" :error="errors.holder_address_number" />
        </div>
        <p class="flex gap-2 text-xs text-on-surface-variant">
            <Lock :size="16" class="shrink-0 text-accent-600" />
            <span>O Asaas processa o pagamento e guarda o cartão. O {{ appName }} não guarda o número nem o código de segurança: só a bandeira, os 4 últimos dígitos e a autorização do Asaas para cobrar as próximas faturas.</span>
        </p>
    </div>
</template>
