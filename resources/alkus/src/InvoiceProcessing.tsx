import { useEffect, useRef, useState } from 'react';
import { Check, LoaderCircle } from 'lucide-react';

export type ScanPhase = 'uploading' | 'reading' | 'checking';

const steps = [
  'Učitavanje dokumenta',
  'Priprema dokumenta',
  'Prepoznavanje sadržaja',
  'Klasifikacija stavki',
  'Ekstrakcija podataka',
  'Provjera rezultata',
];

// The extraction request returns a draft at the end. Only upload reports measured progress.
const estimatedStageStarts = [0, 2000, 5000, 9000];

export function InvoiceProcessing({ phase, uploadProgress }: { phase: ScanPhase; uploadProgress: number }) {
  const [elapsed, setElapsed] = useState(0);
  const stepsRow = useRef<HTMLOListElement>(null);

  useEffect(() => {
    if (phase !== 'reading') return;
    const started = performance.now();
    const timer = window.setInterval(() => setElapsed(performance.now() - started), 250);
    return () => window.clearInterval(timer);
  }, [phase]);

  const uploading = phase === 'uploading';
  const step = uploading ? 0 : phase === 'checking' ? steps.length - 1
    : estimatedStageStarts.filter((start) => elapsed >= start).length;
  const progress = uploading ? uploadProgress * .15 : phase === 'checking' ? 100
    : Math.min(88, 15 + elapsed / 130);

  useEffect(() => {
    const row = stepsRow.current;
    const current = row?.querySelector('[aria-current="step"]');
    if (!row || !current) return;
    const visible = row.getBoundingClientRect();
    const target = current.getBoundingClientRect();
    const offset = target.right > visible.right ? target.right - visible.right : Math.min(0, target.left - visible.left);
    if (offset) row.scrollBy({ left: offset, behavior: 'auto' });
  }, [step]);

  return <section className="invoice-processing" data-step={step} aria-label="Status obrade">
    <div className="invoice-processing-heading">
      <strong role="status">{steps[step]}</strong>
      {uploading && <span className="muted" aria-hidden="true">{uploadProgress}%</span>}
    </div>
    <div className="invoice-processing-track" role="progressbar" aria-label={uploading ? 'Učitavanje dokumenta' : 'AI obrada'}
      aria-valuenow={uploading ? uploadProgress : undefined}>
      <span className="invoice-processing-fill" style={{ width: `${progress}%` }} />
    </div>
    <ol className="invoice-processing-steps" ref={stepsRow} tabIndex={0} aria-label="Koraci obrade">
      {steps.map((label, index) => {
        const complete = index < step;
        const current = index === step;
        return <li key={label} data-step={index} className={complete ? 'is-complete' : current ? 'is-active' : undefined}
          aria-current={current ? 'step' : undefined}>
          {label}
          <span className="invoice-processing-state">
            {complete ? <><Check size={12} aria-hidden="true" /><span className="visually-hidden">Završeno</span></>
              : current ? <><LoaderCircle size={12} className="invoice-processing-icon" aria-hidden="true" />U toku</>
                : 'Čeka'}
          </span>
        </li>;
      })}
    </ol>
  </section>;
}
