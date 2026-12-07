import { api } from "../api"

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
  showPosition: boolean
  showCode: boolean
  showName: boolean
  showQuantity: boolean
  showTierQuantity: boolean
  showUnitPrice: boolean
  showTotal: boolean
  showCustomerInquiry: boolean
  showPositionCount: boolean
  showTotalBox: boolean
  showFooter: boolean
  footerText: string
  elements: Record<string, { x: number; y: number }>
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
  showPosition: true,
  showCode: true,
  showName: true,
  showQuantity: true,
  showTierQuantity: true,
  showUnitPrice: true,
  showTotal: true,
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

export async function getPdfTemplate(): Promise<PdfTemplate> {
  const saved = await api.get<Partial<PdfTemplate> | null>(templatePath)
  if (!saved) return defaultPdfTemplate
  return {
    ...defaultPdfTemplate,
    ...saved,
    elements: { ...defaultPdfTemplate.elements, ...(saved.elements || {}) },
  }
}

export async function savePdfTemplate(template: PdfTemplate): Promise<void> {
  await api.put(templatePath, { value: template })
}

export function buildPdfTemplateCss(template: PdfTemplate): string {
  const esc = (value: string) => value.replace(/[^#(),.%\w\s-]/g, "")
  const positions = Object.entries(template.elements).map(([key, value]) => `.${key === "header" ? "topline" : key === "customer" ? "meta" : key === "table" ? "quote-table" : key === "totals" ? "totals" : "pdf-footer"}{transform:translate(${Math.max(-100, Math.min(500, value.x))}px,${Math.max(-100, Math.min(500, value.y))}px)}`).join("\n")
  const visible = [template.showPosition, template.showCode, template.showName, template.showQuantity, template.showTierQuantity, template.showUnitPrice, template.showTotal]
  let col = 0
  const hide = visible.map((show) => { col += 1; return show ? "" : `.quote-table th:nth-child(${col}),.quote-table td:nth-child(${col}){display:none}` }).join("\n")
  const optionalMeta = `${template.showCustomerInquiry ? "" : ".meta-block:nth-child(2){display:none}"}${template.showPositionCount ? "" : ".meta-block:last-child{display:none}"}`
  const optionalSections = `${template.showTotalBox ? "" : ".totals{display:none!important}"}${template.showFooter ? "" : ".pdf-footer{display:none!important}"}`
  return `@page{size:A4 ${template.pageOrientation === "portrait" ? "portrait" : "landscape"};margin:${Math.max(4, Math.min(30, template.pageMargin))}mm}body{font-family:${esc(template.fontFamily)},sans-serif!important;color:${esc(template.textColor)}!important;font-size:${Math.max(7, Math.min(16, template.fontSize))}pt!important}.topline,.totals{border-color:${esc(template.primaryColor)}!important}.quote-number{color:${esc(template.primaryColor)}!important}.quote-table th{background:${esc(template.tableHeaderColor)}!important}.quote-table th,.quote-table td{border-color:${esc(template.borderColor)}!important}.quote-table{width:100%}.pdf-footer{font-size:8pt;color:${esc(template.textColor)}}${positions}${hide}${optionalMeta}${optionalSections}`
}
