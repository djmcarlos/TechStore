import React from 'react';

/** Cartão reutilizável para agrupar secções do painel com o mesmo cabeçalho. */
export default function Card({ title, action, children, className = '' }) {
    return (
        <section className={`rounded-2xl border border-slate-200 bg-white shadow-sm shadow-slate-200/50 ${className}`}>
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h2 className="text-sm font-semibold text-slate-900">{title}</h2>
                {action}
            </div>
            {children}
        </section>
    );
}
