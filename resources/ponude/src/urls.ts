const cncBase = new URL(document.querySelector('base')?.href ?? '/ponude/', window.location.origin)

export const cncBasename = cncBase.pathname.replace(/\/$/, '')
export const enalogUrl = (path: string) => new URL('../' + path, cncBase).href
