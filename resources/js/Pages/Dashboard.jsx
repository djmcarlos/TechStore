import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { Head } from '@inertiajs/react';
import Card from '../Components/Card';
import Pill from '../Components/Pill';
import usePersistedTheme from '../hooks/usePersistedTheme';
import { API, apiPost, apiRequest } from '../lib/api';
import { formatMoney, shortId, TERMINAL_ORDER_STATUSES } from '../lib/format';

const statusStyles = {
    pendente: 'bg-slate-100 text-slate-700 ring-slate-200',
    reservada: 'bg-blue-50 text-blue-700 ring-blue-200',
    confirmada: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    rejeitada: 'bg-rose-50 text-rose-700 ring-rose-200',
    em_compensacao: 'bg-amber-50 text-amber-800 ring-amber-200',
    cancelada: 'bg-violet-50 text-violet-700 ring-violet-200',
};

export default function Dashboard({ mode = 'hybrid' }) {
    const [darkMode, setDarkMode] = usePersistedTheme();
    const [catalog, setCatalog] = useState([]);
    const [orders, setOrders] = useState([]);
    const [stock, setStock] = useState([]);
    const [invoices, setInvoices] = useState([]);
    const [health, setHealth] = useState(null);
    const [fault, setFault] = useState('off');
    const [sku, setSku] = useState('');
    const [quantity, setQuantity] = useState(1);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');

    const refresh = useCallback(async () => {
        try {
            const [catalogData, healthData, orderData, stockData, invoiceData, faultData] = await Promise.all([
                apiRequest(API.orders, '/catalogo'),
                apiRequest(API.orders, '/health'),
                apiRequest(API.orders, '/orders?limit=25'),
                apiRequest(API.warehouse, '/stock'),
                apiRequest(API.billing, '/invoices'),
                apiRequest(API.billing, '/admin/fault'),
            ]);
            const detailData = await Promise.all(orderData.map((order) => apiRequest(API.orders, `/orders/${order.id}`)));
            setCatalog(catalogData);
            setSku((current) => current || catalogData[0]?.sku || '');
            setHealth(healthData);
            setOrders(detailData);
            setStock(stockData);
            setInvoices(invoiceData.slice(-10).reverse());
            setFault(faultData.mode);
            setError('');
        } catch (reason) {
            setError(`A aguardar pelos serviços: ${reason.message}`);
        }
    }, []);

    useEffect(() => {
        refresh();
        const timer = window.setInterval(refresh, 1500);
        return () => window.clearInterval(timer);
    }, [refresh]);

    const metrics = useMemo(() => ({
        total: orders.length,
        confirmed: orders.filter((order) => order.status === 'confirmada').length,
        pending: orders.filter((order) => !TERMINAL_ORDER_STATUSES.has(order.status)).length,
        invoices: invoices.length,
    }), [orders, invoices]);

    // Uniformiza o estado visual das ações e evita repetir o mesmo tratamento de erros.
    async function runAction(action, successMessage, onError) {
        setBusy(true);
        setMessage('');
        setError('');
        try {
            await action();
            setMessage(successMessage);
        } catch (reason) {
            setError(reason.message);
            await onError?.();
        } finally {
            setBusy(false);
        }
    }

    async function createOrder(amount = Number(quantity)) {
        if (!sku || !Number.isInteger(amount) || amount < 1) return;

        await runAction(async () => {
            await apiPost(API.orders, '/orders', { customer: 'cliente-demo', items: [{ sku, quantity: amount }] });
            await refresh();
        }, amount === 1 ? 'Encomenda submetida.' : `${amount} encomendas submetidas.`);
    }

    async function burst() {
        await runAction(async () => {
            await Promise.all(Array.from({ length: 10 }, () => apiPost(API.orders, '/orders', {
                customer: 'cliente-demo', items: [{ sku, quantity: 1 }],
            })));
            await refresh();
        }, 'Foram submetidas 10 encomendas em simultâneo.');
    }

    async function toggleFault() {
        const next = fault === 'fail' ? 'off' : 'fail';
        await runAction(async () => {
            await apiPost(API.billing, '/admin/fault', { mode: next });
            setFault(next);
        }, next === 'fail' ? 'Falha de emissão ativada.' : 'Emissão de faturas normalizada.', refresh);
    }

    async function resetAll() {
        if (!window.confirm('Repor o stock e apagar encomendas, reservas e faturas?')) return;

        await runAction(async () => {
            await Promise.all([
                apiPost(API.orders, '/admin/reset'),
                apiPost(API.warehouse, '/admin/reset'),
                apiPost(API.billing, '/admin/reset'),
            ]);
            await refresh();
        }, 'Dados de demonstração repostos.');
    }

    return <>
        <Head title="Painel" />
        <div className="min-h-screen">
            <header className="border-b border-slate-200 bg-white">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-5 py-5 lg:px-8">
                    <div className="flex items-center gap-3">
                        <div className="grid size-11 place-items-center rounded-2xl bg-slate-950 text-lg font-black text-white">T</div>
                        <div><p className="text-lg font-bold tracking-tight">TechStore</p><p className="text-xs text-slate-500">Integração de encomendas</p></div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <button type="button" onClick={() => setDarkMode((current) => !current)} aria-pressed={darkMode} className="rounded-xl border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                            {darkMode ? '☀️ Modo claro' : '🌙 Modo escuro'}
                        </button>
                        <Pill tone={mode === 'hybrid' ? 'blue' : 'slate'}>{mode === 'hybrid' ? 'Híbrido · REST + eventos' : 'Síncrono · REST'}</Pill>
                        <Pill tone={mode === 'sync' || health?.brokerConnected ? 'green' : 'red'}>{mode === 'sync' ? 'Broker não utilizado' : health?.brokerConnected ? 'Broker ligado' : 'Broker indisponível'}</Pill>
                        <Pill tone={fault === 'fail' ? 'red' : 'green'}>{fault === 'fail' ? 'Falha de faturação ativa' : 'Faturação normal'}</Pill>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-7xl space-y-6 px-5 py-7 lg:px-8">
                {(error || message) && <div role="status" className={`rounded-xl border px-4 py-3 text-sm ${error ? 'border-rose-200 bg-rose-50 text-rose-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800'}`}>{error || message}</div>}

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['Encomendas recentes', metrics.total, 'Registos carregados'],
                        ['Confirmadas', metrics.confirmed, 'Reserva e fatura concluídas'],
                        ['Em processamento', metrics.pending, 'Estados ainda não terminais'],
                        ['Faturas recentes', metrics.invoices, 'Últimos documentos emitidos'],
                    ].map(([label, value, note]) => <div key={label} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm shadow-slate-200/40">
                        <p className="text-sm font-medium text-slate-500">{label}</p><p className="mt-3 text-3xl font-bold tracking-tight">{value}</p><p className="mt-1 text-xs text-slate-400">{note}</p>
                    </div>)}
                </div>

                <div className="grid gap-6 lg:grid-cols-[350px_minmax(0,1fr)]">
                    <div className="space-y-6">
                        <Card title="Criar encomenda">
                            <div className="space-y-4 p-5">
                                <label className="block"><span className="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-500">Produto</span>
                                    <select value={sku} onChange={(event) => setSku(event.target.value)} className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-100">
                                        {catalog.map((product) => <option key={product.sku} value={product.sku}>{product.nome} · {formatMoney(product.preco)}</option>)}
                                    </select>
                                </label>
                                <label className="block"><span className="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-500">Quantidade</span>
                                    <input type="number" min="1" value={quantity} onChange={(event) => setQuantity(Number(event.target.value))} className="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-100" />
                                </label>
                                <button disabled={busy || !catalog.length} onClick={() => createOrder()} className="w-full rounded-xl bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-50">Submeter encomenda</button>
                                <button disabled={busy || !sku} onClick={burst} className="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50">Criar 10 em simultâneo</button>
                                <p className="text-xs leading-5 text-slate-500">O envio simultâneo permite observar a reserva atómica do stock.</p>
                            </div>
                        </Card>

                        <Card title="Stock disponível">
                            <div className="divide-y divide-slate-100">
                                {stock.map((item) => {
                                    const product = catalog.find((entry) => entry.sku === item.sku);
                                    return <div key={item.sku} className="flex items-center justify-between px-5 py-3.5">
                                        <div><p className="text-sm font-semibold">{product?.nome || item.sku}</p><p className="text-xs text-slate-500">{item.sku}</p></div>
                                        <span className={`rounded-lg px-2.5 py-1 text-sm font-bold tabular-nums ${item.quantity < 5 ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-700'}`}>{item.quantity}</span>
                                    </div>;
                                })}
                            </div>
                        </Card>

                        <Card title="Controlos da demonstração">
                            <div className="space-y-3 p-5">
                                <button disabled={busy} onClick={toggleFault} className="w-full rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm font-semibold text-amber-900 hover:bg-amber-100 disabled:opacity-50">{fault === 'fail' ? 'Repor emissão de faturas' : 'Simular falha de faturação'}</button>
                                <button disabled={busy} onClick={resetAll} className="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50">Repor dados de demonstração</button>
                                <p className="text-xs leading-5 text-slate-500">Para indisponibilidade total de um serviço ou do broker, usa <code className="rounded bg-slate-100 px-1 py-0.5">docker compose stop</code>.</p>
                            </div>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card title="Encomendas" action={<span className="text-xs text-slate-500">Atualização automática</span>}>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[690px] text-left text-sm">
                                    <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th className="px-5 py-3 font-semibold">Encomenda</th><th className="px-5 py-3 font-semibold">Produtos</th><th className="px-5 py-3 text-right font-semibold">Total</th><th className="px-5 py-3 font-semibold">Estado</th><th className="px-5 py-3 font-semibold">Percurso</th></tr></thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {orders.map((order) => <tr key={order.id} className="align-top hover:bg-slate-50/70">
                                            <td className="whitespace-nowrap px-5 py-4"><span className="font-mono text-xs font-semibold text-slate-600">{shortId(order.id)}</span><p className="mt-1 text-xs text-slate-400">{new Date(order.createdAt).toLocaleTimeString('pt-PT')}</p></td>
                                            <td className="px-5 py-4 text-slate-600">{order.items.map((item) => `${item.quantity}× ${item.sku}`).join(', ')}</td>
                                            <td className="whitespace-nowrap px-5 py-4 text-right font-medium tabular-nums">{formatMoney(order.total)}</td>
                                            <td className="px-5 py-4"><span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${statusStyles[order.status] || statusStyles.pendente}`}>{order.status.replace('_', ' ')}</span>{order.reason && <p className="mt-1 max-w-36 text-xs text-rose-700">{order.reason}</p>}</td>
                                            <td className="min-w-52 px-5 py-4"><div className="flex flex-wrap items-center gap-1 text-[11px] text-slate-500">{order.history.map((entry, index) => <React.Fragment key={`${entry.status}-${entry.at}`}><span className="font-medium text-slate-700">{entry.status.replace('_', ' ')}</span>{index < order.history.length - 1 && <span className="text-slate-300">→</span>}</React.Fragment>)}</div></td>
                                        </tr>)}
                                        {!orders.length && <tr><td colSpan="5" className="px-5 py-12 text-center text-sm text-slate-400">Ainda não existem encomendas.</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        </Card>

                        <Card title="Faturas emitidas">
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[450px] text-left text-sm">
                                    <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th className="px-5 py-3 font-semibold">Encomenda</th><th className="px-5 py-3 font-semibold">Fatura</th><th className="px-5 py-3 text-right font-semibold">Total</th></tr></thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {invoices.map((invoice) => <tr key={invoice.invoiceId}><td className="px-5 py-3.5 font-mono text-xs text-slate-600">{shortId(invoice.orderId)}</td><td className="px-5 py-3.5 font-mono text-xs text-slate-600">{shortId(invoice.invoiceId)}</td><td className="px-5 py-3.5 text-right font-medium tabular-nums">{formatMoney(invoice.total)}</td></tr>)}
                                        {!invoices.length && <tr><td colSpan="3" className="px-5 py-8 text-center text-sm text-slate-400">Ainda não foram emitidas faturas.</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                    </div>
                </div>
                <footer className="pb-3 text-center text-xs text-slate-400">TechStore · Prova de conceito de integração híbrida</footer>
            </main>
        </div>
    </>;
}
