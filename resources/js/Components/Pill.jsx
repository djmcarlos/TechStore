import React from 'react';

const TONE_CLASSES = {
    slate: 'bg-slate-100 text-slate-700',
    green: 'bg-emerald-50 text-emerald-700',
    red: 'bg-rose-50 text-rose-700',
    blue: 'bg-blue-50 text-blue-700',
};

/** Etiqueta reutilizável para apresentar estados e indicadores do serviço. */
export default function Pill({ children, tone = 'slate' }) {
    const toneClasses = TONE_CLASSES[tone] ?? TONE_CLASSES.slate;

    return (
        <span className={`inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold ${toneClasses}`}>
            <span className="size-1.5 rounded-full bg-current" />
            {children}
        </span>
    );
}
