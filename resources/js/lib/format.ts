/** Fuso de exibição de todo o app (GMT-3). O backend envia ISO 8601 com fuso; datas puras vêm como aaaa-mm-dd. */
export const TZ = 'America/Sao_Paulo';
const DATE_ONLY = /^\d{4}-\d{2}-\d{2}$/;
const DATE_TIME = { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' } as const;
const dateFmt = new Intl.DateTimeFormat('pt-BR', { timeZone: TZ, day: '2-digit', month: '2-digit', year: 'numeric' });
const timeFmt = new Intl.DateTimeFormat('pt-BR', { timeZone: TZ, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
const timeSecFmt = new Intl.DateTimeFormat('pt-BR', { timeZone: TZ, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });

/** dd/mm/aaaa | HH:mm (24 h, GMT-3). Datas puras (vencimentos) não sofrem conversão de fuso. */
export function formatDate(iso: string | null | undefined, withTime = true): string {
    if (!iso) return '—';
    if (DATE_ONLY.test(iso)) {
        const [y, m, d] = iso.split('-');
        return `${d}/${m}/${y}`;
    }
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return '—';
    const date = dateFmt.format(d);
    return withTime ? `${date} | ${timeFmt.format(d)}` : date;
}

/**
 * Data e hora para usar dentro de uma frase ("Assinado em 11/11/2026 às 10:17"), sem a barra das tabelas. Com `tz`, no fuso
 * dado (a verificação pública usa o da trilha); o navegador que não o conhece mostra o de Brasília.
 */
export function formatDateTime(iso: string | null | undefined, tz: string = TZ): string {
    const s = formatDate(iso);
    if (!s.includes(' | ')) return s;
    if (tz !== TZ && iso) {
        try {
            return new Intl.DateTimeFormat('pt-BR', { ...DATE_TIME, timeZone: tz }).format(new Date(iso)).replace(/,?\s+/, ' às ');
        } catch {
            // fuso desconhecido
        }
    }
    return s.replace(' | ', ' às ');
}

/** HH:mm ou HH:mm:ss (24 h, GMT-3) a partir de Date, ISO ou timestamp em ms. */
export function formatTime(value: Date | string | number, seconds = false): string {
    const d = value instanceof Date ? value : new Date(value);
    return (seconds ? timeSecFmt : timeFmt).format(d);
}

/** Hoje em aaaa-mm-dd no fuso de exibição (padrão de campos type="date"). */
export function todayISO(): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
}

export function relativeTime(iso: string | null | undefined): string {
    if (!iso) return '';
    const diff = (Date.now() - new Date(iso).getTime()) / 1000;
    const rtf = new Intl.RelativeTimeFormat('pt-BR', { numeric: 'auto' });
    if (diff < 60) return 'agora mesmo';
    if (diff < 3600) return rtf.format(-Math.round(diff / 60), 'minute');
    if (diff < 86400) return rtf.format(-Math.round(diff / 3600), 'hour');
    if (diff < 2592000) return rtf.format(-Math.round(diff / 86400), 'day');
    return formatDate(iso, false);
}

export function money(v: number | string | null | undefined): string {
    return Number(v ?? 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export function bytes(n: number): string {
    if (n < 1024) return `${n} B`;
    if (n < 1048576) return `${(n / 1024).toFixed(0)} KB`;
    return `${(n / 1048576).toFixed(1)} MB`;
}

/** "2, 5 a 7 e 9": páginas em ordem, com as seguidas juntas (como Trail::pageList). */
export function pageList(pages: number[]): string {
    const runs: [number, number][] = [];
    for (const page of pages) {
        const last = runs[runs.length - 1];
        if (last && last[1] === page - 1) last[1] = page;
        else runs.push([page, page]);
    }
    const parts = runs.flatMap(([from, to]) => (to - from > 1 ? [`${from} a ${to}`] : from === to ? [`${from}`] : [`${from}`, `${to}`]));
    return parts.length > 1 ? `${parts.slice(0, -1).join(', ')} e ${parts[parts.length - 1]}` : (parts[0] ?? '');
}

/** As mesmas de User::initials(). O primeiro caractere inteiro: um emoji ocupa duas posições, e meio emoji não se grava. */
export function initials(name: string | null | undefined): string {
    const parts = (name ?? '').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return '?';
    const first = (word: string) => Array.from(word)[0];
    return (first(parts[0]) + (parts.length > 1 ? first(parts[parts.length - 1]) : '')).toUpperCase();
}

/** "9+" no contador (sino e botão da Ajuda). */
export function badgeLabel(n: number): string {
    return n > 9 ? '9+' : String(n);
}
