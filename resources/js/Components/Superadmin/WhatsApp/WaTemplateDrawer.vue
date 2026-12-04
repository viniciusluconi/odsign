<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { KeyRound, Link2, Megaphone, MessageSquareText, Plus, X } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import WaPreview from './WaPreview.vue';
import type { WaCategory, WaFormButton, WaPreviewData, WaTemplate, WaVariable } from './types';

/**
 * Criar, duplicar ou editar um modelo. No texto as variáveis aparecem com nome ({{nome}}); ao enviar para a Meta
 * viram {{1}}, {{2}}... e o app lembra qual informação vai em cada uma. Utilidade e Marketing aceitam cabeçalho de
 * texto ou com a imagem da marca e até 3 botões (links primeiro, respostas rápidas depois, como a Meta exige).
 */
const props = defineProps<{
    mode: 'create' | 'edit' | 'duplicate';
    source: WaTemplate | null;
    variables: WaVariable[];
    languages: { value: string; label: string }[];
    linkBase: string;
    trackBase: string;
    brandImage: string;
    appName: string;
}>();
const open = defineModel<boolean>('open', { default: false });

const FOOTER = 'Link pessoal: não encaminhe esta mensagem.';
const SIGN_BUTTON: WaFormButton = { type: 'link', text: 'Revisar e assinar' };
const form = useForm({
    name: '',
    language: 'pt_BR',
    category: 'UTILITY' as WaCategory,
    header: '',
    header_image: '',
    body: '',
    footer: FOOTER,
    buttons: [{ ...SIGN_BUTTON }] as WaFormButton[],
    button_text: 'Copiar código',
    security_recommendation: true,
    code_expiration_minutes: 10,
});
/** Cabeçalho: nenhum, texto ou imagem da marca. */
const headerMode = ref<'none' | 'text' | 'image'>('none');

watch(open, (v) => {
    if (!v) return;
    const f = props.source?.form;
    form.defaults({
        name: props.mode === 'duplicate' ? `${f?.name ?? 'modelo'}_copia` : (f?.name ?? ''),
        language: f?.language ?? 'pt_BR',
        category: f?.category ?? 'UTILITY',
        header: f?.header ?? '',
        header_image: f?.header_image ?? '',
        body: f?.body ?? '',
        footer: f ? f.footer : FOOTER,
        buttons: f ? (f.buttons ?? []).map((b) => ({ ...b })) : [{ ...SIGN_BUTTON }],
        button_text: f?.category === 'AUTHENTICATION' ? f.button_text : 'Copiar código',
        security_recommendation: f?.security_recommendation ?? true,
        code_expiration_minutes: f?.code_expiration_minutes ?? 10,
    });
    form.reset();
    form.clearErrors();
    headerMode.value = f?.header_image ? 'image' : f?.header ? 'text' : 'none';
});

// Trocar para Marketing num modelo novo: tira o aviso de link pessoal e sugere os botões das campanhas.
watch(
    () => form.category,
    (c, old) => {
        if (props.mode === 'edit' || !open.value) return;
        if (c === 'MARKETING' && old !== 'MARKETING') {
            if (form.footer === FOOTER) form.footer = '';
            if (form.buttons.some((b) => b.type === 'link')) form.buttons = [{ type: 'track', text: `Abrir o ${props.appName}` }, { type: 'reply', text: 'Parar promoções' }];
        }
    },
);

const editing = computed(() => props.mode === 'edit');
/** Erro devolvido pela Meta (fora dos campos do formulário). */
const metaError = computed(() => (form.errors as Record<string, string | undefined>).meta ?? null);
const auth = computed(() => form.category === 'AUTHENTICATION');
const marketing = computed(() => form.category === 'MARKETING');
const title = computed(() => (editing.value ? `Editar modelo · ${props.source?.name}` : props.mode === 'duplicate' ? 'Duplicar modelo' : 'Novo modelo'));
/** Variáveis de texto (o código também, para modelos de utilidade usados nas ações de código). */
const textVariables = computed(() => props.variables.filter((v) => !v.button && !v.media));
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

// ---------------------------------------------------------------- botões
const buttonTypes = computed(() => [
    { value: 'track', label: 'Link de acompanhamento' },
    ...(marketing.value ? [] : [{ value: 'link', label: 'Link pessoal de assinatura' }]),
    { value: 'reply', label: 'Resposta rápida' },
]);
/** Na ordem da Meta: links primeiro, respostas rápidas depois. */
const ordered = computed(() => [...form.buttons.filter((b) => b.type !== 'reply'), ...form.buttons.filter((b) => b.type === 'reply')]);
const addButton = () => form.buttons.push({ type: marketing.value || form.buttons.some((b) => b.type === 'link') ? 'track' : 'link', text: '' });
const buttonError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;
    if (errors.buttons) return errors.buttons;
    const key = Object.keys(errors).find((k) => k.startsWith('buttons.'));
    if (key) return errors[key];
    if (form.buttons.filter((b) => b.type !== 'reply').length > 2) return 'A Meta aceita no máximo 2 botões de link.';
    if (form.buttons.filter((b) => b.type === 'link').length > 1) return 'Só um botão pode levar o link pessoal de assinatura.';
    return null;
});

const fill = (text: string) => text.replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi, (m, k: string) => examples.value[k] ?? m);
const previewImage = computed(() => (form.header_image && props.source?.preview.image ? props.source.preview.image : props.brandImage));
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
              header: headerMode.value === 'text' && form.header ? fill(form.header) : null,
              image: headerMode.value === 'image' ? previewImage.value : null,
              body: fill(form.body),
              footer: form.footer || null,
              buttons: ordered.value.map((b) => ({ type: b.type === 'reply' ? 'QUICK_REPLY' : 'URL', text: b.text || 'Botão' })),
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
    form.transform((d) => {
        const isAuth = d.category === 'AUTHENTICATION';
        return {
            ...d,
            header: !isAuth && headerMode.value === 'text' ? d.header : '',
            header_image: !isAuth && headerMode.value === 'image' ? d.header_image || 'marca' : '',
            buttons: isAuth ? undefined : d.buttons.filter((b) => b.text.trim() !== ''),
            button_text: isAuth ? d.button_text : '',
        };
    });
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value && props.source) form.put(route('superadmin.whatsapp.templates.update', props.source.id), options);
    else form.post(route('superadmin.whatsapp.templates.store'), options);
}
const categories = [
    { value: 'UTILITY', label: 'Utilidade', icon: MessageSquareText, description: 'Avisos ligados a um documento ou à conta: convite, lembrete, conclusão, pedido e plano.' },
    { value: 'MARKETING', label: 'Marketing', icon: Megaphone, description: 'Dicas, novidades e ofertas, só para quem aceitou receber. Custa mais por mensagem.' },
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
const headerModes = [
    { value: 'none', label: 'Sem cabeçalho' },
    { value: 'text', label: 'Texto' },
    { value: 'image', label: 'Imagem da marca' },
];
</script>

<template>
    <UiDrawer v-model:open="open" :title="title" wide>
        <form id="wa-template-form" class="space-y-5" @submit.prevent="submit">
            <UiAlert v-if="metaError" tone="danger" title="A Meta recusou o modelo">{{ metaError }}</UiAlert>
            <UiAlert v-if="editing" tone="info">A edição volta para a análise da Meta. Modelos aprovados podem ser editados 1 vez por dia (10 vezes em 30 dias); o nome, o idioma e a categoria não mudam.</UiAlert>

            <fieldset>
                <legend class="ods-label">Categoria</legend>
                <!-- Grupo de rádios: só a escolhida entra no Tab e as setas trocam a categoria. -->
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3" role="radiogroup" aria-label="Categoria">
                    <button
                        v-for="(c, i) in categories"
                        :key="c.value"
                        type="button"
                        role="radio"
                        :aria-checked="form.category === c.value"
                        :tabindex="form.category === c.value ? 0 : -1"
                        :disabled="editing"
                        class="flex items-start gap-3 rounded-sm border p-3 text-left transition-colors disabled:opacity-60"
                        :class="form.category === c.value ? 'border-accent-600 bg-accent-100' : 'border-outline-variant hover:border-outline'"
                        @click="form.category = c.value"
                        @keydown="categoryKey($event, i)"
                    >
                        <component :is="c.icon" :size="20" class="shrink-0 text-accent-600" />
                        <span><span class="block text-sm font-medium">{{ c.label }}</span><span class="block text-xs text-on-surface-variant">{{ c.description }}</span></span>
                    </button>
                </div>
            </fieldset>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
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
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <UiInput v-model.number="form.code_expiration_minutes" type="number" min="1" max="90" label="Validade do código (min)" :error="form.errors.code_expiration_minutes" help="Os códigos do app valem 10 minutos." />
                    <UiInput v-model="form.button_text" label="Texto do botão" maxlength="25" :counter="25" :error="form.errors.button_text" />
                </div>
                <p class="text-xs text-on-surface-variant">O texto dos códigos é padrão da Meta (sem links, mídia ou emojis) e o botão copia o código. Modelos de autenticação costumam ser aprovados em minutos.</p>
            </template>

            <template v-else>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <UiSelect v-model="headerMode" label="Cabeçalho" :options="headerModes" :error="(form.errors as Record<string, string | undefined>).header_image" />
                    <div v-if="headerMode === 'text'" class="sm:col-span-2">
                        <UiInput v-model="form.header" label="Texto do cabeçalho" maxlength="60" :counter="60" :error="form.errors.header" />
                    </div>
                    <p v-else-if="headerMode === 'image'" class="self-end text-xs text-on-surface-variant sm:col-span-2">A imagem vai para a Meta como amostra na hora de enviar para análise (1200×628 px, identidade visual oficial).</p>
                </div>
                <div>
                    <div class="mb-1 flex flex-wrap items-center gap-1.5">
                        <span class="text-xs text-on-surface-variant">Inserir:</span>
                        <button v-for="v in textVariables" :key="v.key" type="button" class="rounded-full border border-outline-variant px-2.5 py-0.5 text-xs hover:border-accent-600 hover:text-accent-600" v-tooltip="`Exemplo: ${v.example}`" @click="insert(v.key)">{{ v.label }}</button>
                    </div>
                    <UiTextarea id="wa-body" v-model="form.body" label="Texto" required :rows="6" maxlength="1024" :counter="1024" :error="form.errors.body || bodyHint" help="*negrito*, _itálico_ e ~riscado~ como no WhatsApp." />
                </div>
                <UiAlert v-if="usesCode" tone="warning">Código em modelo de Utilidade: a Meta exige a categoria Autenticação para códigos e pode recusar ou reclassificar este modelo. Prefira a categoria Autenticação; use Utilidade só se ela não estiver disponível para a sua conta.</UiAlert>
                <UiInput v-model="form.footer" label="Rodapé (opcional)" maxlength="60" :counter="60" :error="form.errors.footer" />

                <div class="space-y-3 rounded-lg border border-outline-variant p-3">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm font-medium">Botões</p>
                        <span class="text-xs text-on-surface-variant tabular-nums">{{ form.buttons.length }}/3</span>
                    </div>
                    <div v-for="(b, i) in form.buttons" :key="i" class="flex flex-wrap items-start gap-2">
                        <UiSelect v-model="b.type" label="Tipo" :options="buttonTypes" class="w-full sm:w-56" />
                        <div class="min-w-[180px] flex-1">
                            <UiInput v-model="b.text" label="Texto do botão" maxlength="25" :counter="25" />
                        </div>
                        <UiButton icon variant="ghost" class="mt-6" :aria-label="`Remover o botão ${i + 1}`" @click="form.buttons.splice(i, 1)"><X :size="24" /></UiButton>
                    </div>
                    <p v-if="buttonError" class="text-xs text-danger-600">{{ buttonError }}</p>
                    <UiTooltip :text="form.buttons.length >= 3 ? 'A Meta aceita até 3 botões por modelo.' : null">
                        <UiButton size="sm" :disabled="form.buttons.length >= 3" @click="addButton"><Plus :size="18" />Adicionar botão</UiButton>
                    </UiTooltip>
                    <p class="flex items-start gap-1.5 text-xs break-all text-on-surface-variant">
                        <Link2 :size="16" class="shrink-0" />
                        <span>Acompanhamento: {{ trackBase }}<b v-text="'{{1}}'" /> (conta o clique e leva ao destino da etapa). Link pessoal: {{ linkBase }}<b v-text="'{{1}}'" />. Respostas rápidas aparecem depois dos links.</span>
                    </p>
                </div>
                <p class="text-xs text-on-surface-variant">
                    {{ marketing ? 'Marketing só sai para quem aceitou receber e precisa de uma forma de sair: inclua a resposta rápida "Parar promoções".' : 'Utilidade é para avisos sobre um documento ou a conta. Texto promocional faz a Meta classificar como Marketing, que custa mais e tem regras próprias.' }}
                </p>
            </template>
        </form>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" type="submit" form="wa-template-form" :loading="form.processing">{{ editing ? 'Enviar alterações' : 'Enviar para análise' }}</UiButton>
        </template>
    </UiDrawer>
</template>
