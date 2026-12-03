import { getDocument, GlobalWorkerOptions } from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

const packagedFiles = import.meta.glob<string>([
  '../node_modules/pdfjs-dist/{cmaps,standard_fonts}/*.{bcmap,pfb,ttf,otf}',
  '../node_modules/pdfjs-dist/wasm/{jbig2,openjpeg,qcms_bg}.wasm',
], {
  eager: true, import: 'default', query: '?url',
});
const directories: Record<string, string> = { cMapUrl: 'cmaps', standardFontDataUrl: 'standard_fonts', wasmUrl: 'wasm' };

class PreviewPdfAssets {
  async fetch({ kind, filename }: { kind: string; filename: string }) {
    const path = packagedFiles[`../node_modules/pdfjs-dist/${directories[kind]}/${filename}`];
    if (!path) throw new Error('PDF asset is unavailable.');
    const response = await fetch(path);
    if (!response.ok) throw new Error('PDF asset could not be loaded.');
    return new Uint8Array(await response.arrayBuffer());
  }
}

export function loadPreviewPdf(data: ArrayBuffer) {
  GlobalWorkerOptions.workerSrc = workerUrl;
  return getDocument({ data, BinaryDataFactory: PreviewPdfAssets, useWorkerFetch: false, stopAtErrors: true });
}
