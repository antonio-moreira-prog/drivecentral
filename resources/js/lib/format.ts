const UNITS = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];

export function formatBytes(
    bytes: number | null | undefined,
    digits = 1,
): string {
    if (bytes === null || bytes === undefined || Number.isNaN(bytes)) {
        return '—';
    }

    let value = Math.max(0, bytes);
    let unit = 0;

    while (value >= 1024 && unit < UNITS.length - 1) {
        value /= 1024;
        unit++;
    }

    return `${value.toLocaleString('pt-BR', {
        maximumFractionDigits: unit === 0 ? 0 : digits,
    })} ${UNITS[unit]}`;
}

export function percent(part: number | null, total: number | null): number {
    if (!part || !total) {
        return 0;
    }

    return Math.min(100, Math.max(0, (part / total) * 100));
}

export function formatDate(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function relativeTime(iso: string | null | undefined): string {
    if (!iso) {
        return 'nunca';
    }

    const seconds = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
    const rtf = new Intl.RelativeTimeFormat('pt-BR', { numeric: 'auto' });

    if (Math.abs(seconds) < 60) return rtf.format(-seconds, 'second');
    if (Math.abs(seconds) < 3600)
        return rtf.format(-Math.round(seconds / 60), 'minute');
    if (Math.abs(seconds) < 86400)
        return rtf.format(-Math.round(seconds / 3600), 'hour');

    return rtf.format(-Math.round(seconds / 86400), 'day');
}
