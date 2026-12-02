import { useEffect, useRef, useState } from 'react';
import { Download, ExternalLink, FileText, Maximize2, Minimize2, X } from 'lucide-react';
import { scanSource, type ScanSummary } from './ScanHistory';

export function InvoiceOriginalPanel({ scan, onClose }: { scan: ScanSummary; onClose: () => void }) {
  const panel = useRef<HTMLElement>(null);
  const close = useRef<HTMLButtonElement>(null);
  const [zoomed, setZoomed] = useState(false);
  const source = scanSource(scan.id);
  const preview = source + '?preview=1';
  const pdf = scan.sourceMime === 'application/pdf';

  useEffect(() => {
    const element = panel.current;
    if (!element) return;
    element.showPopover();
    close.current?.focus();
    return () => { if (element.matches(':popover-open')) element.hidePopover(); };
  }, []);

  useEffect(() => {
    function handleEscape(event: KeyboardEvent) {
      if (event.key === 'Escape' && !event.defaultPrevented) onClose();
    }
    document.addEventListener('keydown', handleEscape);
    return () => document.removeEventListener('keydown', handleEscape);
  }, [onClose]);

  return <aside ref={panel} id="invoice-original-panel" popover="manual" className="invoice-original-panel" aria-labelledby="invoice-original-title">
    <header className="invoice-original-heading">
      <span className="record-icon"><FileText size={19} aria-hidden="true" /></span>
      <div>
        <h2 id="invoice-original-title">Originalni dokument</h2>
        <p className="muted" title={scan.sourceName}>{scan.sourceName}</p>
      </div>
      <button ref={close} type="button" className="icon-button theme-toggle" onClick={onClose} aria-label="Zatvori originalni dokument">
        <X size={18} aria-hidden="true" />
      </button>
    </header>
    <div className={`invoice-original-preview${zoomed ? ' is-zoomed' : ''}`}>
      {pdf ? <iframe src={preview} title="Pregled izvornog PDF dokumenta" />
        : <img src={preview} alt="Originalna faktura" />}
    </div>
    <footer className="invoice-original-actions">
      {!pdf && <button type="button" className="button secondary" aria-pressed={zoomed} onClick={() => setZoomed(!zoomed)}>
        {zoomed ? <Minimize2 size={16} /> : <Maximize2 size={16} />}
        {zoomed ? 'Prilagodi širini' : 'Povećaj'}
      </button>}
      <a className="button secondary" href={preview} target="_blank" rel="noopener noreferrer"><ExternalLink size={16} /> Otvori u novoj kartici</a>
      <a className="button primary" href={source}><Download size={16} /> Preuzmi</a>
    </footer>
  </aside>;
}
