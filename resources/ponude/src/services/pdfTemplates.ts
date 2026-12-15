import { api } from "../api"

export type PdfColumnKey =
  | "position"
  | "code"
  | "name"
  | "quantity"
  | "tierQuantity"
  | "unitPrice"
  | "total"
  | "comment"

export type PdfColumnWidths = Record<PdfColumnKey, number>

export type PdfTemplate = {
  name: string
  pageOrientation: "landscape" | "portrait"
  pageMargin: number
  fontFamily: string
  fontSize: number
  primaryColor: string
  textColor: string
  tableHeaderColor: string
  borderColor: string
  cellPadding: number
  titleAlignment: "left" | "center" | "right"
  columnWidths: PdfColumnWidths
  showPosition: boolean
  showCode: boolean
  showName: boolean
  showQuantity: boolean
  showTierQuantity: boolean
  showUnitPrice: boolean
  showTotal: boolean
  showComment: boolean
  showCustomerInquiry: boolean
  showPositionCount: boolean
  showTotalBox: boolean
  showFooter: boolean
  footerText: string
  elements: Record<string, { x: number; y: number }>
}

export type SavedPdfTemplate = PdfTemplate & { id: string }

export type PdfTemplateCatalog = {
  templates: SavedPdfTemplate[]
  defaultTemplateId: string
}

export const defaultPdfTemplate: PdfTemplate = {
  name: "Standardna ponuda",
  pageOrientation: "landscape",
  pageMargin: 12,
  fontFamily: "Arial",
  fontSize: 10,
  primaryColor: "#1d4ed8",
  textColor: "#172033",
  tableHeaderColor: "#eef2ff",
  borderColor: "#cbd5e1",
  cellPadding: 7,
  titleAlignment: "left",
  columnWidths: {
    position: 4,
    code: 16,
    name: 18,
    quantity: 9,
    tierQuantity: 10,
    unitPrice: 12,
    total: 15,
    comment: 16,
  },
  showPosition: true,
  showCode: true,
  showName: true,
  showQuantity: true,
  showTierQuantity: true,
  showUnitPrice: true,
  showTotal: true,
  showComment: true,
  showCustomerInquiry: true,
  showPositionCount: true,
  showTotalBox: true,
  showFooter: true,
  footerText: "Cijene su izražene u EUR.",
  elements: {
    header: { x: 0, y: 0 },
    customer: { x: 0, y: 0 },
    table: { x: 0, y: 0 },
    totals: { x: 0, y: 0 },
    footer: { x: 0, y: 0 },
  },
}

const templatePath = "/settings/pdfTemplate"
const columnKeys: PdfColumnKey[] = ["position", "code", "name", "quantity", "tierQuantity", "unitPrice", "total", "comment"]
const columnVisibilityKeys: Array<keyof PdfTemplate> = [
  "showPosition", "showCode", "showName", "showQuantity", "showTierQuantity", "showUnitPrice", "showTotal", "showComment",
]

function isRecord(value: unknown): value is Record<string, unknown> {
  return Boolean(value) && typeof value === "object" && !Array.isArray(value)
}

function normalizePdfTemplate(value: unknown): PdfTemplate {
  const saved = isRecord(value) ? value : {}
  const booleanValue = (key: keyof PdfTemplate) => typeof saved[key] === "boolean"
    ? saved[key] as boolean
    : defaultPdfTemplate[key] as boolean
  const rawElements = isRecord(saved.elements) ? saved.elements : {}
  const elements = Object.fromEntries(
    Object.entries(defaultPdfTemplate.elements).map(([key, fallback]) => {
      const position = isRecord(rawElements[key]) ? rawElements[key] : {}
      return [key, {
        x: Number.isFinite(Number(position.x)) ? Number(position.x) : fallback.x,
        y: Number.isFinite(Number(position.y)) ? Number(position.y) : fallback.y,
      }]
    }),
  ) as PdfTemplate["elements"]
  const rawWidths = isRecord(saved.columnWidths) ? saved.columnWidths : {}
  const columnWidths = Object.fromEntries(
    columnKeys.map((key) => {
      const width = Number(rawWidths[key])
      return [key, Number.isFinite(width) && width > 0 ? width : defaultPdfTemplate.columnWidths[key]]
    }),
  ) as PdfColumnWidths

  return {
    name: typeof saved.name === "string" && saved.name.trim() ? saved.name : defaultPdfTemplate.name,
    pageOrientation: saved.pageOrientation === "portrait" ? "portrait" : "landscape",
    pageMargin: Number.isFinite(Number(saved.pageMargin)) ? Number(saved.pageMargin) : defaultPdfTemplate.pageMargin,
    fontFamily: typeof saved.fontFamily === "string" ? saved.fontFamily : defaultPdfTemplate.fontFamily,
    fontSize: Number.isFinite(Number(saved.fontSize)) ? Number(saved.fontSize) : defaultPdfTemplate.fontSize,
    primaryColor: typeof saved.primaryColor === "string" ? saved.primaryColor : defaultPdfTemplate.primaryColor,
    textColor: typeof saved.textColor === "string" ? saved.textColor : defaultPdfTemplate.textColor,
    tableHeaderColor: typeof saved.tableHeaderColor === "string" ? saved.tableHeaderColor : defaultPdfTemplate.tableHeaderColor,
    borderColor: typeof saved.borderColor === "string" ? saved.borderColor : defaultPdfTemplate.borderColor,
    cellPadding: Number.isFinite(Number(saved.cellPadding)) ? Number(saved.cellPadding) : defaultPdfTemplate.cellPadding,
    titleAlignment: saved.titleAlignment === "center" || saved.titleAlignment === "right" ? saved.titleAlignment : "left",
    columnWidths,
    showPosition: booleanValue("showPosition"),
    showCode: booleanValue("showCode"),
    showName: booleanValue("showName"),
    showQuantity: booleanValue("showQuantity"),
    showTierQuantity: booleanValue("showTierQuantity"),
    showUnitPrice: booleanValue("showUnitPrice"),
    showTotal: booleanValue("showTotal"),
    showComment: booleanValue("showComment"),
    showCustomerInquiry: booleanValue("showCustomerInquiry"),
    showPositionCount: booleanValue("showPositionCount"),
    showTotalBox: booleanValue("showTotalBox"),
    showFooter: booleanValue("showFooter"),
    footerText: typeof saved.footerText === "string" ? saved.footerText : defaultPdfTemplate.footerText,
    elements,
  }
}

export function createPdfTemplateId(): string {
  return globalThis.crypto?.randomUUID?.()
    || `pdf-template-${Date.now()}-${Math.random().toString(36).slice(2, 9)}`
}

export function getDefaultPdfTemplateCatalog(): PdfTemplateCatalog {
  return {
    templates: [{
      ...defaultPdfTemplate,
      columnWidths: { ...defaultPdfTemplate.columnWidths },
      elements: { ...defaultPdfTemplate.elements },
      id: "standard",
    }],
    defaultTemplateId: "standard",
  }
}

export async function getPdfTemplateCatalog(): Promise<PdfTemplateCatalog> {
  const stored = await api.get<unknown>(templatePath)
  const data = isRecord(stored) ? stored : {}

  let templates: SavedPdfTemplate[] = []
  if (Array.isArray(data.templates)) {
    templates = data.templates.flatMap((value: unknown, index: number) => {
      if (!isRecord(value)) return []
      return [{
        ...normalizePdfTemplate(value),
        id: typeof value.id === "string" && value.id.trim() ? value.id : `saved-template-${index + 1}`,
      }]
    })
  }

  // Read the former single-template document without changing or dropping its fields.
  if (templates.length === 0 && Object.keys(defaultPdfTemplate).some((key) => key in data)) {
    templates = [{ ...normalizePdfTemplate(data), id: "legacy-default" }]
  }

  if (templates.length === 0) {
    templates = [{ ...defaultPdfTemplate, id: "standard" }]
  }

  const storedDefaultId = typeof data.defaultTemplateId === "string" ? data.defaultTemplateId : ""
  const defaultTemplateId = templates.some((item) => item.id === storedDefaultId)
    ? storedDefaultId
    : templates[0].id

  return { templates, defaultTemplateId }
}

export async function savePdfTemplateCatalog(catalog: PdfTemplateCatalog): Promise<void> {
  const templates = catalog.templates.map((template) => ({ ...template }))
  const defaultTemplateId = templates.some((template) => template.id === catalog.defaultTemplateId)
    ? catalog.defaultTemplateId
    : templates[0]?.id || "standard"

  await api.put(templatePath, { value: { templates, defaultTemplateId } })
}

export async function getPdfTemplate(templateId?: string): Promise<PdfTemplate> {
  const catalog = await getPdfTemplateCatalog()
  const selected = catalog.templates.find((template) => template.id === templateId)
    || catalog.templates.find((template) => template.id === catalog.defaultTemplateId)
    || catalog.templates[0]
  if (!selected) return defaultPdfTemplate
  const { id: _id, ...template } = selected
  return template
}

export function buildPdfTemplateCss(template: PdfTemplate): string {
  const esc = (value: string) => value.replace(/[^#(),.%\w\s-]/g, "")
  const safeColor = (value: string, fallback: string) => /^#[\da-f]{6}$/i.test(value) ? value : fallback
  const orientation = template.pageOrientation === "portrait" ? "portrait" : "landscape"
  const widthTotal = columnKeys.reduce((sum, key, index) => (
    template[columnVisibilityKeys[index]] ? sum + template.columnWidths[key] : sum
  ), 0) || 1
  const widths = columnKeys.map((key, index) => {
    const width = template[columnVisibilityKeys[index]] ? template.columnWidths[key] / widthTotal * 100 : 0
    return `.quote-table col:nth-child(${index + 1}){width:${width.toFixed(2)}%!important}`
  }).join("")
  const hide = columnVisibilityKeys.map((key, index) => template[key] ? "" : `.quote-table col:nth-child(${index + 1}),.quote-table th:nth-child(${index + 1}),.quote-table td:nth-child(${index + 1}){display:none!important}`).join("")
  const optionalMeta = `${template.showCustomerInquiry ? "" : ".customer-inquiry-meta{display:none!important}"}${template.showPositionCount ? "" : ".position-count-meta{display:none!important}"}`
  const optionalSections = `${template.showTotalBox ? "" : ".totals{display:none!important}"}${template.showFooter ? "" : ".pdf-footer{display:none!important}"}`
  const positions = Object.entries(template.elements || {}).map(([key, value]) => {
    const selector = key === "header" ? ".topline" : key === "customer" ? ".meta" : key === "table" ? ".quote-table" : key === "totals" ? ".totals" : ".pdf-footer"
    return `${selector}{transform:translate(${Math.max(-100, Math.min(500, Number(value.x) || 0))}px,${Math.max(-100, Math.min(500, Number(value.y) || 0))}px)}`
  }).join("")
  const primaryColor = safeColor(template.primaryColor, defaultPdfTemplate.primaryColor)
  const textColor = safeColor(template.textColor, defaultPdfTemplate.textColor)
  const headerColor = safeColor(template.tableHeaderColor, defaultPdfTemplate.tableHeaderColor)
  const borderColor = safeColor(template.borderColor, defaultPdfTemplate.borderColor)
  const cellPadding = Math.max(2, Math.min(16, Number(template.cellPadding) || defaultPdfTemplate.cellPadding))
  const fontSize = Math.max(7, Math.min(16, Number(template.fontSize) || defaultPdfTemplate.fontSize))

  return `@page{size:A4 ${orientation};margin:${Math.max(4, Math.min(30, Number(template.pageMargin) || defaultPdfTemplate.pageMargin))}mm}body{font-family:${esc(template.fontFamily)},sans-serif!important;color:${textColor}!important;font-size:${fontSize}pt!important}.topline,.totals{border-color:${primaryColor}!important}.topline{text-align:${template.titleAlignment}}.quote-number{color:${primaryColor}!important}.quote-table th{background:${headerColor}!important}.quote-table th,.quote-table td{border-color:${borderColor}!important;padding:${cellPadding}px 6px!important}.quote-table{width:100%;table-layout:fixed!important}.pdf-footer{font-size:8pt;color:${textColor}}${widths}${hide}${optionalMeta}${optionalSections}${positions}`
}
