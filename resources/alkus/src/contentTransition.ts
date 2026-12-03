import { useLayoutEffect, useRef, useState, type RefObject } from 'react';

export const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export function exitContent(panel: HTMLElement) {
  const { opacity, transform } = getComputedStyle(panel);
  return panel.animate([{ opacity, transform }, { opacity: 0, transform: 'translateY(-10px)' }],
    { duration: 200, easing: 'ease-in', fill: 'forwards' });
}

export function enterContent(panel: HTMLElement) {
  return panel.animate([{ opacity: 0, transform: 'translateY(10px)' }, { opacity: 1, transform: 'translateY(0)' }],
    { duration: 200, easing: 'ease-out' });
}

export function useDisplayedContent<T>(requested: T | null, panel: RefObject<HTMLElement | null>) {
  const [displayed, setDisplayed] = useState(requested);
  const entered = useRef(requested);

  useLayoutEffect(() => {
    if (displayed === requested) return;
    if (!panel.current || prefersReducedMotion()) {
      setDisplayed(requested);
      return;
    }
    const exit = exitContent(panel.current);
    exit.onfinish = () => setDisplayed(requested);
    return () => exit.cancel();
  }, [displayed, panel, requested]);

  useLayoutEffect(() => {
    if (entered.current === displayed) return;
    entered.current = displayed;
    if (!panel.current || prefersReducedMotion()) return;
    const enter = enterContent(panel.current);
    return () => enter.cancel();
  }, [displayed, panel]);

  return displayed;
}
