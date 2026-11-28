const intlLocales = { en: 'en-GB', tr: 'tr-TR', es: 'es-ES', zh: 'zh-CN', ar: 'ar', pt: 'pt-BR', fr: 'fr-FR' };

export function intlLocale(locale) {
    return intlLocales[locale] ?? 'en-GB';
}

export function formatDate(value, locale, withTime = false) {
    if (! value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat(intlLocale(locale), withTime
        ? { dateStyle: 'medium', timeStyle: 'short' }
        : { dateStyle: 'medium' }).format(date);
}

export function relativeTime(value, locale) {
    const date = new Date(value);

    if (! value || Number.isNaN(date.getTime())) {
        return '';
    }

    const seconds = Math.round((date.getTime() - Date.now()) / 1000);
    const abs = Math.abs(seconds);
    const rtf = new Intl.RelativeTimeFormat(intlLocale(locale), { numeric: 'auto' });

    if (abs < 60) return rtf.format(seconds, 'second');
    if (abs < 3600) return rtf.format(Math.round(seconds / 60), 'minute');
    if (abs < 86400) return rtf.format(Math.round(seconds / 3600), 'hour');
    if (abs < 86400 * 45) return rtf.format(Math.round(seconds / 86400), 'day');
    if (abs < 86400 * 365) return rtf.format(Math.round(seconds / (86400 * 30)), 'month');

    return rtf.format(Math.round(seconds / (86400 * 365)), 'year');
}

export function daysBetween(from, to) {
    return Math.floor((new Date(to).getTime() - new Date(from).getTime()) / 86400000);
}
