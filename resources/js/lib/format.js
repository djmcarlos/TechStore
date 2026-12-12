/** Formata valores monetários e identificadores de forma consistente no painel. */
export function formatMoney(value) {
    return Number(value).toLocaleString('pt-PT', {
        style: 'currency',
        currency: 'EUR',
    });
}

export function shortId(value = '') {
    return value.slice(0, 8);
}

export const TERMINAL_ORDER_STATUSES = new Set(['confirmada', 'rejeitada', 'cancelada']);
