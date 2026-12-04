<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { formatDate, money } from '@/lib/format';
import { http } from '@/lib/http';

interface Use { id: number; account: string; url: string | null; plan: string | null; discount?: number; value?: number; at: string | null }

/** Gaveta "Usos" do cupom: as contas que usaram (pagamento confirmado) e os pedidos aguardando pagamento, com o link para a conta. */
const props = defineProps<{ coupon: { id: number; code: string } | null }>();
const emit = defineEmits<{ close: [] }>();
const open = computed({ get: () => !!props.coupon, set: (v) => !v && emit('close') });
const used = ref<Use[]>([]);
const held = ref<Use[]>([]);
const loading = ref(false);
const failed = ref(false);
async function load() {
    const id = props.coupon?.id;
    if (!id) return;
    loading.value = true;
    failed.value = false;
    try {
        const data = await http<{ used: Use[]; held: Use[] }>(route('superadmin.coupons.redemptions', id));
        used.value = data.used;
        held.value = data.held;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
watch(() => props.coupon?.id, load);
</script>

<template>
    <UiDrawer v-model:open="open" :title="coupon ? `Usos · ${coupon.code}` : 'Usos'">
        <div v-if="loading" role="status" class="flex items-center gap-2 text-sm text-on-surface-variant"><UiSpinner size="sm" decorative />Carregando…</div>
        <div v-else-if="failed" class="space-y-3">
            <p class="text-sm text-danger-600">Não foi possível carregar os usos.</p>
            <UiButton size="sm" @click="load">Tentar de novo</UiButton>
        </div>
        <template v-else>
            <section class="mb-6" aria-label="Usos confirmados">
                <h3 class="mb-2 text-sm font-medium text-on-surface-variant">Confirmados ({{ used.length }})</h3>
                <ul v-if="used.length" class="divide-y divide-outline-variant">
                    <li v-for="u in used" :key="u.id" class="flex min-h-14 items-center justify-between gap-3 py-2">
                        <div class="min-w-0">
                            <Link v-if="u.url" :href="u.url" class="block truncate text-sm font-medium hover:underline">{{ u.account }}</Link>
                            <span v-else class="block truncate text-sm font-medium">{{ u.account }}</span>
                            <span class="block truncate text-xs text-on-surface-variant">{{ [u.plan, u.at ? `em ${formatDate(u.at, false)}` : null].filter(Boolean).join(' · ') }}</span>
                        </div>
                        <span class="shrink-0 text-right text-xs text-on-surface-variant tabular-nums">−{{ money(u.discount) }}<span class="block">{{ money(u.value) }}/ciclo</span></span>
                    </li>
                </ul>
                <p v-else class="text-sm text-on-surface-variant">Ninguém usou este cupom ainda.</p>
            </section>
            <section v-if="held.length" aria-label="Aguardando pagamento">
                <h3 class="mb-1 text-sm font-medium text-on-surface-variant">Aguardando pagamento ({{ held.length }})</h3>
                <p class="ods-help mb-2">Cada pedido segura uma vaga do limite por até 7 dias; o uso só conta com o pagamento.</p>
                <ul class="divide-y divide-outline-variant">
                    <li v-for="h in held" :key="h.id" class="flex min-h-14 items-center gap-3 py-2">
                        <div class="min-w-0">
                            <Link v-if="h.url" :href="h.url" class="block truncate text-sm font-medium hover:underline">{{ h.account }}</Link>
                            <span v-else class="block truncate text-sm font-medium">{{ h.account }}</span>
                            <span class="block truncate text-xs text-on-surface-variant">{{ [h.plan, h.at ? `pedido em ${formatDate(h.at, false)}` : null].filter(Boolean).join(' · ') }}</span>
                        </div>
                    </li>
                </ul>
            </section>
        </template>
    </UiDrawer>
</template>
