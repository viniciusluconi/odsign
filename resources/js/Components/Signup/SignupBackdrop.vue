<script setup lang="ts">
import AppLogo from '@/Components/AppLogo.vue';

/**
 * Fundo das etapas 2 e 3 do cadastro: o app (menu, cabeçalho, faixa de boas-vindas e cartões) desfocado e
 * escurecido, como o "blurred home" do trial do DocuSign. Puramente decorativo (sem dados, sem foco).
 */
defineProps<{ appName: string; name?: string | null }>();
const nav = [64, 88, 72, 56, 80, 60];
const rows = [3, 4];
</script>

<template>
    <div class="pointer-events-none fixed inset-0 overflow-hidden select-none" aria-hidden="true">
        <div class="flex h-full scale-105 blur-[6px]">
            <aside class="hidden w-64 shrink-0 flex-col border-r border-ink-100 bg-white md:flex">
                <div class="flex h-16 items-center px-5"><AppLogo :name="appName" size="lg" /></div>
                <div class="space-y-1 px-3">
                    <div v-for="(w, i) in nav" :key="i" class="flex items-center gap-3 rounded-sm px-3 py-2.5" :class="{ 'bg-accent-100': i === 0 }">
                        <span class="h-4 w-4 rounded-sm bg-ink-100" />
                        <span class="h-3 rounded-full bg-ink-100" :style="{ width: `${w}px` }" />
                    </div>
                </div>
            </aside>
            <div class="flex min-w-0 flex-1 flex-col bg-white">
                <header class="flex h-16 items-center gap-3 border-b border-ink-100 px-6">
                    <span class="h-9 w-72 max-w-[50%] rounded-sm bg-ink-050" />
                    <span class="ml-auto h-9 w-9 rounded-full bg-accent-100" />
                </header>
                <section class="bg-brand-950 px-8 py-10">
                    <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-6">
                        <p class="text-[32px] leading-10 text-white">Bem-vindo(a){{ name ? `, ${name}` : '' }}</p>
                        <div class="flex gap-3">
                            <span class="h-12 w-56 rounded-sm bg-accent-300" />
                            <span class="h-12 w-40 rounded-sm border border-white/60" />
                        </div>
                    </div>
                </section>
                <div class="mx-auto grid grid-cols-1 w-full max-w-6xl gap-6 px-8 py-8 lg:grid-cols-3">
                    <div class="space-y-6 lg:col-span-2">
                        <div v-for="(n, c) in rows" :key="c" class="rounded-lg border border-ink-100 bg-white">
                            <div class="border-b border-ink-100 px-5 py-4"><span class="block h-4 w-32 rounded-full bg-ink-100" /></div>
                            <div v-for="r in n" :key="r" class="flex items-center gap-3 border-b border-ink-100 px-5 py-4 last:border-b-0">
                                <span class="h-10 w-10 rounded-full bg-accent-100" />
                                <span class="flex-1 space-y-2">
                                    <span class="block h-3 w-2/3 rounded-full bg-ink-100" />
                                    <span class="block h-3 w-1/3 rounded-full bg-ink-050" />
                                </span>
                                <span class="h-8 w-20 rounded-sm bg-ink-050" />
                            </div>
                        </div>
                    </div>
                    <div class="h-fit rounded-lg border border-ink-100 bg-white p-5">
                        <span class="block h-4 w-28 rounded-full bg-ink-100" />
                        <div v-for="i in 3" :key="i" class="mt-5 flex items-center justify-between">
                            <span class="h-3 w-36 rounded-full bg-ink-100" />
                            <span class="h-6 w-6 rounded-sm bg-accent-100" />
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="absolute inset-0 bg-brand-950/45" />
    </div>
</template>
