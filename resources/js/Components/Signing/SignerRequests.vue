<script setup lang="ts">
import { ref } from 'vue';
import { CircleCheck, Upload, X } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import { bytes } from '@/lib/format';
import { http } from '@/lib/http';
import { toast } from '@/lib/toast';
import type { SignerFileInfo, SignerRequestInfo } from '@/types';

/**
 * Documentos pedidos pelo remetente, na janela que abre ao assinar (ou antes, pelo aviso no topo da página): cada um com
 * o botão de enviar (PDF, JPG ou PNG de até 10 MB, até 5 por documento; no celular, a câmera ou a galeria) e os arquivos
 * já enviados, que podem ser retirados até a assinatura.
 */
const props = defineProps<{ token: string }>();
const requests = defineModel<SignerRequestInfo[]>({ required: true });
/** Enviando ou retirando um arquivo (a janela espera para continuar). */
const busy = defineModel<boolean>('busy', { default: false });

const MAX_FILE_BYTES = 10 * 1024 * 1024;
const MAX_FILES = 5;
const inputs: Record<string, HTMLInputElement | null> = {};
const uploading = ref<string | null>(null);
const removing = ref<number | null>(null);

async function upload(q: SignerRequestInfo, list: FileList | null) {
    if (!list?.length) return;
    busy.value = true;
    try {
        for (const file of Array.from(list)) {
            if (file.size > MAX_FILE_BYTES) {
                toast(`${file.name}: o arquivo passa de 10 MB.`, 'error');
                continue;
            }
            if (q.files.length >= MAX_FILES) {
                toast(`Envie no máximo ${MAX_FILES} arquivos para cada documento.`, 'error');
                break;
            }
            uploading.value = q.id;
            const fd = new FormData();
            fd.append('request_id', q.id);
            fd.append('file', file);
            try {
                const res = await http<{ attachments: SignerRequestInfo[] }>(route('signing.attachments.store', props.token), 'POST', fd);
                requests.value = res.attachments;
                q = requests.value.find((x) => x.id === q.id) ?? q;
            } catch (e) {
                toast(`${file.name}: ${(e as Error).message}`, 'error');
            }
        }
    } finally {
        uploading.value = null;
        busy.value = false;
    }
}

async function remove(f: SignerFileInfo) {
    removing.value = f.id;
    busy.value = true;
    try {
        const res = await http<{ attachments: SignerRequestInfo[] }>(route('signing.attachments.destroy', [props.token, f.id]), 'DELETE');
        requests.value = res.attachments;
    } catch (e) {
        toast((e as Error).message, 'error');
    } finally {
        removing.value = null;
        busy.value = false;
    }
}
</script>

<template>
    <ul class="divide-y divide-linha-tabela">
        <li v-for="q in requests" :key="q.id" class="py-3 first:pt-0 last:pb-0">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-[12rem] flex-1">
                    <p class="flex items-center gap-1.5 font-medium">
                        <CircleCheck v-if="q.files.length" :size="18" filled class="shrink-0 text-success-600" aria-label="Enviado" />{{ q.name }}<span v-if="!q.required" class="text-xs font-normal text-ink-700">(opcional)</span>
                    </p>
                    <p v-if="q.help" class="text-sm text-ink-700">{{ q.help }}</p>
                </div>
                <UiButton :variant="q.files.length ? 'secondary' : 'primary'" :loading="uploading === q.id" :disabled="q.files.length >= MAX_FILES || (!!uploading && uploading !== q.id)" @click="inputs[q.id]?.click()">
                    <Upload v-if="uploading !== q.id" :size="20" aria-hidden="true" />{{ q.files.length ? 'Enviar mais um' : 'Enviar arquivo' }}
                </UiButton>
                <input
                    :ref="(el) => (inputs[q.id] = el as HTMLInputElement)"
                    type="file"
                    class="hidden"
                    accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                    multiple
                    :aria-label="`Arquivo de ${q.name}`"
                    @change="(ev) => { const t = ev.target as HTMLInputElement; upload(q, t.files).finally(() => (t.value = '')); }"
                />
            </div>
            <ul v-if="q.files.length" class="mt-2 space-y-1">
                <li v-for="f in q.files" :key="f.id" class="flex min-w-0 items-center gap-2 rounded-md bg-ink-050 py-1 pr-1 pl-3 text-sm">
                    <span class="min-w-0 truncate" v-tooltip.truncated="f.name">{{ f.name }}</span>
                    <span class="shrink-0 text-xs text-ink-700 tabular-nums">{{ bytes(f.size) }}</span>
                    <button
                        type="button"
                        class="ml-auto flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-ink-700 hover:bg-white hover:text-ink-900"
                        :disabled="removing === f.id"
                        :aria-label="`Retirar ${f.name}`"
                        v-tooltip="'Retirar'"
                        @click="remove(f)"
                    >
                        <X :size="18" />
                    </button>
                </li>
            </ul>
        </li>
    </ul>
</template>
