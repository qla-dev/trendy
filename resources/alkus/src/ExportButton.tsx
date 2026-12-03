import { useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Download, FileSpreadsheet, FileText, Table2, X } from 'lucide-react';
import { ApiError } from './api';
import { downloadTable, type ExportData, type ExportFormat } from './tableExport';

const formats = [
  { id: 'csv', label: 'CSV', extension: '.csv', icon: Table2 },
  { id: 'xlsx', label: 'Excel', extension: '.xlsx', icon: FileSpreadsheet },
  { id: 'pdf', label: 'PDF', extension: '.pdf', icon: FileText },
] as const;

type ExportSource = {
  title: string; filename: string;
  getData: (signal: AbortSignal) => ExportData | Promise<ExportData>;
};

function ExportPanel({ id, title, filename, getData, onClose }: ExportSource & { id: string; onClose: () => void }) {
  const panel = useRef<HTMLDialogElement>(null);
  const request = useRef<AbortController | null>(null);
  const [busy, setBusy] = useState<ExportFormat>();
  const [error, setError] = useState('');

  useEffect(() => {
    panel.current?.showModal();
    return () => request.current?.abort();
  }, []);

  async function select(format: ExportFormat) {
    if (request.current) return;
    const controller = new AbortController();
    request.current = controller;
    setBusy(format);
    setError('');
    try {
      const data = await getData(controller.signal);
      if (controller.signal.aborted) return;
      if (!data.rows.length) {
        setError('Nema podataka za izvoz.');
        return;
      }
      await downloadTable(format, filename, title, data, controller.signal);
    } catch (failure) {
      if (!controller.signal.aborted) setError(failure instanceof ApiError ? failure.message : 'Izvoz trenutno nije dostupan.');
    } finally {
      request.current = null;
      if (!controller.signal.aborted) setBusy(undefined);
    }
  }

  return createPortal(<dialog id={id} className="record-export-panel" aria-labelledby={id + '-title'} ref={panel}
    onClose={onClose} onClick={(event) => { if (event.target === event.currentTarget) panel.current?.close(); }}>
    <div className="record-export-layout">
      <header className="record-export-heading">
        <span className="record-icon"><Download size={19} aria-hidden="true" /></span>
        <div><h2 id={id + '-title'}>Izvoz</h2><p className="muted">{title}</p></div>
        <button className="icon-button theme-toggle" type="button" aria-label="Zatvori izvoz" onClick={() => panel.current?.close()}>
          <X size={18} aria-hidden="true" />
        </button>
      </header>
      <div className="record-export-options" aria-busy={Boolean(busy)}>
        {formats.map(({ id: format, label, extension, icon: Icon }) => <button type="button" key={format}
          className="record-export-option" disabled={Boolean(busy)} onClick={() => void select(format)}>
          <Icon size={20} aria-hidden="true" />
          <span><strong>{label}</strong><small>{busy === format ? 'Priprema izvoza…' : extension}</small></span>
          <Download size={16} aria-hidden="true" />
        </button>)}
        {error && <p className="notice" role="alert">{error}</p>}
      </div>
    </div>
  </dialog>, document.body);
}

export function ExportButton({ disabled = false, ...source }: ExportSource & { disabled?: boolean }) {
  const [open, setOpen] = useState(false);
  const id = useId();
  return <>
    <button className="button secondary" type="button" disabled={disabled} aria-haspopup="dialog"
      aria-expanded={open} aria-controls={open ? id : undefined} onClick={() => setOpen(true)}>
      <Download size={17} aria-hidden="true" />Izvoz
    </button>
    {open && <ExportPanel {...source} id={id} onClose={() => setOpen(false)} />}
  </>;
}
