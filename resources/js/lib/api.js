/**
 * Centraliza os endereços e pedidos HTTP usados pelo painel.
 * As respostas são lidas como JSON e os erros da API são convertidos em mensagens úteis.
 */
const host = typeof window === 'undefined' ? 'localhost' : window.location.hostname;
const protocol = typeof window === 'undefined' ? 'http:' : window.location.protocol;

export const API = Object.freeze({
    orders: `${protocol}//${host}:3001`,
    warehouse: `${protocol}//${host}:3002`,
    billing: `${protocol}//${host}:3003`,
});

export async function apiRequest(baseUrl, path, options = {}) {
    const response = await fetch(`${baseUrl}${path}`, {
        ...options,
        headers: {
            Accept: 'application/json',
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...options.headers,
        },
    });
    const body = await response.json().catch(() => ({}));

    if (!response.ok) {
        throw new Error(body.error || `Pedido falhou (${response.status})`);
    }

    return body;
}

export function apiPost(baseUrl, path, body = {}) {
    return apiRequest(baseUrl, path, {
        method: 'POST',
        body: JSON.stringify(body),
    });
}
