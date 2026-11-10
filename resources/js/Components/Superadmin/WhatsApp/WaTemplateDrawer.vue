<script setup lang="ts">
import { computed, nextTick, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { KeyRound, Link2, MessageSquareText } from '@lucide/vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import WaPreview from './WaPreview.vue';
import type { WaPreviewData, WaTemplate, WaVariable } from './types';

/**
 * Criar, duplicar ou editar um modelo. No texto as variáveis aparecem com nome ({{nome}}); ao enviar para a Meta
 * viram {{1}}, {{2}}... e o app lembra qual informação vai em cada uma.
 */
const props = defineProps<{ mode: 'create' | 'edit' | 'duplicate'; source: WaTemplate | null; variables: WaVariable[]; languages: { value: string; label: string }[]; linkBase: string; appName: string }>();
const open = defineModel<boolean>('open', { default: false });

const FOOTER = 'Link pessoal: não encaminhe esta mensagem.';
const form = useForm({
    name: '',
    language: 'pt_BR',
    category: 'UTILITY' as 'UTILITY' | 'AUTHENTICATION',
    header: '',
    body: '',
    footer: FOOTER,
    with_button: true,
    button_text: 'Revisar e assinar',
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
        with_button: f ? f.category === 'AUTHENTICATION' || !!f.button_text : true,
        button_text: f ? f.button_text : 'Revisar e assinar',
        security_recommendation: f?.security_recommendation ?? true,
        code_expiration_minutes: f?.code_expiration_minutes ?? 10,
    });
    form.reset();
    form.clearErrors();
});

const editing = computed(() => props.mode === 'edit');
/** Erro devolvido pela Meta (fora dos campos do formulário). */
const metaError = computed(() => (form.errors as Record<string, string | undefined>).meta ?? null);
const auth = computed(() => form.category === 'AUTHENTICATION');
const title = computed(() => (editing.value ? `Editar modelo · ${props.source?.name}` : props.mode === 'duplicate' ? 'Duplicar modelo' : 'Novo modelo'));
/** Variáveis de texto (o código também, para modelos de utilidade usados nas ações de código). */
const textVariables = computed(() => props.variables.filter((v) => !v.button));
const usesCode = computed(() => !auth.value && /\{\{\s*codigo\s*\}\}/i.test(form.body));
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
              buttons: [{ type: 'OTP', text: form.button_text || 'Copiar código' }],
          }
        : {
              header: form.header ? fill(form.header) : null,
              body: fill(form.body),
              footer: form.footer || null,
              buttons: form.with_button ? [{ type: 'URL', text: form.button_text || 'Abrir documento' }] : [],
          },
);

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
    form.transform((d) => ({ ...d, button_text: d.category === 'AUTHENTICATION' || d.with_button ? d.button_text : '' }));
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value && props.source) form.put(route('superadmin.whatsapp.templates.update', props.source.id), options);
    else form.post(route('superadmin.whatsapp.templates.store'), options);
}
const categories = [
    { value: 'UTILITY', label: 'Utilidade', icon: MessageSquareText, description: 'Avisos ligados a um documento: convite, lembrete, expiração e conclusão.' },
    { value: 'AUTHENTICATION', label: 'Autenticação', icon: KeyRound, description: 'Códigos de verificação: celular, senha e assinatura. Texto padrão da Meta.' },
] as const;
</script>

<template>
    <UiDrawer v-model:open="open" :title="title" wide>
        <form id="wa-template-form" class="space-y-5" @submit.prevent="submit">
            <UiAlert v-if="metaError" tone="danger" title="A Meta recusou o modelo">{{ metaError }}</UiAlert>
            <UiAlert v-if="editing" tone="info">A edição volta para a análise da Meta. Modelos aprovados podem ser editados 1 vez por dia (10 vezes em 30 dias); o nome, o idioma e a categoria não mudam.</UiAlert>

            <fieldset>
                <legend class="ods-label">Categoria</legend>
                <div class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Categoria">
                    <button
                        v-for="c in categories"
                        :key="c.value"
                        type="button"
                        role="radio"
                        :aria-checked="form.category === c.value"
                        :disabled="editing"
                        class="flex items-start gap-3 rounded-sm border p-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-60"
                        :class="form.category === c.value ? 'border-accent-600 bg-accent-100' : 'border-ink-100 hover:border-ink-300'"
                        @click="form.category = c.value"
                    >
                        <component :is="c.icon" :size="18" class="mt-0.5 shrink-0 text-accent-600" />
                        <span><span class="block text-sm font-medium">{{ c.label }}</span><span class="block text-xs text-ink-700">{{ c.description }}</span></span>
                    </button>
                </div>
            </fieldset>

            <div class="grid gap-3 sm:grid-cols-3">
                <UiInput id="wa-name" :model-value="form.name" label="Nome do modelo" required class="sm:col-span-2" placeholder="lembrete_assinatura" :disabled="editing" :error="form.errors.name" help="Minúsculas, números e _. Não aparece para quem recebe." @update:model-value="slug" />
                <UiSelect v-model="form.language" label="Idioma" :options="languages" :disabled="editing" :error="form.errors.language" />
            </div>

            <div>
                <p class="ods-label">Prévia</p>
                <WaPreview :preview="preview" :auth="auth" :sender="appName" />
            </div>

            <template v-if="auth">
                <UiSwitch v-model="form.security_recommendation" label="Aviso de segurança" description="Acrescenta &quot;Para sua segurança, não o compartilhe.&quot;" />
                <div class="grid gap-3 sm:grid-cols-2">
                    <UiInput v-model.number="form.code_expiration_minutes" type="number" min="1" max="90" label="Validade do código (min)" :error="form.errors.code_expiration_minutes" help="Os códigos do app valem 10 minutos." />
                    <UiInput v-model="form.button_text" label="Texto do botão" maxlength="25" :counter="25" :error="form.errors.button_text" />
                </div>
                <p class="text-xs text-ink-700">O texto dos códigos é padrão da Meta (sem links, mídia ou emojis) e o botão copia o código. Modelos de autenticação costumam ser aprovados em minutos.</p>
            </template>

            <template v-else>
                <UiInput v-model="form.header" label="Cabeçalho (opcional)" maxlength="60" :counter="60" :error="form.errors.header" />
                <div>
                    <div class="mb-1 flex flex-wrap items-center gap-1.5">
                        <span class="text-xs text-ink-700">Inserir:</span>
                        <button v-for="v in textVariables" :key="v.key" type="button" class="rounded-full border border-ink-100 px-2.5 py-0.5 text-xs hover:border-accent-600 hover:text-accent-600" v-tooltip="`Exemplo: ${v.example}`" @click="insert(v.key)">{{ v.label }}</button>
                    </div>
                    <UiTextarea id="wa-body" v-model="form.body" label="Texto" required :rows="5" maxlength="1024" :counter="1024" :error="form.errors.body || bodyHint" help="*negrito*, _itálico_ e ~riscado~ como no WhatsApp." />
                </div>
                <UiAlert v-if="usesCode" tone="warning">Código em modelo de Utilidade: a Meta exige a categoria Autenticação para códigos e pode recusar ou reclassificar este modelo. Prefira a categoria Autenticação; use Utilidade só se ela não estiver disponível para a sua conta.</UiAlert>
                <UiInput v-model="form.footer" label="Rodapé (opcional)" maxlength="60" :counter="60" :error="form.errors.footer" />
                <div class="space-y-3 rounded-sm border border-ink-100 p-3">
                    <UiSwitch v-model="form.with_button" label="Botão com o link pessoal" description="Abre o documento pelo link seguro de quem recebe (o mesmo do e-mail)." />
                    <template v-if="form.with_button">
                        <UiInput v-model="form.button_text" label="Texto do botão" maxlength="25" :counter="25" :error="form.errors.button_text" />
                        <p class="flex items-center gap-1.5 text-xs break-all text-ink-700"><Link2 :size="14" class="shrink-0" /><span>{{ linkBase }}<b v-text="'{{1}}'" /></span></p>
                    </template>
                </div>
                <p class="text-xs text-ink-700">Utilidade é para avisos sobre um documento específico. Texto promocional faz a Meta classificar como Marketing, que custa mais e tem regras próprias.</p>
            </template>
        </form>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" type="submit" form="wa-template-form" :loading="form.processing">{{ editing ? 'Enviar alterações' : 'Enviar para análise' }}</UiButton>
        </template>
    </UiDrawer>
</template>
