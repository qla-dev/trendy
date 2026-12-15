import { useLanguage } from "../i18n"
import { useEffect, useRef, useState, type CSSProperties, type PointerEvent } from "react"
import {
  createPdfTemplateId,
  defaultPdfTemplate,
  getPdfTemplateCatalog,
  savePdfTemplateCatalog,
  type PdfColumnKey,
  type PdfTemplate,
  type SavedPdfTemplate,
} from "../services/pdfTemplates"
import "./PdfDesigner.css"

type ElementKey = keyof PdfTemplate["elements"]
const elementLabels: Record<ElementKey, string> = {
  header: "Zaglavlje",
  customer: "Podaci kupca",
  table: "Tabela pozicija",
  totals: "Ukupna vrijednost",
  footer: "Podnožje",
}

const columnControls: Array<{ key: PdfColumnKey; showKey: keyof PdfTemplate; label: string }> = [
  { key: "position", showKey: "showPosition", label: "Broj pozicije" },
  { key: "code", showKey: "showCode", label: "Šifra" },
  { key: "name", showKey: "showName", label: "Naziv" },
  { key: "quantity", showKey: "showQuantity", label: "Količina" },
  { key: "tierQuantity", showKey: "showTierQuantity", label: "Količina staffel" },
  { key: "unitPrice", showKey: "showUnitPrice", label: "Cijena po komadu" },
  { key: "total", showKey: "showTotal", label: "Ukupno" },
  { key: "comment", showKey: "showComment", label: "Komentar" },
]

function templateConfig(template: SavedPdfTemplate): PdfTemplate {
  const { id: _id, ...config } = template
  return config
}

export default function PdfDesigner() {
  const { t } = useLanguage()
  const [templates, setTemplates] = useState<SavedPdfTemplate[]>([])
  const [defaultTemplateId, setDefaultTemplateId] = useState("")
  const [selectedTemplateId, setSelectedTemplateId] = useState("")
  const [template, setTemplate] = useState<PdfTemplate>(defaultPdfTemplate)
  const [selected, setSelected] = useState<ElementKey>("header")
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [message, setMessage] = useState("")
  const [messageIsError, setMessageIsError] = useState(false)
  const pageRef = useRef<HTMLDivElement>(null)
  const dragRef = useRef<{ key: ElementKey; x: number; y: number; originX: number; originY: number } | null>(null)

  useEffect(() => {
    getPdfTemplateCatalog()
      .then((catalog) => {
        setTemplates(catalog.templates)
        setDefaultTemplateId(catalog.defaultTemplateId)
        setSelectedTemplateId(catalog.defaultTemplateId)
        const current = catalog.templates.find((item) => item.id === catalog.defaultTemplateId) || catalog.templates[0]
        if (current) setTemplate(templateConfig(current))
      })
      .catch((error) => {
        setMessage(error instanceof Error ? error.message : t("Učitavanje nije uspjelo."))
        setMessageIsError(true)
      })
      .finally(() => setLoading(false))
  }, [t])

  const patch = <K extends keyof PdfTemplate>(key: K, value: PdfTemplate[K]) => {
    setTemplate((current) => ({ ...current, [key]: value }))
    setMessage("")
  }

  const moveStart = (key: ElementKey, event: PointerEvent<HTMLDivElement>) => {
    const pos = template.elements[key]
    dragRef.current = { key, x: event.clientX, y: event.clientY, originX: pos.x, originY: pos.y }
    setSelected(key)
    event.currentTarget.setPointerCapture(event.pointerId)
  }

  const move = (event: PointerEvent<HTMLDivElement>) => {
    const drag = dragRef.current
    if (!drag || !pageRef.current) return
    const rect = pageRef.current.getBoundingClientRect()
    const scale = rect.width / (template.pageOrientation === "landscape" ? 780 : 550)
    const dx = (event.clientX - drag.x) / scale
    const dy = (event.clientY - drag.y) / scale
    setTemplate((current) => ({
      ...current,
      elements: {
        ...current.elements,
        [drag.key]: { x: Math.round(drag.originX + dx), y: Math.round(drag.originY + dy) },
      },
    }))
  }

  const moveEnd = () => { dragRef.current = null }
  const styleFor = (key: ElementKey): CSSProperties => ({
    transform: `translate(${template.elements[key].x}px, ${template.elements[key].y}px)`,
    outline: selected === key ? "2px solid #2563eb" : "1px dashed #94a3b8",
  })
  const selectedIsSaved = templates.some((item) => item.id === selectedTemplateId)

  const startNewTemplate = () => {
    setSelectedTemplateId("")
    setTemplate({ ...defaultPdfTemplate, name: "" })
    setSelected("header")
    setMessage("")
  }

  const chooseTemplate = (id: string) => {
    const selectedTemplate = templates.find((item) => item.id === id)
    if (!selectedTemplate) return
    setSelectedTemplateId(id)
    setTemplate(templateConfig(selectedTemplate))
    setMessage("")
  }

  const save = async (saveAsNew = false) => {
    const name = template.name.trim()
    if (!name) {
      setMessage(t("Unesi naziv šablona."))
      setMessageIsError(true)
      return
    }

    setSaving(true)
    setMessage("")
    try {
      const id = !saveAsNew && selectedIsSaved ? selectedTemplateId : createPdfTemplateId()
      const savedTemplate: SavedPdfTemplate = { ...template, name, id }
      const nextTemplates = templates.some((item) => item.id === id)
        ? templates.map((item) => item.id === id ? savedTemplate : item)
        : [...templates, savedTemplate]
      const nextDefaultId = defaultTemplateId || id
      await savePdfTemplateCatalog({ templates: nextTemplates, defaultTemplateId: nextDefaultId })
      setTemplates(nextTemplates)
      setDefaultTemplateId(nextDefaultId)
      setSelectedTemplateId(id)
      setTemplate(templateConfig(savedTemplate))
      setMessage(saveAsNew || !selectedIsSaved ? t("Šablon je sačuvan kao novi.") : t("Šablon je uspješno sačuvan."))
      setMessageIsError(false)
    } catch (error) {
      setMessage(error instanceof Error ? error.message : t("Čuvanje nije uspjelo."))
      setMessageIsError(true)
    } finally {
      setSaving(false)
    }
  }

  const setAsDefault = async () => {
    if (!selectedIsSaved) return
    if (!template.name.trim()) {
      setMessage(t("Unesi naziv šablona."))
      setMessageIsError(true)
      return
    }
    const savedTemplate: SavedPdfTemplate = { ...template, name: template.name.trim(), id: selectedTemplateId }
    const nextTemplates = templates.map((item) => item.id === selectedTemplateId ? savedTemplate : item)
    setSaving(true)
    setMessage("")
    try {
      await savePdfTemplateCatalog({ templates: nextTemplates, defaultTemplateId: selectedTemplateId })
      setTemplates(nextTemplates)
      setDefaultTemplateId(selectedTemplateId)
      setTemplate(templateConfig(savedTemplate))
      setMessage(t("Podrazumijevani šablon je promijenjen."))
      setMessageIsError(false)
    } catch (error) {
      setMessage(error instanceof Error ? error.message : t("Čuvanje nije uspjelo."))
      setMessageIsError(true)
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <div className="pdf-designer-page"><p>{t("Učitavanje PDF dizajnera...")}</p></div>

  const visibleColumns = columnControls.filter((column) => Boolean(template[column.showKey]))
  const visibleWidthTotal = visibleColumns.reduce((sum, column) => sum + Math.max(1, template.columnWidths[column.key]), 0)
  const widthFor = (key: PdfColumnKey) => `${Math.max(1, template.columnWidths[key]) / visibleWidthTotal * 100}%`

  return <div className="pdf-designer-page">
    <div className="pdf-designer-heading">
      <div>
        <h1>{t("PDF Designer")}</h1>
        <p>{t("Uredi izgled ponude i pregledaj promjene prije čuvanja.")}</p>
      </div>
      <div className="pdf-designer-actions">
        <button className="secondary-button" onClick={startNewTemplate}>{t("Novi šablon")}</button>
        <button className="secondary-button" onClick={() => { setTemplate({ ...defaultPdfTemplate, name: template.name }); setMessage("") }}>{t("Vrati originalni dizajn")}</button>
        <button className="secondary-button" onClick={() => void setAsDefault()} disabled={saving || !selectedIsSaved || defaultTemplateId === selectedTemplateId}>
          {defaultTemplateId === selectedTemplateId ? t("Podrazumijevani") : t("Postavi kao podrazumijevani")}
        </button>
        <button className="secondary-button" onClick={() => void save(true)} disabled={saving}>{t("Sačuvaj kao novi")}</button>
        <button className="primary-button" onClick={() => void save()} disabled={saving}>
          {saving ? t("Čuvanje...") : t("Sačuvaj dizajn")}
        </button>
      </div>
    </div>
    {message && <div className={`pdf-designer-message${messageIsError ? " is-error" : ""}`} role={messageIsError ? "alert" : "status"}>{message}</div>}

    <div className="pdf-designer-workspace">
      <aside className="pdf-designer-panel">
        <h3>{t("Moji šabloni")}</h3>
        <label>{t("Odaberi šablon")}
          <select value={selectedTemplateId} onChange={(event) => chooseTemplate(event.target.value)}>
            <option value="" disabled>{t("Novi šablon")}</option>
            {templates.map((item) => <option key={item.id} value={item.id}>{item.name}{item.id === defaultTemplateId ? ` · ${t("Podrazumijevani")}` : ""}</option>)}
          </select>
        </label>
        <label>{t("Naziv šablona")}<input value={template.name} onChange={(event) => patch("name", event.target.value)} /></label>

        <h3>{t("Postavke stranice")}</h3>
        <label>{t("Orijentacija")}<select value={template.pageOrientation} onChange={(event) => patch("pageOrientation", event.target.value as PdfTemplate["pageOrientation"])}><option value="landscape">{t("A4 vodoravno")}</option><option value="portrait">{t("A4 uspravno")}</option></select></label>
        <label>{t("Margina (mm)")}<input type="number" min="4" max="30" value={template.pageMargin} onChange={(event) => patch("pageMargin", Number(event.target.value))} /></label>
        <label>{t("Font")}<select value={template.fontFamily} onChange={(event) => patch("fontFamily", event.target.value)}><option>Arial</option><option>Helvetica</option><option>Verdana</option><option>Tahoma</option><option>Georgia</option></select></label>
        <label>{t("Veličina fonta (pt)")}<input type="number" min="7" max="16" value={template.fontSize} onChange={(event) => patch("fontSize", Number(event.target.value))} /></label>
        <label>{t("Poravnanje naslova")}<select value={template.titleAlignment} onChange={(event) => patch("titleAlignment", event.target.value as PdfTemplate["titleAlignment"])}><option value="left">{t("Lijevo")}</option><option value="center">{t("Centar")}</option><option value="right">{t("Desno")}</option></select></label>

        <h3>{t("Boje")}</h3>
        <label>{t("Glavna boja")}<input type="color" value={template.primaryColor} onChange={(event) => patch("primaryColor", event.target.value)} /></label>
        <label>{t("Boja teksta")}<input type="color" value={template.textColor} onChange={(event) => patch("textColor", event.target.value)} /></label>
        <label>{t("Zaglavlje tabele")}<input type="color" value={template.tableHeaderColor} onChange={(event) => patch("tableHeaderColor", event.target.value)} /></label>
        <label>{t("Linije tabele")}<input type="color" value={template.borderColor} onChange={(event) => patch("borderColor", event.target.value)} /></label>

        <h3>{t("Kolone i elementi")}</h3>
        {columnControls.map(({ key, showKey, label }) => <label className="pdf-check" key={key}>
          <input type="checkbox" checked={Boolean(template[showKey])} onChange={(event) => patch(showKey, event.target.checked as PdfTemplate[typeof showKey])} />{t(label)}
        </label>)}
        {([ ["showCustomerInquiry", "Broj upita kupca"], ["showPositionCount", "Broj pozicija"], ["showTotalBox", "Ukupna vrijednost"], ["showFooter", "Podnožje"] ] as const).map(([key, label]) => <label className="pdf-check" key={key}>
          <input type="checkbox" checked={template[key]} onChange={(event) => patch(key, event.target.checked)} />{t(label)}
        </label>)}

        <h3>{t("Širina kolona (%)")}</h3>
        <p className="pdf-hint">{t("Širine se proporcionalno prilagode ukupnoj širini tabele.")}</p>
        <div className="pdf-column-widths">
          {columnControls.map(({ key, label }) => <label className="pdf-column-width-row" key={key}>
            <span>{t(label)}</span>
            <input type="number" min="1" max="80" value={template.columnWidths[key]} onChange={(event) => patch("columnWidths", { ...template.columnWidths, [key]: Number(event.target.value) })} />
          </label>)}
        </div>
        <label>{t("Razmak ćelija tabele (px)")}<input type="number" min="2" max="16" value={template.cellPadding} onChange={(event) => patch("cellPadding", Number(event.target.value))} /></label>
        <label>{t("Tekst podnožja")}<textarea rows={3} value={template.footerText} onChange={(event) => patch("footerText", event.target.value)} /></label>

        <h3>{t("Odabrani element:")} {t(elementLabels[selected])}</h3>
        <p className="pdf-hint">{t("Element možeš pomjerati mišem na pregledu. Za precizno podešavanje koristi X/Y.")}</p>
        <div className="pdf-xy">
          <label>{t("X (px)")}<input type="number" value={template.elements[selected].x} onChange={(event) => patch("elements", { ...template.elements, [selected]: { ...template.elements[selected], x: Number(event.target.value) } })} /></label>
          <label>{t("Y (px)")}<input type="number" value={template.elements[selected].y} onChange={(event) => patch("elements", { ...template.elements, [selected]: { ...template.elements[selected], y: Number(event.target.value) } })} /></label>
        </div>
      </aside>

      <section className="pdf-preview-area">
        <div className="pdf-preview-toolbar"><strong>{t("Pregled A4 dokumenta")}</strong><span>{t("Povuci elemente mišem da promijeniš raspored")}</span></div>
        <div className={`pdf-preview-page ${template.pageOrientation}`} ref={pageRef} style={{ fontFamily: template.fontFamily, color: template.textColor, fontSize: `${template.fontSize}px`, padding: `${template.pageMargin * 2}px` }}>
          <div className="preview-draggable preview-header" style={{ ...styleFor("header"), borderColor: template.primaryColor, textAlign: template.titleAlignment }} onPointerDown={(event) => moveStart("header", event)} onPointerMove={move} onPointerUp={moveEnd}>
            <b style={{ color: template.primaryColor, fontSize: 25 }}>{t("PONUDA")}</b>
            <strong style={{ color: template.primaryColor }}>{t("TG-2026-001")}</strong>
            <small>{t("TRENDY GERMANY GMBH · LOGO / PODACI FIRME")}</small>
          </div>
          <div className="preview-draggable preview-customer" style={styleFor("customer")} onPointerDown={(event) => moveStart("customer", event)} onPointerMove={move} onPointerUp={moveEnd}>
            <b>{t("KUPAC")}</b><div>{t("Primjer kupca GmbH")}</div>
            {template.showCustomerInquiry && <small>{t("Broj upita kupca")}: RFQ-2026-001</small>}
            {template.showPositionCount && <small>{t("Broj pozicija")}: 2</small>}
          </div>
          <div className="preview-draggable preview-table" style={styleFor("table")} onPointerDown={(event) => moveStart("table", event)} onPointerMove={move} onPointerUp={moveEnd}>
            <table>
              <colgroup>{visibleColumns.map(({ key }) => <col key={key} style={{ width: widthFor(key) }} />)}</colgroup>
              <thead style={{ background: template.tableHeaderColor }}><tr>{visibleColumns.map(({ key, label }) => <th key={key}>{t(key === "position" ? "Br." : key === "tierQuantity" ? "Staffel" : key === "unitPrice" ? "Cijena" : label)}</th>)}</tr></thead>
              <tbody>
                <tr>{visibleColumns.map(({ key }) => <td key={key} style={{ padding: `${template.cellPadding}px 6px`, borderColor: template.borderColor }}>{({ position: "001", code: "123456", name: t("Primjer CNC pozicije"), quantity: "10", tierQuantity: "10", unitPrice: "25,00 €", total: "250,00 €", comment: t("Napomena za poziciju") })[key]}</td>)}</tr>
                <tr>{visibleColumns.map(({ key }) => <td key={key} style={{ padding: `${template.cellPadding}px 6px`, borderColor: template.borderColor }}>{({ position: "002", code: "654321", name: t("Druga pozicija"), quantity: "5", tierQuantity: "5", unitPrice: "18,00 €", total: "90,00 €", comment: "-" })[key]}</td>)}</tr>
              </tbody>
            </table>
          </div>
          {template.showTotalBox && <div className="preview-draggable preview-totals" style={{ ...styleFor("totals"), borderColor: template.primaryColor }} onPointerDown={(event) => moveStart("totals", event)} onPointerMove={move} onPointerUp={moveEnd}>{t("UKUPNA VRIJEDNOST")} <b>340,00 €</b></div>}
          {template.showFooter && <div className="preview-draggable preview-footer" style={{ ...styleFor("footer"), color: template.textColor, borderColor: template.borderColor }} onPointerDown={(event) => moveStart("footer", event)} onPointerMove={move} onPointerUp={moveEnd}>{template.footerText || "Cijene su izražene u EUR."}</div>}
        </div>
      </section>
    </div>
  </div>
}
