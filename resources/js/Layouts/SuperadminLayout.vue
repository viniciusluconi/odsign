<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Building2, LayoutDashboard, Mail, MessagesSquare, Package, Plug, Receipt, Settings, ToggleRight } from '@/icons';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiNavGroup from '@/Components/ui/UiNavGroup.vue';
import UiBackLink from '@/Components/ui/UiBackLink.vue';
import { useFeature } from '@/composables/useFeature';
import WorkspaceLayout from './WorkspaceLayout.vue';
import { withSupportWaiting } from '@/Components/Superadmin/supportNav';

/** `title`: o título da página. `back`: link de voltar acima do título nas páginas de detalhe (ex.: uma conta), que
 * então mostram o próprio cabeçalho; com ele, o título da seção (ex.: Clientes) não aparece em cima. Com `action`, o
 * link volta sem nova visita (detalhe na mesma página, como uma integração: a aba muda e o Voltar do navegador também
 * funciona, pelo useTabUrl com push). */
defineProps<{ title: string; back?: { href: string; label: string; action?: () => void } }>();
const page = usePage();
const { has } = useFeature();
// Início do Superadmin (logotipos): o Dashboard com o módulo Sistema; sem ele, o painel Hoje (fora do menu).
const home = computed(() => route(has('superadmin.system') ? 'superadmin.system.dashboard' : 'superadmin.dashboard'));
interface NavItem { label: string; route: string; prefix: string | string[]; icon: unknown; show?: boolean }
// Lista única, sem divisórias nem títulos (aberto ou recolhido), como no app (decisão de 17/11/2026). "Clientes" une
// contas e usuários (abas). "Chat" (antes "Atendimento", 02/12/2026) é o Chat do WhatsApp, com o módulo próprio (superadmin.support) e o número de
// conversas aguardando.
// "Dashboard" é a antiga aba Configurações › Sistema (uso da VPS, saúde, versões, jobs e provas; módulo Sistema), no lugar
// do antigo item Hoje. WhatsApp e SMS não têm item próprio: abrem pelos atalhos de Integrações, que fica aceso neles.
const items = computed(() => {
    const all: NavItem[] = [
        { label: 'Dashboard', route: 'superadmin.system.dashboard', prefix: '/superadmin/dashboard', icon: LayoutDashboard, show: has('superadmin.system') },
        { label: 'Clientes', route: has('superadmin.accounts') ? 'superadmin.accounts.index' : 'superadmin.users.index', prefix: ['/superadmin/contas', '/superadmin/usuarios'], icon: Building2, show: has('superadmin.accounts') || has('superadmin.users') },
        { label: 'Chat', route: 'superadmin.support.index', prefix: '/superadmin/atendimento', icon: withSupportWaiting(MessagesSquare), show: has('superadmin.support') },
        { label: 'E-mail', route: 'superadmin.email.index', prefix: '/superadmin/email', icon: Mail, show: has('superadmin.support') },
        { label: 'Planos', route: 'superadmin.plans.index', prefix: '/superadmin/planos', icon: Package, show: has('superadmin.plans') },
        // Cobranças inclui a Origem dos clientes (o funil por campanha, aba de Cobranças): o menu segue cabendo sem rolar.
        { label: 'Cobranças', route: 'superadmin.billing.index', prefix: ['/superadmin/cobrancas', '/superadmin/origem'], icon: Receipt, show: has('superadmin.billing') },
        { label: 'Funcionalidades', route: 'superadmin.features.index', prefix: '/superadmin/funcionalidades', icon: ToggleRight },
        { label: 'Integrações', route: 'superadmin.integrations.index', prefix: ['/superadmin/integracoes', '/superadmin/whatsapp', '/superadmin/sms'], icon: Plug, show: has('superadmin.integrations') },
        // Configurações reúne as gerais, a VPS, a Equipe Superadmin (01/12/2026) e o Log de atividades (02/12/2026; antes item
        // do menu e sem módulo, então o item aparece para toda a equipe). Abre na primeira aba que o membro vê.
        { label: 'Configurações', route: has('superadmin.system') ? 'superadmin.settings.general' : has('superadmin.team') ? 'superadmin.team.index' : 'superadmin.activity', prefix: ['/superadmin/configuracoes', '/superadmin/equipe', '/superadmin/atividades'], icon: Settings },
    ];
    return all.filter((i) => i.show !== false);
});
const path = computed(() => page.url.split('?')[0]);
const isActive = (i: NavItem) => ([] as string[]).concat(i.prefix).some((p) => path.value.startsWith(p));
const customers = computed(() => [
    { label: 'Contas', route: 'superadmin.accounts.index', path: '/superadmin/contas', show: has('superadmin.accounts') },
    { label: 'Usuários', route: 'superadmin.users.index', path: '/superadmin/usuarios', show: has('superadmin.users') },
].filter((item) => item.show));
const inCustomers = computed(() => customers.value.some((item) => path.value.startsWith(item.path)));
const customersOpen = ref(inCustomers.value);
watch(path, () => { if (inCustomers.value) customersOpen.value = true; });
</script>

<template>
    <WorkspaceLayout superadmin :home="home" class="ods-workspace--superadmin">
        <template #navigation="{ mini }">
            <nav class="ods-rail-nav" aria-label="Superadmin">
                <template v-for="i in items" :key="i.route">
                    <UiNavGroup v-if="!mini && i.label === 'Clientes' && customers.length > 1" v-model:open="customersOpen" :label="i.label" :active="inCustomers">
                        <template #icon><component :is="i.icon" :size="20" class="shrink-0" /></template>
                        <Link v-for="c in customers" :key="c.route" :href="route(c.route)" class="ods-nav-item ods-subnav-item" :aria-current="path.startsWith(c.path) ? 'page' : undefined">{{ c.label }}</Link>
                    </UiNavGroup>
                    <Link v-else :href="route(i.route)" class="ods-nav-item"
                        :aria-current="isActive(i) ? 'page' : undefined" v-tooltip.right="mini ? i.label : null">
                        <component :is="i.icon" :size="20" class="shrink-0" /><span :class="{ 'sr-only': mini }">{{ i.label }}</span>
                    </Link>
                </template>
            </nav>
        </template>
        <template #rail-footer="{ mini }">
            <div class="ods-rail-footer shrink-0 border-t border-panel-edge" :class="{ 'pb-1': !mini }">
                <!-- Navegação: link (abre em outra aba, o leitor de tela diz "link"), no lugar do botão com router.visit. -->
                <Link
                    :href="route('home')"
                    class="ods-nav-item"
                    v-tooltip.right="mini ? 'Voltar ao app' : null"
                >
                    <ArrowLeft :size="20" class="shrink-0" /><span :class="{ 'sr-only': mini }">Voltar ao app</span>
                </Link>
            </div>
            <p v-if="!mini" class="px-6 pb-3 text-xs text-ink-700">Versão {{ page.props.app.version }}</p>
        </template>
        <div class="ods-page">
            <UiBackLink v-if="back" :href="back.href" :label="back.label" :action="back.action" />
            <UiPageHeader v-else :title="title" class="mb-5"><slot name="actions" /></UiPageHeader>
            <slot />
        </div>
    </WorkspaceLayout>
</template>
