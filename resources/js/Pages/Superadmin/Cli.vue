<script setup lang="ts">
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, onUnmounted, ref, shallowRef, useId, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Terminal } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import { useCountdown } from '@/composables/useCountdown';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import { Connection } from '@/lib/cli/connection';
import { preferences } from '@/lib/cli/preferences';
import type { Reason } from '@/lib/cli/protocol';
import { enterFullscreen, leaveFullscreen } from '@/lib/cli/screen';
import { clockOf, minutesOf } from '@/lib/cli/text';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';

/**
 * Superadmin › CLI (docs/modulos/cli.md): a entrada do terminal do servidor. Pede só a senha do root, que vai direto ao serviço do
 * host pela conexão da CLI, sem passar pelo app nem ficar guardada; certa, a CLI abre por cima de tudo, em tela cheia.
 */
const props = defineProps<{ state: 'shared' | 'missing' | 'outdated' | 'ready'; path: string }>();
const load = () => import('@/Components/Superadmin/Cli/CliWorkspace.vue');
const CliWorkspace = defineAsyncComponent(load);

const ready = props.state === 'ready';
const asking = ref(false);
const password = ref('');
const busy = ref(false);
const error = ref('');
const session = ref(false);
/** Por que a CLI se fechou, no alto da janela da senha. */
const notice = ref('');
const pause = ref<number>();
const { wait, restart } = useCountdown(() => pause.value);
const connection = shallowRef<Connection | null>(null);
const formId = useId();

// ---------------------------------------------------------------- o serviço do servidor
/** O que falta no servidor para a CLI funcionar, conferido antes de pedir a senha. */
const fault = ref('');
async function check() {
    try {
        const { ticket } = await http<{ ticket: string }>(route('superadmin.cli.ticket'), 'POST');
        const answer = await fetch(props.path, { headers: { 'X-ODSign-CLI': ticket }, cache: 'no-store', signal: AbortSignal.timeout(10_000) }).catch(() => null);
        await answer?.text();
        const status = answer?.status ?? 0;
        if (!status || status >= 500) fault.value = 'O serviço da CLI não respondeu. No servidor, confira com systemctl status odsign-cli.';
        else if (!answer!.headers.has('X-ODSign-CLI')) fault.value = 'O nginx do servidor ainda não encaminha a CLI. O instalador mostra o trecho que falta no arquivo do site.';
        else if (status === 404) fault.value = 'O serviço da CLI foi instalado para outro endereço. Confira o APP_URL e rode o instalador de novo.';
        else if (status === 403) fault.value = 'O serviço da CLI não reconheceu este aplicativo: a chave ou o relógio dos dois não confere. Rode o instalador de novo.';
        else fault.value = '';
    } catch (e) {
        if (e instanceof HttpError && e.status) fault.value = e.message;
    }
}

// ---------------------------------------------------------------- entrar
function ask(reason = '') {
    notice.value = reason;
    error.value = '';
    asking.value = true;
}
watch(asking, (open) => {
    if (!open) [password.value, error.value, notice.value] = ['', '', ''];
});

async function enter() {
    if (!password.value || busy.value || wait.value) return;
    busy.value = true;
    error.value = '';
    const link = new Connection(props.path);
    const answer = await link.enter(password.value);
    password.value = '';
    busy.value = false;
    if (answer.ok) {
        connection.value = link;
        asking.value = false;
        return void (preferences.fullscreen && enterFullscreen(() => !!connection.value));
    }
    link.dispose();
    session.value = answer.reason === 'session';
    if (answer.reason === 'blocked') {
        pause.value = undefined;
        restart(answer.seconds);
        error.value = '';
    } else if (answer.reason === 'password') error.value = answer.left ? `A senha do root não confere. ${answer.left === 1 ? 'Resta 1 tentativa' : `Restam ${answer.left} tentativas`} antes de uma pausa de 15 minutos.` : 'A senha do root não confere.';
    else if (answer.reason === 'failed') error.value = 'O servidor não abriu o terminal. Os motivos ficam em journalctl -u "odsign-cli*".';
    else {
        error.value = answer.message ?? '';
        void check();
    }
    await nextTick();
    document.getElementById(`${formId}-senha`)?.focus();
}

// ---------------------------------------------------------------- sair
const REASONS: Record<Reason, () => string> = {
    asked: () => 'CLI bloqueada. Os terminais continuam abertos no servidor.',
    idle: () => `CLI bloqueada depois de ${minutesOf(preferences.idle)} sem uso. Os terminais continuam abertos no servidor.`,
    elsewhere: () => 'A CLI foi aberta em outra tela, com os mesmos terminais. Para trazê-los de volta para cá, digite a senha.',
    expired: () => 'A conexão ficou fora do ar por tempo demais. Digite a senha para voltar aos terminais.',
    restart: () => 'O serviço da CLI reiniciou no servidor, e os terminais foram encerrados. Digite a senha para abrir outros.',
    lost: () => 'A sessão do root terminou no servidor, e os terminais foram encerrados. Digite a senha para abrir outros.',
    access: () => 'Seu acesso à CLI acabou: a sessão do ODSign terminou ou o módulo foi retirado.',
    ended: () => '',
};
function closed(reason: Reason) {
    connection.value?.dispose();
    connection.value = null;
    void leaveFullscreen();
    if (reason === 'ended') return void toast('CLI encerrada.');
    session.value = reason === 'access';
    ask(REASONS[reason]());
}

/** Sair desta página é sempre uma carga completa: a política de conteúdo dela não serve às outras. */
const off = router.on('before', ({ detail: { visit } }) => {
    if (visit.method !== 'get' || visit.url.pathname === window.location.pathname) return;
    window.location.assign(visit.url);
    return false;
});
const reload = () => window.location.reload();

onMounted(() => {
    if (!ready) return;
    ask();
    void check();
    void load();
});
onBeforeUnmount(() => {
    off();
    connection.value?.dispose();
});
onUnmounted(reload);

const install = 'sudo bash scripts/install-cli-agent.sh';
const problem = computed(() => (wait.value ? `Muitas senhas erradas. Espere ${clockOf(wait.value)} para tentar de novo.` : error.value));
</script>

<template>
    <Head title="CLI" />
    <SuperadminLayout title="CLI" description="O terminal do servidor do aplicativo, como root.">
        <UiCard v-if="state === 'shared'">
            <UiEmptyState title="Indisponível nesta hospedagem" description="A CLI precisa de um servidor próprio (VPS), com um serviço do ODSign instalado nele como root."><template #icon><Terminal :size="48" /></template></UiEmptyState>
        </UiCard>
        <UiCard v-else-if="!ready" :title="state === 'missing' ? 'Falta instalar a CLI no servidor' : 'A CLI do servidor é de outra versão'">
            <div class="space-y-6">
                <p>{{ state === 'missing' ? 'O terminal é aberto por um serviço que roda no próprio servidor, fora dos contêineres.' : 'O serviço instalado no servidor não é o desta versão do ODSign.' }} Como root, na pasta do ODSign, rode o instalador e siga o que ele mostrar no fim:</p>
                <UiCopyField :value="install" what="Comando" />
                <UiButton @click="reload">Conferir de novo</UiButton>
            </div>
        </UiCard>
        <div v-else class="space-y-6">
            <UiAlert v-if="fault" tone="warning" title="A CLI ainda não está pronta neste servidor">
                {{ fault }}
                <template #action><UiButton variant="text" @click="check">Conferir de novo</UiButton></template>
            </UiAlert>
            <UiCard>
                <UiEmptyState title="Terminal do servidor" description="Entre com a senha do root para abrir os terminais, em tela cheia. O que você deixar rodando continua no servidor e volta na próxima entrada.">
                    <template #icon><Terminal :size="48" /></template>
                    <UiButton variant="primary" @click="ask()">Entrar na CLI</UiButton>
                </UiEmptyState>
            </UiCard>
        </div>

        <UiModal v-model:open="asking" title="Entrar na CLI" size="sm" :dismissible="!busy">
            <form v-if="!session" :id="formId" class="space-y-6" @submit.prevent="enter">
                <UiAlert v-if="notice" tone="info">{{ notice }}</UiAlert>
                <UiAlert v-else-if="fault" tone="warning">{{ fault }}</UiAlert>
                <!-- Nenhum gerenciador de senhas deve guardar a senha do root: o campo não se apresenta como o de uma conta. -->
                <UiInput
                    :id="`${formId}-senha`"
                    v-model="password"
                    type="password"
                    label="Senha do root"
                    help="A do servidor, e não a do ODSign. Ela vai direto a ele e não fica guardada."
                    :error="problem"
                    autofocus
                    autocomplete="one-time-code"
                    autocapitalize="off"
                    spellcheck="false"
                    maxlength="1000"
                    data-1p-ignore
                    data-lpignore="true"
                    data-bwignore="true"
                    data-form-type="other"
                    :readonly="busy"
                />
            </form>
            <p v-else class="ods-modal-text">{{ notice || error }}</p>
            <template #footer>
                <UiButton variant="ghost" :disabled="busy" @click="asking = false">Cancelar</UiButton>
                <UiButton v-if="session" variant="primary" @click="reload">Entrar de novo no ODSign</UiButton>
                <UiButton v-else variant="primary" type="submit" :form="formId" :loading="busy" :disabled="!password || wait > 0">Entrar</UiButton>
            </template>
        </UiModal>
        <CliWorkspace v-if="connection" :connection="connection" @closed="closed" />
    </SuperadminLayout>
</template>
