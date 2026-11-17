import { http } from '@/lib/http';
import type { PickItem } from './RemotePicker.vue';

/** Contas pelo nome, e-mail de cobrança ou CPF/CNPJ (busca no servidor, para os seletores e filtros de conta). */
export const searchAccounts = (q: string) => http<PickItem[]>(route('superadmin.search.accounts', { q }));

/** Pessoas (a equipe primeiro) pelo nome, e-mail ou celular: o filtro Pessoa do Log de atividades. */
export const searchPeople = (q: string) => http<PickItem[]>(route('superadmin.search.people', { q }));

/** Conta já escolhida (id e nome vindos do servidor) no formato do seletor. */
export const picked = (id: number | string | null | undefined, name: string | null | undefined): PickItem | null => (id && name ? { id: Number(id), name } : null);
