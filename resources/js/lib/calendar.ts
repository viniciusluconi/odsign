/** Operações sobre datas civis (aaaa-mm-dd), independentes do fuso horário do aparelho. */
export function calendarDay(year: number, month: number, day: number): Date {
    const result = new Date(0);
    result.setUTCFullYear(year, month, day);
    return result;
}

export function isoDay(day: Date): string {
    return day.toISOString().slice(0, 10);
}

export function parseDay(iso: string): Date | null {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return null;
    const [y, m, d] = iso.split('-').map(Number);
    const date = calendarDay(y, m - 1, d);
    return y > 0 && isoDay(date) === iso ? date : null;
}
