import type { Component } from 'vue';
import { WhatsApp as WhatsAppIcon, CircleCheck, HardDrive, Send, MessageSquareText, Users } from '@/icons';

/** Ícone de cada limite ilimitado (cartão do plano e destaques de "Incluído em todos os planos"). */
const ICONS: Record<string, Component> = { envelopes: Send, users: Users, whatsapp: WhatsAppIcon, sms: MessageSquareText, storage: HardDrive };

export const planIcon = (key: string | null | undefined): Component => (key && ICONS[key]) || CircleCheck;
