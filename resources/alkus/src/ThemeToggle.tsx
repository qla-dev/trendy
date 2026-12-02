import { useEffect, useLayoutEffect, useState } from 'react';
import { Moon, Sun } from 'lucide-react';

type Theme = 'light' | 'dark';
const storageKey = 'orderflow.theme';
const systemDark = '(prefers-color-scheme: dark)';

function storedTheme(): Theme | null {
  try {
    const value = localStorage.getItem(storageKey);
    return value === 'dark' || value === 'light' ? value : null;
  } catch {
    return null;
  }
}

export function ThemeToggle() {
  const [preference, setPreference] = useState(storedTheme);
  const [system, setSystem] = useState<Theme>(() => matchMedia(systemDark).matches ? 'dark' : 'light');
  const theme = preference ?? system;
  const dark = theme === 'dark';
  const Icon = dark ? Sun : Moon;

  useEffect(() => {
    const query = matchMedia(systemDark);
    function update() { setSystem(query.matches ? 'dark' : 'light'); }
    query.addEventListener('change', update);
    update();
    return () => query.removeEventListener('change', update);
  }, []);

  useLayoutEffect(() => {
    document.documentElement.dataset.theme = theme;
  }, [theme]);

  function toggle() {
    const next = dark ? 'light' : 'dark';
    setPreference(next);
    try { localStorage.setItem(storageKey, next); } catch { /* Keep the choice for this screen. */ }
  }

  return (
    <button className="icon-button theme-toggle" type="button" aria-label="Tamna tema" aria-pressed={dark}
      title={dark ? 'Uključi svijetlu temu' : 'Uključi tamnu temu'} onClick={toggle}>
      <Icon size={19} aria-hidden="true" />
    </button>
  );
}
