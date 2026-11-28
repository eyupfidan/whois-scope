/**
 * EPP status codes (RFC 5731 / ICANN) normalised to their camelCase code,
 * so "client transfer prohibited", "clientTransferProhibited" and
 * "clientTransferProhibited https://icann.org/epp#…" all resolve the same.
 */
const KNOWN = [
    'ok', 'active', 'inactive',
    'addPeriod', 'autoRenewPeriod', 'renewPeriod', 'transferPeriod', 'redemptionPeriod', 'pendingRestore',
    'pendingCreate', 'pendingDelete', 'pendingRenew', 'pendingTransfer', 'pendingUpdate',
    'clientDeleteProhibited', 'clientHold', 'clientRenewProhibited', 'clientTransferProhibited', 'clientUpdateProhibited',
    'serverDeleteProhibited', 'serverHold', 'serverRenewProhibited', 'serverTransferProhibited', 'serverUpdateProhibited',
];

const byLower = Object.fromEntries(KNOWN.map((code) => [code.toLowerCase(), code]));

export function eppCode(state) {
    const head = String(state).split(/\s+https?:\/\//i)[0].trim();
    const compact = head.replace(/[\s_-]+/g, '').toLowerCase();

    return byLower[compact] ?? null;
}

export function eppUrl(code) {
    return `https://icann.org/epp#${code}`;
}

/** Locks set by the registrar or registry that protect the domain. */
export function isLock(code) {
    return /Prohibited$/.test(code ?? '');
}

/** States that mean the domain is not resolving or is being deleted. */
export function isAlarming(code) {
    return ['clientHold', 'serverHold', 'redemptionPeriod', 'pendingDelete', 'inactive'].includes(code);
}
