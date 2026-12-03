<script setup lang="ts">
import { computed } from 'vue';
import { CreditCard, FileSignature, MessageSquareText, ShieldCheck, WhatsApp } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';

/**
 * Coluna da direita do cadastro (etapas 2 e 3), como a ilustração do trial do DocuSign: na etapa de dados, um
 * documento assinado e o que vem no plano; na do código, o celular recebendo o SMS; na do WhatsApp, a mensagem com
 * os botões Confirmar e Cancelar.
 */
const props = defineProps<{ variant: 'details' | 'code' | 'whatsapp'; appName: string; ttl: number; masked?: string | null; plan?: { name: string; max_users: number | null; max_envelopes_month: number | null } | null }>();

/** "1 envelope", "5 envelopes": plural certo, nunca "envelope(s)". */
const count = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
const perks = computed(() => [
    {
        icon: FileSignature,
        text: props.plan
            ? `Plano ${props.plan.name}: ${props.plan.max_envelopes_month === null ? 'envelopes ilimitados' : `${count(props.plan.max_envelopes_month, 'envelope', 'envelopes')} por mês`}${props.plan.max_users ? `, ${count(props.plan.max_users, 'usuário', 'usuários')}` : ''}`
            : 'Envie documentos para assinatura eletrônica',
    },
    { icon: ShieldCheck, text: 'Trilha de assinaturas anexada a cada documento assinado' },
    { icon: CreditCard, text: 'Sem cartão de crédito' },
]);
</script>

<template>
    <div class="flex-col justify-center gap-8 bg-accent-100 p-10">
        <template v-if="variant === 'details'">
            <div class="mx-auto w-full max-w-xs ods-panel p-5 shadow-menu">
                <div class="flex items-center justify-between">
                    <span class="h-3 w-24 rounded-full bg-ink-100" />
                    <UiBadge tone="success">Assinado</UiBadge>
                </div>
                <div class="mt-5 space-y-2">
                    <span class="block h-2.5 w-full rounded-full bg-ink-050" />
                    <span class="block h-2.5 w-11/12 rounded-full bg-ink-050" />
                    <span class="block h-2.5 w-4/5 rounded-full bg-ink-050" />
                    <span class="block h-2.5 w-2/3 rounded-full bg-ink-050" />
                </div>
                <div class="mt-6 rounded-sm border border-dashed border-accent-300 bg-accent-100/60 px-3 py-2">
                    <svg viewBox="0 0 160 40" class="h-9 w-40 text-accent-600" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 30c10-18 18-24 22-20s-6 20-2 22 14-22 20-20-4 18 2 18 12-16 18-14 0 12 6 12 10-10 16-10 6 8 12 8 10-6 16-8 10 2 18 0" />
                    </svg>
                </div>
            </div>
            <ul class="mx-auto w-full max-w-xs space-y-3 text-sm text-ink-900">
                <li v-for="p in perks" :key="p.text" class="flex items-start gap-3"><component :is="p.icon" :size="18" class="mt-px shrink-0 text-accent-600" />{{ p.text }}</li>
            </ul>
        </template>
        <template v-else-if="variant === 'whatsapp'">
            <div class="mx-auto w-56 rounded-[28px] border-[6px] border-brand-950 bg-white p-3 shadow-menu">
                <div class="mx-auto mb-4 h-1.5 w-16 rounded-full bg-ink-100" />
                <p class="text-center text-xs text-ink-700">Agora</p>
                <div class="mt-3 flex items-start gap-2">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-success-600 text-white"><WhatsApp :size="16" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="rounded-lg rounded-tl-sm bg-success-100 px-3 py-2 text-xs leading-5 text-ink-900">Recebemos o pedido de cadastro no {{ appName }} com este número. Você confirma o cadastro?</div>
                        <div class="mt-1 grid grid-cols-2 gap-1 text-center text-xs font-medium text-accent-600">
                            <span class="rounded-md bg-ink-050 py-1.5">Confirmar</span>
                            <span class="rounded-md bg-ink-050 py-1.5">Cancelar</span>
                        </div>
                    </div>
                </div>
                <div class="mt-12 h-1 w-20 rounded-full bg-ink-100 sm:mx-auto" />
            </div>
            <p class="mx-auto max-w-xs text-center text-sm text-ink-700">A mensagem chega em alguns segundos{{ masked ? ` no ${masked}` : '' }}. Só depois da confirmação o acesso ao {{ appName }} é liberado.</p>
        </template>
        <template v-else>
            <div class="mx-auto w-56 rounded-[28px] border-[6px] border-brand-950 bg-white p-3 shadow-menu">
                <div class="mx-auto mb-4 h-1.5 w-16 rounded-full bg-ink-100" />
                <p class="text-center text-xs text-ink-700">Agora</p>
                <div class="mt-3 flex items-start gap-2">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-accent-600 text-white"><MessageSquareText :size="16" /></span>
                    <div class="rounded-lg rounded-tl-sm bg-accent-100 px-3 py-2 text-xs leading-5 text-ink-900">{{ appName }}: seu código de confirmação é <b class="tracking-widest">••••••</b>. Ele vale por {{ ttl }} minutos.</div>
                </div>
                <div class="mt-16 h-1 w-20 rounded-full bg-ink-100 sm:mx-auto" />
            </div>
            <p class="mx-auto max-w-xs text-center text-sm text-ink-700">O SMS chega em alguns segundos{{ masked ? ` no ${masked}` : '' }}. Só depois do código o acesso ao {{ appName }} é liberado.</p>
        </template>
    </div>
</template>
