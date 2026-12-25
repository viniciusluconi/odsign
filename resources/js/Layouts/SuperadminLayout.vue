<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Building2, LayoutDashboard, Megaphone, Package, Plug, Receipt, Settings, Terminal } from '@/icons';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiBackLink from '@/Components/ui/UiBackLink.vue';
import { useFeature } from '@/composables/useFeature';
import WorkspaceLayout from './WorkspaceLayout.vue';

/** `title`: o título da página; `description`: a linha de explicação embaixo dele. `back`: link de voltar acima do título nas páginas de detalhe (ex.: uma conta), que
 * então mostram o próprio cabeçalho; com ele, o título da seção (ex.: Clientes) não aparece em cima. Com `action`, o
 * link volta sem nova visita (detalhe na mesma página, como uma integração: a aba muda e o Voltar do navegador também
 * funciona, pelo useTabUrl com push). */
defineProps<{ title: string; description?: string; back?: { href: string; label: string; action?: () => void } }>();
const page = usePage();
const { has } = useFeature();
// Início do Superadmin (logotipos): o Painel com o módulo Sistema; sem ele, a página Hoje (fora do menu).
const home = computed(() => route(has('superadmin.system') ? 'superadmin.system.dashboard' : 'superadmin.dashboard'));
/** `whole`: a página abre numa carga completa, e não por uma visita do Inertia (a CLI tem uma política de conteúdo só dela). */
interface NavItem { label: string; route: string; prefix: string | string[]; icon: unknown; show?: boolean; whole?: boolean }
// Lista única, sem divisórias nem títulos, na ordem e com os nomes do Superadmin do Orvya (03/12/2026): Painel, Contas e
// usuários (abas Contas | Usuários | Links curtos), Aquisição (a antiga Origem dos clientes de Cobranças), Planos (com a aba
// Funcionalidades), Cobranças, Integrações (WhatsApp e SMS abrem por ela), CLI (o terminal do servidor, 23/12/2026) e Configurações. Atividades fica no botão do cabeçalho, fora do menu.
const items = computed(() => {
    const all: NavItem[] = [
        { label: 'Painel', route: 'superadmin.system.dashboard', prefix: '/superadmin/dashboard', icon: LayoutDashboard, show: has('superadmin.system') },
        { label: 'Contas e usuários', route: has('superadmin.accounts') ? 'superadmin.accounts.index' : 'superadmin.users.index', prefix: ['/superadmin/contas', '/superadmin/usuarios', '/superadmin/links-curtos'], icon: Building2, show: has('superadmin.accounts') || has('superadmin.users') },
        { label: 'Aquisição', route: 'superadmin.origin.index', prefix: '/superadmin/origem', icon: Megaphone, show: has('superadmin.billing') },
        { label: 'Planos', route: 'superadmin.plans.index', prefix: ['/superadmin/planos', '/superadmin/cupons', '/superadmin/parceiros', '/superadmin/funcionalidades'], icon: Package, show: has('superadmin.plans') },
        { label: 'Cobranças', route: 'superadmin.billing.index', prefix: '/superadmin/cobrancas', icon: Receipt, show: has('superadmin.billing') },
        { label: 'Integrações', route: 'superadmin.integrations.index', prefix: ['/superadmin/integracoes', '/superadmin/whatsapp', '/superadmin/sms'], icon: Plug, show: has('superadmin.integrations') },
        { label: 'CLI', route: 'superadmin.cli', prefix: '/superadmin/cli', icon: Terminal, show: has('superadmin.cli'), whole: true },
        { label: 'Configurações', route: has('superadmin.system') ? 'superadmin.settings.general' : 'superadmin.team.index', prefix: ['/superadmin/configuracoes', '/superadmin/equipe'], icon: Settings, show: has('superadmin.system') || has('superadmin.team') },
    ];
    return all.filter((i) => i.show !== false);
});
const path = computed(() => page.url.split('?')[0]);
const isActive = (i: NavItem) => ([] as string[]).concat(i.prefix).some((p) => path.value.startsWith(p));
</script>

<template>
    <WorkspaceLayout superadmin :home="home" class="ods-workspace--superadmin">
        <template #navigation="{ mini }">
            <nav class="ods-rail-nav" aria-label="Superadmin">
                <template v-for="i in items" :key="i.route">
                    <component :is="i.whole ? 'a' : Link" :href="route(i.route)" class="ods-nav-item"
                        :aria-current="isActive(i) ? 'page' : undefined" v-tooltip.right="mini ? i.label : null">
                        <component :is="i.icon" :size="24" class="shrink-0" /><span :class="{ 'sr-only': mini }">{{ i.label }}</span>
                    </component>
                </template>
            </nav>
        </template>
        <template #rail-footer="{ mini }">
            <div class="ods-rail-footer">
                <!-- Navegação: link (abre em outra aba, o leitor de tela diz "link"), no lugar do botão com router.visit. -->
                <Link
                    :href="route('home')"
                    class="ods-nav-item"
                    v-tooltip.right="mini ? 'Voltar ao app' : null"
                >
                    <ArrowLeft :size="24" class="shrink-0" /><span :class="{ 'sr-only': mini }">Voltar ao app</span>
                </Link>
            </div>
            <p v-if="!mini" class="ods-rail-version">Versão {{ page.props.app.version }}</p>
        </template>
        <div class="ods-page">
            <UiBackLink v-if="back" :href="back.href" :label="back.label" :action="back.action" />
            <UiPageHeader v-else :title="title" :description="description"><template v-if="$slots.actions" #default><slot name="actions" /></template></UiPageHeader>
            <slot />
        </div>
    </WorkspaceLayout>
</template>
