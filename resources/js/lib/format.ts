const relativeTime = new Intl.RelativeTimeFormat(undefined, {
    numeric: 'auto',
});

const UNITS: [Intl.RelativeTimeFormatUnit, number][] = [
    ['day', 86_400],
    ['hour', 3_600],
    ['minute', 60],
    ['second', 1],
];

/** "3 minutes ago", "yesterday", ... */
export function timeAgo(iso: string, now: number = Date.now()): string {
    const seconds = Math.round((new Date(iso).getTime() - now) / 1000);

    for (const [unit, size] of UNITS) {
        if (Math.abs(seconds) >= size || unit === 'second') {
            return relativeTime.format(Math.round(seconds / size), unit);
        }
    }

    return '';
}

export function formatDateTime(iso: string): string {
    return new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

export function formatNumber(value: number): string {
    return value.toLocaleString();
}
