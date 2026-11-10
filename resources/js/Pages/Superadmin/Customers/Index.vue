<script setup lang="ts">
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import CustomersHeader from '@/Components/Superadmin/CustomersHeader.vue';
import AccountsTab from '@/Components/Superadmin/AccountsTab.vue';
import UsersTab from '@/Components/Superadmin/UsersTab.vue';
import type { AccountRow, CustomerCan, CustomerKpis, Option, UserRow } from '@/Components/Superadmin/types';
import type { Paginated } from '@/types';

/** Clientes: uma página, duas abas (Contas | Usuários). Superadmins ficam em Equipe. */
defineProps<{
    tab: 'accounts' | 'users';
    kpis: CustomerKpis;
    can: CustomerCan;
    filters: any;
    counts: Record<string, number>;
    accounts?: Paginated<AccountRow> | Option[];
    plans?: Option[];
    users?: Paginated<UserRow>;
    roles?: Record<string, string>;
}>();
const accountsTab = ref<InstanceType<typeof AccountsTab> | null>(null);
const usersTab = ref<InstanceType<typeof UsersTab> | null>(null);
</script>

<template>
    <Head :title="tab === 'accounts' ? 'Clientes · Contas' : 'Clientes · Usuários'" />
    <SuperadminLayout title="Clientes">
        <template #actions>
            <UiButton v-if="tab === 'accounts'" variant="primary" @click="accountsTab?.create()"><Plus :size="16" />Nova conta</UiButton>
            <UiButton v-else variant="primary" @click="usersTab?.create()"><Plus :size="16" />Novo usuário</UiButton>
        </template>
        <CustomersHeader :kpis="kpis" :can="can" :tab="tab" />
        <AccountsTab v-if="tab === 'accounts'" ref="accountsTab" :accounts="accounts as Paginated<AccountRow>" :plans="plans ?? []" :filters="filters" :counts="counts" :can-users="can.users" />
        <UsersTab v-else ref="usersTab" :users="users!" :accounts="accounts as Option[]" :roles="roles ?? {}" :filters="filters" :counts="counts" :can-accounts="can.accounts" />
    </SuperadminLayout>
</template>
