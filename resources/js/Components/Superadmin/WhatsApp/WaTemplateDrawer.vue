<script setup lang="ts">
import { computed, nextTick, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { KeyRound, Link2, MessageSquareText, Plus } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiChip from '@/Components/ui/UiChip.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import WaPreview from './WaPreview.vue';
import type { WaCategory, WaPreviewData, WaTemplate, WaVariable } from './types';

/**
 * Criar, duplicar ou editar um modelo. No texto as variáveis aparecem com nome ({{nome}}); ao enviar para a Meta
 * viram {{1}}, {{2}}... e o app lembra qual informação vai em cada uma. Utilidade aceita cabeçalho
 * de texto, rodapé e um botão com o link pessoal de assinatura.
 */
const props = defineProps<{
    mode: 'create' | 'edit' | 'duplicate';
    source: WaTemplate | null;
    variables: WaVariable[];
    languages: { value: string; label: string }[];
    linkBase: string;
    appName: string;
}>();
const open = defineModel<boolean>('open', { default: false });

const FOOTER = 'Link pessoal: não encaminhe esta mensagem.';
const SIGN_BUTTON = 'Revisar e assinar';
const CODE_BUTTON = 'Copiar código';
const form = useForm({
    name: '',
    language: 'pt_BR',
    category: 'UTILITY' as WaCategory,
    header: '',
    body: '',
    footer: FOOTER,
    button_text: SIGN_BUTTON,
    security_recommendation: true,
    code_expiration_minutes: 10,
});

watch(open, (v) => {
    if (!v) return;
    const f = props.source?.form;
    form.defaults({
        name: props.mode === 'duplicate' ? `${f?.name ?? 'modelo'}_copia` : (f?.name ?? ''),
        language: f?.language ?? 'pt_BR',
        category: f?.category ?? 'UTILITY',
        header: f?.header ?? '',
        body: f?.body ?? '',
        footer: f ? f.footer : FOOTER,
        button_text: f ? f.button_text : SIGN_BUTTON,
        security_recommendation: f?.security_recommendation ?? true,
        code_expiration_minutes: f?.code_expiration_minutes ?? 10,
    });
    form.reset();
    form.clearErrors();
});

// Trocar a categoria num modelo novo: o texto sugerido do botão acompanha.
watch(
    () => form.category,
    (c) => {
        if (props.mode === 'edit' || !open.value) return;
        if (c === 'AUTHENTICATION' && form.button_text === SIGN_BUTTON) form.button_text = CODE_BUTTON;
        if (c === 'UTILITY' && form.button_text === CODE_BUTTON) form.button_text = SIGN_BUTTON;
    },
);

const editing = computed(() => props.mode === 'edit');
/** Erro devolvido pela Meta (fora dos campos do formulário). */
const metaError = computed(() => (form.errors as Record<string, string | undefined>).meta ?? null);
const auth = computed(() => form.category === 'AUTHENTICATION');
const title = computed(() => (editing.value ? `Editar modelo · ${props.source?.name}` : props.mode === 'duplicate' ? 'Duplicar modelo' : 'Novo modelo'));
/** Variáveis de texto (o código também, para modelos de utilidade usados nas ações de código). */
const textVariables = computed(() => props.variables.filter((v) => !v.button));
const usesCode = computed(() => form.category === 'UTILITY' && /\{\{\s*codigo\s*\}\}/i.test(form.body));
const examples = computed(() => Object.fromEntries(props.variables.map((v) => [v.key, v.example])));

/** Nome do modelo: minúsculas, números e _ (como a Meta exige). */
function slug(v: string | number | null | undefined) {
    form.name = String(v ?? '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[\s-]+/g, '_')
        .replace(/[^a-z0-9_]/g, '')
        .slice(0, 512);
}

/** Insere {{variavel}} onde está o cursor no texto. */
async function insert(key: string) {
    const el = document.getElementById('wa-body') as HTMLTextAreaElement | null;
    const token = `{{${key}}}`;
    const start = el?.selectionStart ?? form.body.length;
    const end = el?.selectionEnd ?? form.body.length;
    form.body = form.body.slice(0, start) + token + form.body.slice(end);
    await nextTick();
    el?.focus();
    el?.setSelectionRange(start + token.length, start + token.length);
}

const fill = (text: string) => text.replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi, (m, k: string) => examples.value[k] ?? m);
const preview = computed<WaPreviewData>(() =>
    auth.value
        ? {
              header: null,
              // Texto padrão da Meta em pt_BR (message_template_previews); em outros idiomas a Meta traduz.
              body: `Seu código de verificação é *${examples.value.codigo ?? '123456'}*.${form.security_recommendation ? ' Para sua segurança, não o compartilhe.' : ''}`,
              footer: `Expira em ${form.code_expiration_minutes || 10} minutos.`,
              buttons: [{ type: 'OTP', text: form.button_text || CODE_BUTTON }],
          }
        : {
              header: form.header ? fill(form.header) : null,
              body: fill(form.body),
              footer: form.footer || null,
              buttons: form.button_text.trim() ? [{ type: 'URL', text: form.button_text }] : [],
          },
);

/** "Código" num aviso, fora do código de acesso ({{codigo}}): a mesma regra e o mesmo texto do servidor (TemplateBuilder::CODE_WORD). */
const codeHint = (text: string) =>
    form.category === 'UTILITY' && !/\{\{\s*codigo\s*\}\}/i.test(form.header + form.body) && /\bc[oó]digos?\b/i.test(text.replace(/\{\{[^}]*\}\}/g, ''))
        ? 'A Meta lê "código" como código de acesso, da categoria Autenticação, e pode recusar ou reclassificar o modelo. Use outra palavra, como "identificação".'
        : undefined;
/** Mesmas regras da Meta conferidas no servidor, mostradas enquanto digita. */
const bodyHint = computed(() => {
    const t = form.body.trim();
    if (!t || auth.value) return null;
    if (/^\{\{/.test(t) || /\}\}[\s.!?…]*$/.test(t)) return 'Comece e termine com texto: a Meta recusa variável no começo ou no fim.';
    if (/\}\}\s*\{\{/.test(t)) return 'Separe as variáveis com texto: a Meta recusa duas variáveis seguidas.';
    const unknown = [...t.matchAll(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi)].map((m) => m[1]).filter((k) => !textVariables.value.some((v) => v.key === k));
    if (unknown.length) return `Variável desconhecida: {{${unknown[0]}}}. Use os botões acima.`;
    return null;
});

function submit() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value && props.source) form.put(route('superadmin.whatsapp.templates.update', props.source.id), options);
    else form.post(route('superadmin.whatsapp.templates.store'), options);
}
const categories = [
    { value: 'UTILITY', label: 'Utilidade', icon: MessageSquareText, description: 'Avisos ligados a um documento: convite, lembrete e conclusão.' },
    { value: 'AUTHENTICATION', label: 'Autenticação', icon: KeyRound, description: 'Códigos de verificação: celular, senha e assinatura. Texto padrão da Meta.' },
] as const;
/** Setas no grupo da categoria (como num grupo de rádios): trocam a escolha e levam o foco junto. */
function categoryKey(e: KeyboardEvent, i: number) {
    const n = categories.length;
    const next = { ArrowRight: i + 1, ArrowDown: i + 1, ArrowLeft: i - 1, ArrowUp: i - 1, Home: 0, End: n - 1 }[e.key];
    if (next === undefined) return;
    e.preventDefault();
    const j = (next + n) % n;
    const group = (e.currentTarget as HTMLElement | null)?.parentElement;
    form.category = categories[j].value;
    nextTick(() => (group?.children[j] as HTMLElement | undefined)?.focus());
}
</script>

<template>
    <UiDrawer v-model:open="open" :title="title" wide>
        <form id="wa-template-form" class="space-y-6" @submit.prevent="submit">
            <UiAlert v-if="metaError" tone="danger" title="A Meta recusou o modelo">{{ metaError }}</UiAlert>
            <UiAlert v-if="editing" tone="info">A edição volta para a análise da Meta. Modelos aprovados podem ser editados 1 vez por dia (10 vezes em 30 dias); o nome, o idioma e a categoria não mudam.</UiAlert>

            <fieldset>
                <legend class="ods-label">Categoria</legend>
                <!-- Grupo de rádios: só a escolhida entra no Tab e as setas trocam a categoria. -->
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Categoria">
                    <button
                        v-for="(c, i) in categories"
                        :key="c.value"
                        type="button"
                        role="radio"
                        :aria-checked="form.category === c.value"
                        :tabindex="form.category === c.value ? 0 : -1"
                        :disabled="editing"
                        class="ods-choice-card"
                        @click="form.category = c.value"
                        @keydown="categoryKey($event, i)"
                    >
                        <span class="ods-choice-card-icon" aria-hidden="true"><component :is="c.icon" :size="20" /></span>
                        <span class="ods-choice-card-text"><span class="ods-choice-card-title">{{ c.label }}</span><span class="ods-choice-card-detail">{{ c.description }}</span></span>
                    </button>
                </div>
            </fieldset>

            <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <UiInput id="wa-name" :model-value="form.name" label="Nome do modelo" required placeholder="lembrete_assinatura" :disabled="editing" :error="form.errors.name" help="Minúsculas, números e _. Não aparece para quem recebe." @update:model-value="slug" />
                </div>
                <UiSelect v-model="form.language" label="Idioma" :options="languages" :disabled="editing" :error="form.errors.language" />
            </div>

            <div>
                <p class="ods-label">Prévia</p>
                <WaPreview :preview="preview" :auth="auth" :sender="appName" />
            </div>

            <template v-if="auth">
                <UiSwitch v-model="form.security_recommendation" label="Aviso de segurança" description="Acrescenta &quot;Para sua segurança, não o compartilhe.&quot;" />
                <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                    <UiInput v-model.number="form.code_expiration_minutes" type="number" min="1" max="90" label="Validade do código (min)" :error="form.errors.code_expiration_minutes" help="Os códigos do app valem 10 minutos." />
                    <UiInput v-model="form.button_text" label="Texto do botão" maxlength="25" :counter="25" :error="form.errors.button_text" />
                </div>
                <p class="text-xs text-on-surface-variant">O texto dos códigos é padrão da Meta (sem links, mídia ou emojis) e o botão copia o código. Modelos de autenticação costumam ser aprovados em minutos.</p>
            </template>

            <template v-else>
                <UiInput v-model="form.header" label="Cabeçalho (opcional)" maxlength="60" :counter="60" :error="form.errors.header || codeHint(form.header)" />
                <div>
                    <p id="wa-variables" class="ods-label">Inserir no texto</p>
                    <div class="mb-4 flex flex-wrap gap-2" role="group" aria-labelledby="wa-variables">
                        <UiChip v-for="v in textVariables" :key="v.key" v-tooltip="`Exemplo: ${v.example}`" @click="insert(v.key)"><Plus :size="18" aria-hidden="true" />{{ v.label }}</UiChip>
                    </div>
                    <UiTextarea id="wa-body" v-model="form.body" label="Texto" required :rows="6" maxlength="1024" :counter="1024" :error="form.errors.body || bodyHint || codeHint(form.body)" help="*negrito*, _itálico_ e ~riscado~ como no WhatsApp." />
                </div>
                <UiAlert v-if="usesCode" tone="warning">Código em modelo de Utilidade: a Meta exige a categoria Autenticação para códigos e pode recusar ou reclassificar este modelo. Prefira a categoria Autenticação; use Utilidade só se ela não estiver disponível para a sua conta.</UiAlert>
                <UiInput v-model="form.footer" label="Rodapé (opcional)" maxlength="60" :counter="60" :error="form.errors.footer || codeHint(form.footer)" />

                <div>
                    <UiInput v-model="form.button_text" label="Texto do botão (opcional)" maxlength="25" :counter="25" :error="form.errors.button_text || codeHint(form.button_text)" />
                    <p class="mt-1 flex items-start gap-1.5 text-xs break-all text-on-surface-variant">
                        <Link2 :size="16" class="shrink-0" />
                        <span>O botão abre o link pessoal de assinatura: {{ linkBase }}<b v-text="'{{1}}'" />. Em branco, a mensagem sai sem botão.</span>
                    </p>
                </div>
                <p class="text-xs text-on-surface-variant">Utilidade é para avisos sobre um documento. Texto promocional faz a Meta reclassificar o modelo, com custo maior e regras próprias.</p>
            </template>
        </form>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" type="submit" form="wa-template-form" :loading="form.processing">{{ editing ? 'Enviar alterações' : 'Enviar para análise' }}</UiButton>
        </template>
    </UiDrawer>
</template>
