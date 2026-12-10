import { useLanguage } from "../i18n"
import { useEffect, useRef, useState, type CSSProperties, type PointerEvent } from "react"
import { defaultPdfTemplate, getPdfTemplate, savePdfTemplate, type PdfTemplate } from "../services/pdfTemplates"
import "./PdfDesigner.css"

type ElementKey = keyof PdfTemplate["elements"]
const elementLabels: Record<ElementKey, string> = { header: "Zaglavlje", customer: "Podaci kupca", table: "Tabela pozicija", totals: "Ukupna vrijednost", footer: "Podnožje" }

export default function PdfDesigner() {
  const { t } = useLanguage()

  const [template, setTemplate] = useState<PdfTemplate>(defaultPdfTemplate)
  const [selected, setSelected] = useState<ElementKey>("header")
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [message, setMessage] = useState("")
  const pageRef = useRef<HTMLDivElement>(null)
  const dragRef = useRef<{ key: ElementKey; x: number; y: number; originX: number; originY: number } | null>(null)

  useEffect(() => { getPdfTemplate().then(setTemplate).catch((e) => setMessage(e instanceof Error ? e.message : "Učitavanje nije uspjelo.")).finally(() => setLoading(false)) }, [])
  const patch = <K extends keyof PdfTemplate>(key: K, value: PdfTemplate[K]) => setTemplate((current) => ({ ...current, [key]: value }))
  const moveStart = (key: ElementKey, event: PointerEvent<HTMLDivElement>) => {
    if (!pageRef.current) return
    const rect = pageRef.current.getBoundingClientRect()
    const pos = template.elements[key]
    dragRef.current = { key, x: event.clientX, y: event.clientY, originX: pos.x, originY: pos.y }
    setSelected(key)
    event.currentTarget.setPointerCapture(event.pointerId)
    void rect
  }
  const move = (event: PointerEvent<HTMLDivElement>) => {
    const drag = dragRef.current
    if (!drag || !pageRef.current) return
    const rect = pageRef.current.getBoundingClientRect()
    const scale = rect.width / 780
    const dx = (event.clientX - drag.x) / scale
    const dy = (event.clientY - drag.y) / scale
    setTemplate((current) => ({ ...current, elements: { ...current.elements, [drag.key]: { x: Math.round(drag.originX + dx), y: Math.round(drag.originY + dy) } } }))
  }
  const moveEnd = () => { dragRef.current = null }
  const styleFor = (key: ElementKey): CSSProperties => ({ transform: `translate(${template.elements[key].x}px, ${template.elements[key].y}px)`, outline: selected === key ? "2px solid #2563eb" : "1px dashed #94a3b8" })
  const save = async () => { setSaving(true); setMessage(""); try { await savePdfTemplate(template); setMessage("Šablon je uspješno sačuvan. Novi PDF dokumenti koristit će ovaj dizajn.") } catch (e) { setMessage(e instanceof Error ? e.message : "Čuvanje nije uspjelo.") } finally { setSaving(false) } }
  if (loading) return <div className="pdf-designer-page"><p>{t("Učitavanje PDF dizajnera...")}</p></div>

  return <div className="pdf-designer-page">
    <div className="pdf-designer-heading"><div><h1>{t("PDF Designer")}</h1><p>{t("Uredi izgled ponude i pregledaj promjene prije čuvanja.")}</p></div><div className="pdf-designer-actions"><button className="secondary-button" onClick={() => setTemplate(defaultPdfTemplate)}>{t("Vrati originalni dizajn")}</button><button className="primary-button" onClick={() => void save()} disabled={saving}>{saving ? t("Čuvanje...") : t("Sačuvaj dizajn")}</button></div></div>
    {message && <div className="pdf-designer-message">{message}</div>}
    <div className="pdf-designer-workspace">
      <aside className="pdf-designer-panel"><h3>{t("Postavke stranice")}</h3>
        <label>{t("Naziv šablona")}<input value={template.name} onChange={e => patch("name", e.target.value)} /></label>
        <label>{t("Orijentacija")}<select value={template.pageOrientation} onChange={e => patch("pageOrientation", e.target.value as PdfTemplate["pageOrientation"])}><option value="landscape">{t("A4 vodoravno")}</option><option value="portrait">{t("A4 uspravno")}</option></select></label>
        <label>{t("Margina (mm)")}<input type="number" min="4" max="30" value={template.pageMargin} onChange={e => patch("pageMargin", Number(e.target.value))} /></label>
        <label>{t("Font")}<select value={template.fontFamily} onChange={e => patch("fontFamily", e.target.value)}><option>{t("Arial")}</option><option>{t("Helvetica")}</option><option>{t("Verdana")}</option><option>{t("Tahoma")}</option><option>{t("Georgia")}</option></select></label>
        <label>{t("Veličina fonta (pt)")}<input type="number" min="7" max="16" value={template.fontSize} onChange={e => patch("fontSize", Number(e.target.value))} /></label>
        <h3>{t("Boje")}</h3>
        <label>{t("Glavna boja")}<input type="color" value={template.primaryColor} onChange={e => patch("primaryColor", e.target.value)} /></label>
        <label>{t("Boja teksta")}<input type="color" value={template.textColor} onChange={e => patch("textColor", e.target.value)} /></label>
        <label>{t("Zaglavlje tabele")}<input type="color" value={template.tableHeaderColor} onChange={e => patch("tableHeaderColor", e.target.value)} /></label>
        <label>{t("Linije tabele")}<input type="color" value={template.borderColor} onChange={e => patch("borderColor", e.target.value)} /></label>
        <h3>{t("Kolone i elementi")}</h3>
        {([["showPosition", "Broj pozicije"], ["showCode", "Šifra"], ["showName", "Naziv"], ["showQuantity", "Količina"], ["showTierQuantity", "Količina staffel"], ["showUnitPrice", "Cijena po komadu"], ["showTotal", "Ukupno"], ["showCustomerInquiry", "Broj upita kupca"], ["showPositionCount", "Broj pozicija"], ["showTotalBox", "Ukupna vrijednost"], ["showFooter", "Podnožje"]] as const).map(([key, label]) => <label className="pdf-check" key={key}><input type="checkbox" checked={template[key]} onChange={e => patch(key, e.target.checked)} />{label}</label>)}
        <label>{t("Tekst podnožja")}<textarea rows={3} value={template.footerText} onChange={e => patch("footerText", e.target.value)} /></label>
        <h3>{t("Odabrani element:")}{" "}{t(elementLabels[selected])}</h3><p className="pdf-hint">{t("Element možeš pomjerati mišem na pregledu. Za precizno podešavanje koristi X/Y.")}</p>
        <div className="pdf-xy"><label>{t("X (px)")}<input type="number" value={template.elements[selected].x} onChange={e => patch("elements", { ...template.elements, [selected]: { ...template.elements[selected], x: Number(e.target.value) } })} /></label><label>{t("Y (px)")}<input type="number" value={template.elements[selected].y} onChange={e => patch("elements", { ...template.elements, [selected]: { ...template.elements[selected], y: Number(e.target.value) } })} /></label></div>
      </aside>
      <section className="pdf-preview-area"><div className="pdf-preview-toolbar"><strong>{t("Pregled A4 dokumenta")}</strong><span>{t("Povuci elemente mišem da promijeniš raspored")}</span></div>
        <div className={`pdf-preview-page ${template.pageOrientation}`} ref={pageRef} style={{ fontFamily: template.fontFamily, color: template.textColor, fontSize: `${template.fontSize}px`, padding: `${template.pageMargin * 2}px` }}>
          <div className="preview-draggable preview-header" style={styleFor("header")} onPointerDown={e => moveStart("header", e)} onPointerMove={move} onPointerUp={moveEnd}><b style={{ color: template.primaryColor, fontSize: 25 }}>{t("PONUDA")}</b><strong style={{ color: template.primaryColor }}>{t("TG-2026-001")}</strong><small>{t("TRENDY GERMANY GMBH · LOGO / PODACI FIRME")}</small></div>
          <div className="preview-draggable preview-customer" style={styleFor("customer")} onPointerDown={e => moveStart("customer", e)} onPointerMove={move} onPointerUp={moveEnd}><b>{t("KUPAC")}</b><div>{t("Primjer kupca GmbH")}</div><small>{t("Adresa kupca · Datum ponude · Broj upita")}</small></div>
          <div className="preview-draggable preview-table" style={styleFor("table")} onPointerDown={e => moveStart("table", e)} onPointerMove={move} onPointerUp={moveEnd}><table><thead style={{ background: template.tableHeaderColor }}><tr>{template.showPosition && <th>{t("Br.")}</th>}{template.showCode && <th>{t("Šifra")}</th>}{template.showName && <th>{t("Naziv")}</th>}{template.showQuantity && <th>{t("Količina")}</th>}{template.showTierQuantity && <th>{t("Staffel")}</th>}{template.showUnitPrice && <th>{t("Cijena")}</th>}{template.showTotal && <th>{t("Ukupno")}</th>}</tr></thead><tbody><tr>{template.showPosition && <td>001</td>}{template.showCode && <td>123456</td>}{template.showName && <td>{t("Primjer CNC pozicije")}</td>}{template.showQuantity && <td>10</td>}{template.showTierQuantity && <td>10</td>}{template.showUnitPrice && <td>25,00 €</td>}{template.showTotal && <td>250,00 €</td>}</tr><tr>{template.showPosition && <td>002</td>}{template.showCode && <td>654321</td>}{template.showName && <td>{t("Druga pozicija")}</td>}{template.showQuantity && <td>5</td>}{template.showTierQuantity && <td>5</td>}{template.showUnitPrice && <td>18,00 €</td>}{template.showTotal && <td>90,00 €</td>}</tr></tbody></table></div>
          {template.showTotalBox && <div className="preview-draggable preview-totals" style={styleFor("totals")} onPointerDown={e => moveStart("totals", e)} onPointerMove={move} onPointerUp={moveEnd}>{t("UKUPNA VRIJEDNOST")}{" "}<b>340,00 €</b></div>}
          {template.showFooter && <div className="preview-draggable preview-footer" style={styleFor("footer")} onPointerDown={e => moveStart("footer", e)} onPointerMove={move} onPointerUp={moveEnd}>{template.footerText || "Cijene su izražene u EUR."}</div>}
        </div>
      </section>
    </div>
  </div>
}
