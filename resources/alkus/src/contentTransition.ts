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
