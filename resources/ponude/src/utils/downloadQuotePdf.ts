const pixelsPerMillimeter = 96 / 25.4

function readPageLayout(source: Document) {
  let orientation: "portrait" | "landscape" = "portrait"
  let margins = [12, 12, 12, 12]

  for (const sheet of Array.from(source.styleSheets)) {
    const rules = Array.from(sheet.cssRules)
    let printMediaChanged = false
    for (const rule of rules) {
      if (rule.type === CSSRule.PAGE_RULE) {
        const style = (rule as CSSPageRule).style
        const size = style.getPropertyValue("size")
        if (size) orientation = size.includes("landscape") ? "landscape" : "portrait"
        const sides = ["top", "right", "bottom", "left"].map((side) =>
          style.getPropertyValue(`margin-${side}`),
        )
        margins = margins.map((previous, index) =>
          sides[index].endsWith("mm") ? Number.parseFloat(sides[index]) : previous,
        )
      }
      if (rule.type === CSSRule.MEDIA_RULE) {
        const media = (rule as CSSMediaRule).media
        if (media.mediaText === "screen" || media.mediaText === "print") {
          media.mediaText = media.mediaText === "print" ? "all" : "not all"
          printMediaChanged = true
        }
      }
    }
    // Keep the measured print layout when html2canvas clones the style elements.
    if (printMediaChanged && sheet.ownerNode?.nodeName === "STYLE") {
      sheet.ownerNode.textContent = rules.map((rule) => rule.cssText).join("\n")
    }
  }

  const [top, right, bottom, left] = margins
  return { orientation, top, right, bottom, left }
}

export async function downloadQuotePdf(html: string, filename: string): Promise<void> {
  const [{ default: html2canvas }, { jsPDF }] = await Promise.all([
    import("html2canvas"),
    import("jspdf"),
  ])
  const frame = document.createElement("iframe")
  frame.title = "PDF"
  frame.setAttribute("aria-hidden", "true")
  frame.setAttribute("sandbox", "allow-same-origin")
  Object.assign(frame.style, {
    position: "fixed", top: "0", left: "-10000px", width: "1123px", height: "1px", border: "0",
  })

  try {
    await new Promise<void>((resolve) => {
      frame.addEventListener("load", () => resolve(), { once: true })
      frame.srcdoc = html
      document.body.append(frame)
    })

    const source = frame.contentDocument
    if (!source) throw new Error("PDF document is unavailable")
    const { orientation, top, right, bottom, left } = readPageLayout(source)
    const pdf = new jsPDF({ orientation, format: "a4", unit: "mm", compress: true })
    const width = pdf.internal.pageSize.getWidth() - left - right
    const height = pdf.internal.pageSize.getHeight() - top - bottom
    const renderWidth = Math.floor(width * pixelsPerMillimeter)
    const pageHeight = Math.floor(height * pixelsPerMillimeter)

    frame.style.width = `${renderWidth}px`
    await source.fonts.ready

    const body = source.body
    const bodyTop = body.getBoundingClientRect().top
    const breakPoints = Array.from(body.querySelectorAll("tbody tr, .totals, .footer, .closing, .signature"))
      .map((item) => Math.floor(item.getBoundingClientRect().top - bodyTop))
      .sort((a, b) => a - b)
    const renderHeight = Math.ceil(Math.max(body.scrollHeight, body.getBoundingClientRect().height))
    let start = 0
    let nextBreak = 0

    while (start < renderHeight) {
      const limit = Math.min(start + pageHeight, renderHeight)
      let end = limit
      while (nextBreak < breakPoints.length && breakPoints[nextBreak] <= limit) {
        if (limit < renderHeight && breakPoints[nextBreak] > start) end = breakPoints[nextBreak]
        nextBreak += 1
      }
      const renderSize = end - start
      const canvas = await html2canvas(body, {
        backgroundColor: "#ffffff", logging: false, scale: 2,
        windowWidth: renderWidth, width: renderWidth, height: renderSize, y: start,
      })
      if (start > 0) pdf.addPage()
      pdf.addImage(canvas, "PNG", left, top, width, renderSize * width / renderWidth)
      canvas.width = 0
      canvas.height = 0
      start = end
    }

    const safeName = filename.replace(/[\u0000-\u001f<>:"/\\|?*]/g, "-").trim()
    pdf.save(`${safeName || "CNC-ponuda"}.pdf`)
  } finally {
    frame.remove()
  }
}
