<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Clock } from '@/icons';

/**
 * Emojis da caixa de mensagem do Chat, como no WhatsApp: abas por categoria e os usados por último (guardados só neste
 * navegador). Os emojis são texto: saem como a pessoa vê no celular, desenhados pela fonte de emojis do sistema.
 */
const emit = defineEmits<{ pick: [string]; close: [] }>();

const CATEGORIES = [
    {
        key: 'smileys',
        label: 'Smileys e pessoas',
        tab: '😀',
        emojis: '😀 😃 😄 😁 😆 😅 🤣 😂 🙂 🙃 😉 😊 😇 🥰 😍 🤩 😘 😗 😚 😙 😋 😛 😜 🤪 😝 🤑 🤗 🤭 🤫 🤔 🤐 🤨 😐 😑 😶 😏 😒 🙄 😬 😌 😔 😪 🤤 😴 😷 🤒 🤕 🤢 🤮 🥵 🥶 🥴 😵 🤯 🤠 🥳 😎 🤓 🧐 😕 😟 🙁 😮 😯 😲 😳 🥺 😦 😧 😨 😰 😥 😢 😭 😱 😖 😣 😞 😓 😩 😫 🥱 😤 😡 😠 🤬 😈 💀 💩 🤡 👻 👽 🤖 👋 🤚 🖐️ ✋ 🖖 👌 🤏 ✌️ 🤞 🤟 🤘 🤙 👈 👉 👆 👇 ☝️ 👍 👎 ✊ 👊 🤛 🤜 👏 🙌 👐 🤲 🤝 🙏 ✍️ 💪 👀 🧠 👶 🧒 👦 👧 🧑 👨 👩 🧓 👴 👵 🙋 🙆 🙅 🤷 🤦 💁 🙇 🧑‍💻 🧑‍💼',
    },
    {
        key: 'nature',
        label: 'Animais e natureza',
        tab: '🐻',
        emojis: '🐶 🐱 🐭 🐹 🐰 🦊 🐻 🐼 🐨 🐯 🦁 🐮 🐷 🐸 🐵 🐔 🐧 🐦 🐤 🦆 🦅 🦉 🐺 🐴 🦄 🐝 🐛 🦋 🐌 🐞 🐢 🐍 🐙 🐠 🐬 🐳 🦈 🌵 🎄 🌲 🌳 🌴 🌱 🌿 🍀 🍁 🍂 🌷 🌹 🌺 🌸 🌼 🌻 🌞 🌝 🌚 🌙 ⭐ ⚡ ☀️ ⛅ ☁️ 🌧️ ⛈️ 🌈 ❄️ ☃️ 💧 🌊',
    },
    {
        key: 'food',
        label: 'Comidas e bebidas',
        tab: '🍔',
        emojis: '🍏 🍎 🍐 🍊 🍋 🍌 🍉 🍇 🍓 🍒 🍑 🥭 🍍 🥥 🥝 🍅 🥑 🥦 🥕 🌽 🌶️ 🥔 🍞 🥐 🧀 🥚 🍳 🥞 🥓 🍗 🍖 🌭 🍔 🍟 🍕 🥪 🌮 🌯 🥗 🍝 🍜 🍣 🍱 🍤 🍙 🍚 🍦 🍩 🍪 🎂 🍰 🧁 🍫 🍬 🍭 🍯 ☕ 🍵 🧉 🥤 🍺 🍻 🥂 🍷 🍸 🍹',
    },
    {
        key: 'activities',
        label: 'Atividades',
        tab: '⚽',
        emojis: '⚽ 🏀 🏈 ⚾ 🎾 🏐 🏉 🎱 🏓 🏸 🥅 🏒 ⛳ 🏹 🎣 🥊 🥋 ⛸️ 🎿 🏂 🏋️ 🤸 🚴 🏊 🏄 🏆 🥇 🥈 🥉 🏅 🎖️ 🎗️ 🎫 🎟️ 🎭 🎨 🎬 🎤 🎧 🎼 🎹 🥁 🎷 🎺 🎸 🎻 🎲 🎯 🎳 🎮 🧩 🎉 🎊 🎈 🎁',
    },
    {
        key: 'travel',
        label: 'Viagens e lugares',
        tab: '🚗',
        emojis: '🚗 🚕 🚙 🚌 🚎 🏎️ 🚓 🚑 🚒 🚐 🚚 🚛 🚜 🛵 🏍️ 🚲 🛴 🚨 🚦 🚧 ⛽ 🚏 🗺️ 🗽 🏰 🏟️ 🎡 🎢 ⛲ 🏖️ 🏝️ 🏔️ ⛰️ 🌋 🏠 🏡 🏢 🏬 🏦 🏥 🏫 🏛️ ⛪ ✈️ 🛫 🛬 🚀 🚁 ⛵ 🚤 🚢 ⚓ 🌍 🌎 🌏 🧭',
    },
    {
        key: 'objects',
        label: 'Objetos',
        tab: '💡',
        emojis: '⌚ 📱 💻 ⌨️ 🖥️ 🖨️ 🖱️ 💾 💿 📷 📸 📹 🎥 📞 ☎️ 📺 📻 ⏰ ⏳ ⌛ 🔋 🔌 💡 🔦 💸 💵 💰 💳 💎 ⚖️ 🔧 🔨 🛠️ ⚙️ 🔩 🧰 💊 💉 🔑 🗝️ 🔒 🔓 🔐 📦 📫 📬 📮 ✉️ 📧 📨 📩 📤 📥 📝 ✏️ 🖊️ 🖋️ ✒️ 📎 🖇️ 📏 📐 ✂️ 📁 📂 🗂️ 📅 📆 🗓️ 📇 📈 📉 📊 📋 📄 📃 📑 🔖 🏷️ 📚 📖 📰 🔍 🔎 🧾 💼 🛒 🛎️',
    },
    {
        key: 'symbols',
        label: 'Símbolos',
        tab: '❤️',
        emojis: '❤️ 🧡 💛 💚 💙 💜 🖤 🤍 🤎 💔 ❣️ 💕 💞 💓 💗 💖 💘 💝 💯 💢 💥 💫 💦 💨 💬 💭 💤 ✨ 🌟 🔥 ✅ ☑️ ✔️ ❌ ❎ ➕ ➖ ❗ ❓ ⚠️ 🚫 ⛔ 🔴 🟠 🟡 🟢 🔵 🟣 ⚫ ⚪ 🔺 🔻 ▶️ ⏸️ ⏹️ 🔁 🔄 🆗 🆕 🆓 🔝 🔜 ℹ️ 📌 📍 🏁 🚩',
    },
].map((c) => ({ ...c, list: c.emojis.split(' ') }));

// Usados por último: só neste navegador (o armazenamento pode faltar em janela anônima).
const STORE = 'odsign.chat.emojis';
function readRecent(): string[] {
    try {
        const v = JSON.parse(localStorage.getItem(STORE) ?? '[]');
        return Array.isArray(v) ? v.filter((e) => typeof e === 'string').slice(0, 32) : [];
    } catch {
        return [];
    }
}
const recent = ref<string[]>(readRecent());
const active = ref(recent.value.length ? 'recent' : 'smileys');
const shown = computed(() => (active.value === 'recent' ? { label: 'Recentes', list: recent.value } : (CATEGORIES.find((c) => c.key === active.value) ?? CATEGORIES[0])));

function pick(emoji: string) {
    recent.value = [emoji, ...recent.value.filter((e) => e !== emoji)].slice(0, 32);
    try {
        localStorage.setItem(STORE, JSON.stringify(recent.value));
    } catch {
        // sem armazenamento: os recentes valem só até fechar a página
    }
    emit('pick', emoji);
}

// Fecha ao clicar fora (o botão que abre fica de fora: ele mesmo alterna) e com Esc.
const root = ref<HTMLElement | null>(null);
function onDoc(e: MouseEvent) {
    const t = e.target as HTMLElement;
    if (!root.value?.contains(t) && !t.closest('[data-emoji-toggle]')) emit('close');
}
function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape') {
        e.stopPropagation();
        emit('close');
    }
}
onMounted(() => {
    document.addEventListener('mousedown', onDoc);
    window.addEventListener('keydown', onKey, true);
});
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onDoc);
    window.removeEventListener('keydown', onKey, true);
});
</script>

<template>
    <div ref="root" class="w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-lg bg-surface-container shadow-md" role="dialog" aria-label="Emojis">
        <div class="flex border-b border-outline-variant px-1" role="tablist" aria-label="Categorias de emojis">
            <button
                type="button"
                role="tab"
                class="flex h-10 flex-1 items-center justify-center border-b-2 text-lg leading-none"
                :class="active === 'recent' ? 'border-primary text-on-surface' : 'border-transparent text-on-surface-variant'"
                :aria-selected="active === 'recent'"
                aria-label="Recentes"
                v-tooltip.bottom="'Recentes'"
                @click="active = 'recent'"
            >
                <Clock :size="20" />
            </button>
            <button
                v-for="c in CATEGORIES"
                :key="c.key"
                type="button"
                role="tab"
                class="flex h-10 flex-1 items-center justify-center border-b-2 text-lg leading-none"
                :class="active === c.key ? 'border-primary' : 'border-transparent opacity-60 hover:opacity-100'"
                :aria-selected="active === c.key"
                :aria-label="c.label"
                v-tooltip.bottom="c.label"
                @click="active = c.key"
            >
                {{ c.tab }}
            </button>
        </div>
        <p class="px-3 pt-2 pb-1 text-xs font-medium text-on-surface-variant">{{ shown.label }}</p>
        <div class="grid h-60 grid-cols-8 content-start gap-0.5 overflow-y-auto px-2 pb-2">
            <button v-for="e in shown.list" :key="e" type="button" class="flex h-9 w-full items-center justify-center rounded-md text-2xl leading-none hover:bg-surface-container-high" :aria-label="e" @click="pick(e)">{{ e }}</button>
            <p v-if="!shown.list.length" class="col-span-8 py-8 text-center text-sm text-on-surface-variant">Os emojis que você usar aparecem aqui.</p>
        </div>
    </div>
</template>
