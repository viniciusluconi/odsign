import type { Component } from 'vue';
import { CircleCheck, HardDrive, Send, Smartphone, Users } from '@/icons';
import WhatsAppIcon from '@/Components/icons/WhatsAppIcon.vue';

/** Ícone de cada limite ilimitado (cartão do plano e destaques de "Incluído em todos os planos"). */
const ICONS: Record<string, Component> = { envelopes: Send, users: Users, whatsapp: WhatsAppIcon, sms: Smartphone, storage: HardDrive };

export const planIcon = (key: string | null | undefined): Component => (key && ICONS[key]) || CircleCheck;
