<script setup lang="ts">
import { computed, ref } from 'vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiField from '@/Components/ui/UiField.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSegmented from '@/Components/ui/UiSegmented.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import { fontOf, isMac, LINES, preferences, resetPreferences, SCROLLBACK, SIZES } from '@/lib/cli/preferences';
import { IDLE_MINUTES, KEEP_MINUTES } from '@/lib/cli/protocol';
import { minutesOf } from '@/lib/cli/text';
import { ansi, SCHEMES, schemeOf } from '@/lib/cli/themes';
import { useCli } from '@/lib/cli/workspace';
import { toast } from '@/lib/toast';

/** As preferências da CLI: valem na hora e ficam neste navegador; os tempos de bloqueio e de guarda vão ao servidor. */
const { ui } = useCli();
const scheme = computed(() => schemeOf(preferences.scheme));
const color = (index: number) => ({ color: ansi(scheme.value, index) });
const numbers = (list: number[], text: (value: number) => string) => list.map((value) => ({ value, label: text(value) }));
const sizes = Array.from({ length: SIZES.most - SIZES.least + 1 }, (_, i) => SIZES.least + i);

// Os avisos do navegador pedem a permissão dele na hora em que são ligados.
const asking = ref(false);
async function notify(on?: boolean) {
    if (on && 'Notification' in window && Notification.permission !== 'granted') {
        asking.value = true;
        const answer = await Notification.requestPermission();
        asking.value = false;
        if (answer !== 'granted') return toast('O navegador não deixou mostrar avisos. Libere nas permissões do site.', 'error');
    }
    preferences.notify = !!on;
}
</script>

<template>
    <UiDrawer v-model:open="ui.preferences" title="Preferências da CLI">
        <div class="space-y-10">
            <section class="space-y-6" aria-labelledby="cli-aparencia">
                <h3 id="cli-aparencia" class="ods-section-title">Aparência</h3>
                <pre class="ods-cli-sample" :style="{ background: scheme.background, color: scheme.foreground, fontFamily: fontOf(preferences), fontSize: `${preferences.size}px`, lineHeight: preferences.line * 1.3 }" aria-label="Amostra do tema"><b :style="color(2)">root@servidor</b>:<b :style="color(4)">/</b># ls -l
<span :style="color(4)">etc</span>  <span :style="color(6)">bin</span>  <span :style="color(2)">run.sh</span>  notas.txt
<span :style="color(1)">erro</span>  <span :style="color(3)">aviso</span>  <span :style="color(5)">0O 1lI</span></pre>
                <UiSelect v-model="preferences.scheme" label="Tema" :options="SCHEMES.map((s) => ({ value: s.key, label: s.label }))" />
                <div class="grid gap-6 sm:grid-cols-2">
                    <UiSelect v-model="preferences.font" label="Fonte" :options="[{ value: 'roboto', label: 'Roboto Mono' }, { value: 'system', label: 'A do sistema' }, { value: 'other', label: 'Outra, deste computador' }]" />
                    <UiInput v-if="preferences.font === 'other'" v-model="preferences.fontName" label="Nome da fonte" maxlength="80" placeholder="JetBrains Mono" autocomplete="off" spellcheck="false" />
                    <UiSelect v-model="preferences.size" label="Tamanho" :options="numbers(sizes, (v) => `${v} px`)" />
                    <UiSelect v-model="preferences.line" label="Altura da linha" :options="numbers(LINES, (v) => v.toLocaleString('pt-BR'))" />
                    <UiSelect v-model="preferences.contrast" label="Contraste mínimo" :options="[{ value: '1', label: 'As cores do tema' }, { value: '4.5', label: 'Legível (4,5)' }, { value: '7', label: 'Alto (7)' }]" />
                </div>
                <UiField label="Cursor"><UiSegmented v-model="preferences.cursor" label="Cursor" :options="[{ value: 'block', label: 'Bloco' }, { value: 'bar', label: 'Barra' }, { value: 'underline', label: 'Traço' }]" /></UiField>
                <UiSwitch v-model="preferences.blink" label="Cursor piscando" />
            </section>

            <section class="space-y-6" aria-labelledby="cli-uso">
                <h3 id="cli-uso" class="ods-section-title">Uso</h3>
                <UiField label="Os outros terminais abrem em"><UiSegmented v-model="preferences.folder" label="Pasta dos outros terminais" :options="[{ value: 'root', label: 'Raiz (/)' }, { value: 'same', label: 'Pasta em uso' }]" /></UiField>
                <UiField label="Botão direito do mouse"><UiSegmented v-model="preferences.rightClick" label="Botão direito do mouse" :options="[{ value: 'menu', label: 'Abre o menu' }, { value: 'paste', label: 'Copia ou cola' }]" /></UiField>
                <UiField label="Campainha do terminal"><UiSegmented v-model="preferences.bell" label="Campainha do terminal" :options="[{ value: 'visual', label: 'Pisca' }, { value: 'sound', label: 'Som' }, { value: 'off', label: 'Nada' }]" /></UiField>
                <UiSelect v-model="preferences.scrollback" label="Linhas guardadas para rolar" :options="numbers(SCROLLBACK, (v) => v.toLocaleString('pt-BR'))" />
                <UiSwitch v-model="preferences.copyOnSelect" label="Copiar ao selecionar" />
                <UiSwitch v-if="!isMac" v-model="preferences.windowsKeys" label="Ctrl+C copia e Ctrl+V cola" description="O Ctrl+C só copia com texto selecionado; sem seleção, interrompe o programa, como sempre." />
                <UiSwitch v-model="preferences.warnPaste" label="Perguntar antes de colar várias linhas" description="Só quando o programa em uso executaria cada linha na hora." />
                <UiSwitch v-model="preferences.marks" label="Marcar os comandos" description="Um ponto ao lado de cada comando diz se deu certo e abre as ações dele." />
                <UiSwitch :model-value="preferences.notify" :disabled="asking" label="Avisar quando um comando demorado terminar" description="Pelo navegador, com a CLI em segundo plano e a partir de 10 segundos." @update:model-value="notify" />
                <UiSwitch v-model="preferences.clipboard" label="Deixar os programas copiarem" description="O vim e o tmux do servidor podem escrever no que você copiou, sem nunca ler." />
                <UiSwitch v-model="preferences.images" label="Mostrar imagens no terminal" description="Nos formatos SIXEL e iTerm2." />
                <UiSwitch v-if="isMac" v-model="preferences.optionMeta" label="Usar a tecla ⌥ como Alt" />
                <UiSwitch v-model="preferences.reader" label="Leitor de tela" description="Deixa a saída acessível ao leitor de tela, com o terminal um pouco mais lento." />
                <UiSwitch v-model="preferences.gpu" label="Desenhar com a placa de vídeo" description="Desligue se o texto aparecer com falhas." />
            </section>

            <section class="space-y-6" aria-labelledby="cli-seguranca">
                <h3 id="cli-seguranca" class="ods-section-title">Tela e segurança</h3>
                <UiSelect v-model="preferences.idle" label="Bloquear sem uso por" help="Depois disso, a CLI pede a senha do root de novo. Os terminais continuam abertos." :options="numbers(IDLE_MINUTES, minutesOf)" />
                <UiSelect v-model="preferences.keep" label="Encerrar os terminais sem ninguém na CLI depois de" :options="numbers(KEEP_MINUTES, minutesOf)" />
                <UiSwitch v-model="preferences.fullscreen" label="Abrir em tela cheia" />
                <UiSwitch v-model="preferences.leave" label="Perguntar antes de fechar a página" description="Evita fechar a CLI sem querer com o Ctrl+W, que no terminal apaga uma palavra." />
            </section>
        </div>
        <template #footer>
            <UiButton variant="ghost" @click="resetPreferences()">Voltar ao padrão</UiButton>
            <UiButton variant="primary" @click="ui.preferences = false">Concluir</UiButton>
        </template>
    </UiDrawer>
</template>
