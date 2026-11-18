import type { Component } from 'vue';
import {
    AlarmClock,
    BadgePercent,
    Ban,
    BarChart3,
    Building2,
    CircleX,
    Clock,
    CreditCard,
    Eye,
    FileCheck,
    FileKey,
    FilePen,
    Info,
    Mail,
    MessageCircle,
    MessageSquareText,
    Package,
    PenLine,
    Plug,
    Receipt,
    Rocket,
    SearchCheck,
    Send,
    Trash2,
    TriangleAlert,
} from '@/icons';

/**
 * Ícone de cada tipo da central de notificações, pelo nome que vem do `NotificationCatalog` (o mesmo no sino, na página
 * Notificações e em Configurações › Preferências de notificação). Ícone novo no catálogo = mais uma linha aqui.
 */
const ICONS: Record<string, Component> = {
    AlarmClock,
    BadgePercent,
    Ban,
    BarChart3,
    Building2,
    CircleX,
    Clock,
    CreditCard,
    Eye,
    FileCheck,
    FileKey,
    FilePen,
    Info,
    Mail,
    MessageCircle,
    MessageSquareText,
    Package,
    PenLine,
    Plug,
    Receipt,
    Rocket,
    SearchCheck,
    Send,
    Trash2,
    TriangleAlert,
};

/** Ícones de situação vão preenchidos, na cor de feedback (design system, seção Ícones); os demais, em contorno. */
const SITUATION = new Set(['Ban', 'CircleX', 'Clock', 'TriangleAlert']);

export const notificationIcon = (name: string): Component => ICONS[name] ?? Info;
export const isSituationIcon = (name: string): boolean => SITUATION.has(name);
