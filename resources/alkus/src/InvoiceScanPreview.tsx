import { useEffect, useRef, useState } from 'react';
import { FileText } from 'lucide-react';
import type { PDFDocumentLoadingTask, RenderTask } from 'pdfjs-dist';

export function InvoiceScanPreview({ file }: { file: File }) {
  const pdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
  const canvas = useRef<HTMLCanvasElement>(null);
  const [imageUrl, setImageUrl] = useState<string>();
  const [state, setState] = useState<'loading' | 'ready' | 'unavailable'>('loading');

  useEffect(() => {
    if (!pdf) {
      const url = URL.createObjectURL(file);
      setImageUrl(url);
      return () => URL.revokeObjectURL(url);
    }

    let disposed = false;
    let loading: PDFDocumentLoadingTask | undefined;
    let rendering: RenderTask | undefined;
    async function renderFirstPage() {
      const [{ loadPreviewPdf }, data] = await Promise.all([
        import('./pdfScanPreview'), file.arrayBuffer(),
      ]);
      if (disposed) return;
      loading = loadPreviewPdf(data);
      const document = await loading.promise;
      const page = await document.getPage(1);
      const target = canvas.current;
      if (!target || disposed) return;
      const original = page.getViewport({ scale: 1 });
      const viewport = page.getViewport({ scale: Math.min(2, 1600 / Math.max(original.width, original.height)) });
      target.width = Math.ceil(viewport.width);
      target.height = Math.ceil(viewport.height);
      rendering = page.render({ canvas: target, viewport });
      await rendering.promise;
      if (!disposed) setState('ready');
    }
    void renderFirstPage().catch(() => { if (!disposed) setState('unavailable'); });

    return () => {
      disposed = true;
      rendering?.cancel();
      void loading?.destroy().catch(() => {});
    };
  }, [file, pdf]);

  return <div className="invoice-scan-preview">
    <div className="invoice-scan-sheet">
      {pdf ? <canvas ref={canvas} role="img" aria-label="Prva stranica originalne fakture" hidden={state !== 'ready'} />
        : imageUrl && <img src={imageUrl} alt="Originalna faktura" hidden={state !== 'ready'}
          onLoad={() => setState('ready')} onError={() => setState('unavailable')} />}
      {state !== 'ready' && <div className="invoice-scan-preview-status">
        <FileText size={28} aria-hidden="true" />
        <span>{state === 'loading' ? 'Učitavanje pregleda…' : 'Pregled originala nije dostupan.'}</span>
      </div>}
      {state !== 'unavailable' && <span className="invoice-scan-beam" aria-hidden="true" />}
    </div>
  </div>;
}
