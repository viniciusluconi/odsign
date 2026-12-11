import type { Component } from 'vue';
import { IdCard, Link2, MailCheck, MessageSquareText, PenLine, ScanFace, WhatsApp } from '@/icons';
import type { AuthMethod } from '@/types';

export const AUTH_ICONS: Record<AuthMethod, Component> = {
    link: Link2,
    signature: PenLine,
    email: MailCheck,
    sms: MessageSquareText,
    whatsapp: WhatsApp,
    document: IdCard,
    selfie: ScanFace,
    whatsapp_sign: WhatsApp,
};
