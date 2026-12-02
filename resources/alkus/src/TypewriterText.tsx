import { useEffect, useLayoutEffect, useMemo, useState, type ReactNode } from 'react';

export function TypewriterText({ text, render, onUpdate, onComplete }: {
  text: string;
  render: (value: string) => ReactNode;
  onUpdate: () => void;
  onComplete: () => void;
}) {
  const characters = useMemo(() => Array.from(text), [text]);
  const [reducedMotion] = useState(() => window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  const [visible, setVisible] = useState(() => reducedMotion ? characters.length : 0);

  useEffect(() => {
    if (reducedMotion) return;
    const duration = Math.min(3200, Math.max(280, characters.length * 9));
    const start = performance.now();
    let lastUpdate = start;
    let frame: number;

    function type(now: number) {
      const progress = Math.min(1, (now - start) / duration);
      if (progress === 1 || now - lastUpdate >= 32) {
        setVisible(Math.ceil(progress * characters.length));
        lastUpdate = now;
      }
      if (progress < 1) frame = window.requestAnimationFrame(type);
    }

    frame = window.requestAnimationFrame(type);
    return () => window.cancelAnimationFrame(frame);
  }, [characters.length, reducedMotion]);

  useLayoutEffect(() => {
    onUpdate();
    if (visible === characters.length) onComplete();
  }, [visible, characters.length, onUpdate, onComplete]);

  return <div inert aria-hidden="true">{render(characters.slice(0, visible).join(''))}</div>;
}
