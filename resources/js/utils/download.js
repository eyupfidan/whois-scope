export function downloadBlob(content, filename, type) {
    const blob = new Blob([content], { type });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 0);
}

export function downloadJson(data, filename) {
    downloadBlob(JSON.stringify(data, null, 2), filename, 'application/json');
}

const icsDate = (date) => date.toISOString().slice(0, 10).replace(/-/g, '');
const icsStamp = (date) => date.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');
const icsEscape = (text) => String(text).replace(/([,;\\])/g, '\\$1').replace(/\n/g, '\\n');

/**
 * All-day calendar event on the expiry date, with reminders 30 and 7 days before.
 */
export function downloadExpiryReminder({ domain, expiresAt, registrar }, { summary, description }) {
    const expires = new Date(expiresAt);
    const next = new Date(expires.getTime() + 86400000);

    const ics = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//whois-scope//expiry//EN',
        'CALSCALE:GREGORIAN',
        'BEGIN:VEVENT',
        `UID:${domain}-${icsDate(expires)}@whois-scope`,
        `DTSTAMP:${icsStamp(new Date())}`,
        `DTSTART;VALUE=DATE:${icsDate(expires)}`,
        `DTEND;VALUE=DATE:${icsDate(next)}`,
        `SUMMARY:${icsEscape(summary)}`,
        `DESCRIPTION:${icsEscape(description + (registrar ? `\n${registrar}` : ''))}`,
        'BEGIN:VALARM',
        'TRIGGER:-P30D',
        'ACTION:DISPLAY',
        `DESCRIPTION:${icsEscape(summary)}`,
        'END:VALARM',
        'BEGIN:VALARM',
        'TRIGGER:-P7D',
        'ACTION:DISPLAY',
        `DESCRIPTION:${icsEscape(summary)}`,
        'END:VALARM',
        'END:VEVENT',
        'END:VCALENDAR',
    ].join('\r\n');

    downloadBlob(ics, `${domain}-expiry.ics`, 'text/calendar');
}
