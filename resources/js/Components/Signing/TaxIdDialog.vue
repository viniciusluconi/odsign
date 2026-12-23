<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { CircleCheck, Dialpad, Keyboard } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { signingHttp } from '@/lib/signing';
import { cnpjWithLetters, maskTaxId, taxIdChars, taxIdError, taxIdKind, taxIdValid, type TaxIdKind } from '@/lib/taxId';

/**
 * CPF ou CNPJ antes de assinar (quando o remetente pediu): um campo só, grande, com o teclado de números do celular e
 * a pontuação posta sozinha enquanto a pessoa digita. Com 12 números ou mais vira CNPJ; o CNPJ com letras (emitido
 * desde julho de 2026) pode ser colado e tem um botão para o teclado com letras. A testemunha informa só o CPF. Confere os
 * dígitos na hora e no servidor.
 */
type TaxId = { value: string | null; kind: TaxIdKind | null };
const props = defineProps<{ token: string; sender: string; witness?: boolean }>();
const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [value: TaxId] }>();

const typed = ref('');
const letters = ref(false);
const serverError = ref<string | null>(null);
const saving = ref(false);
const input = ref<HTMLInputElement | null>(null);

watch(open, (v) => {
    if (!v) return;
    typed.value = '';
    letters.value = false;
    serverError.value = null;
    void nextTick(() => input.value?.focus());
});

const chars = computed(() => taxIdChars(typed.value, letters.value));
const kind = computed(() => taxIdKind(chars.value));
const valid = computed(() => taxIdValid(chars.value));
/** O que o campo diz enquanto a pessoa digita: as letras são só do CNPJ, a não ser que os números já formem um CPF. */
const isCnpj = computed(() => chars.value.length > 11 || (letters.value && !valid.value));
const feedback = computed(() => {
    if (serverError.value) return { tone: 'error', text: serverError.value };
    const err = taxIdError(chars.value);
    if (err && (!isCnpj.value || kind.value === 'cnpj')) return { tone: 'error', text: err };
    if (valid.value) return { tone: 'ok', text: kind.value === 'cnpj' ? 'CNPJ conferido' : 'CPF conferido' };
    const left = (isCnpj.value ? 14 : 11) - chars.value.length;
    return { tone: 'hint', text: chars.value.length ? `Faltam ${left} ${isCnpj.value ? (left === 1 ? 'caractere' : 'caracteres') : left === 1 ? 'número' : 'números'}` : 'Os pontos e o traço aparecem sozinhos' };
});

function onInput(e: Event) {
    const el = e.target as HTMLInputElement;
    const pasted = props.witness ? null : cnpjWithLetters(el.value);
    if (pasted) letters.value = true;
    const masked = props.witness ? maskTaxId(taxIdChars(el.value).slice(0, 11)) : maskTaxId(pasted ?? el.value, letters.value);
    typed.value = masked;
    // O valor mascarado volta para o campo na hora (com o cursor no fim), sem esperar o próximo ciclo do Vue.
    el.value = masked;
    serverError.value = null;
}

function toggleLetters() {
    letters.value = !letters.value;
    typed.value = maskTaxId(typed.value, letters.value);
    void nextTick(() => input.value?.focus());
}

async function submit() {
    if (!valid.value || saving.value) return;
    saving.value = true;
    serverError.value = null;
    try {
        emit('saved', await signingHttp<TaxId>(route('signing.tax-id', props.token), 'POST', { tax_id: chars.value }));
        open.value = false;
    } catch (e) {
        serverError.value = (e as Error).message || 'Não foi possível conferir o número. Tente de novo.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <UiModal v-model:open="open" title="Digite seu CPF" size="sm">
        <form @submit.prevent="submit">
            <p class="text-sm text-on-surface-variant">{{ sender }} pede o seu CPF para confirmar a assinatura.{{ witness ? '' : ' Se você assina por uma empresa, digite o CNPJ.' }}</p>
            <label for="sign-tax-id" class="ods-label mt-4">{{ isCnpj ? 'CNPJ' : 'CPF' }}</label>
            <div class="relative">
                <input
                    id="sign-tax-id"
                    ref="input"
                    :value="typed"
                    type="text"
                    :inputmode="letters ? 'text' : 'numeric'"
                    :autocapitalize="letters ? 'characters' : 'off'"
                    autocomplete="off"
                    autocorrect="off"
                    spellcheck="false"
                    enterkeyhint="done"
                    :placeholder="isCnpj ? '00.000.000/0000-00' : '000.000.000-00'"
                    :aria-invalid="feedback.tone === 'error'"
                    aria-describedby="sign-tax-id-help"
                    class="h-14 w-full rounded-md border bg-surface px-12 text-center text-2xl text-on-surface tabular-nums placeholder:text-on-surface-variant"
                    :class="feedback.tone === 'error' ? 'border-danger-600' : valid ? 'border-success-600' : 'border-outline'"
                    @input="onInput"
                />
                <CircleCheck v-if="valid && !serverError" :size="24" class="absolute top-1/2 right-4 -translate-y-1/2 text-success-600" aria-hidden="true" />
            </div>
            <p id="sign-tax-id-help" class="mt-2 text-sm" :class="feedback.tone === 'error' ? 'text-danger-600' : feedback.tone === 'ok' ? 'text-success-600' : 'text-on-surface-variant'" :role="feedback.tone === 'error' ? 'alert' : undefined">{{ feedback.text }}</p>
            <UiButton v-if="!witness" variant="link" class="mt-3 text-left" @click="toggleLetters">
                <template v-if="letters"><Dialpad :size="18" />Voltar ao teclado de números</template>
                <template v-else><Keyboard :size="18" />O CNPJ tem letras? Usar o teclado com letras</template>
            </UiButton>
            <p class="mt-4 text-xs text-on-surface-variant">O número fica registrado na trilha de assinaturas do documento.</p>
        </form>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiTooltip :text="valid ? null : `Digite o ${isCnpj ? 'CNPJ' : 'CPF'} completo para continuar.`">
                <UiButton variant="primary" class="max-sm:w-full" :disabled="!valid" :loading="saving" @click="submit">Continuar</UiButton>
            </UiTooltip>
        </template>
    </UiModal>
</template>
