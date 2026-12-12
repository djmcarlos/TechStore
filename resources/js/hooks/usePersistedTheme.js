import { useEffect, useState } from 'react';

const THEME_STORAGE_KEY = 'techstore-theme';

/** Mantém a classe do tema sincronizada com a preferência guardada no navegador. */
export default function usePersistedTheme() {
    const [isDark, setIsDark] = useState(() => {
        if (typeof window === 'undefined') return false;

        try {
            return window.localStorage.getItem(THEME_STORAGE_KEY) === 'dark';
        } catch {
            return false;
        }
    });

    useEffect(() => {
        document.documentElement.classList.toggle('dark', isDark);

        try {
            window.localStorage.setItem(THEME_STORAGE_KEY, isDark ? 'dark' : 'light');
        } catch {
            // O tema continua funcional mesmo quando o navegador bloqueia o armazenamento local.
        }
    }, [isDark]);

    return [isDark, setIsDark];
}
