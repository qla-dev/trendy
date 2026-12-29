import { enalogUrl } from "../urls"
import type { PositionDrawing } from "./positions"

export const POSITION_DRAWING_MAX_SIZE_BYTES = 25 * 1024 * 1024

const DRAWING_CONTENT_TYPES: Record<string, string> = {
  pdf: "application/pdf",
  png: "image/png",
  jpg: "image/jpeg",
  jpeg: "image/jpeg",
  jfif: "image/jpeg",
  tif: "image/tiff",
  tiff: "image/tiff",
  bmp: "image/bmp",
  gif: "image/gif",
  webp: "image/webp",
  avif: "image/avif",
  heic: "image/heic",
  heif: "image/heif",
}

export class PositionDrawingUploadError extends Error {
  readonly reason: "unsupported-type" | "too-large"

  constructor(reason: "unsupported-type" | "too-large") {
    super(reason)
    this.name = "PositionDrawingUploadError"
    this.reason = reason
  }
}

function getFileExtension(fileName: string): string {
  return fileName.split(".").pop()?.toLowerCase() || ""
}

export function validatePositionDrawingFile(file: File): "unsupported-type" | "too-large" | null {
  if (!DRAWING_CONTENT_TYPES[getFileExtension(file.name)]) return "unsupported-type"
  if (file.size <= 0 || file.size > POSITION_DRAWING_MAX_SIZE_BYTES) return "too-large"
  return null
}

export function uploadPositionDrawing(
  file: File,
  onProgress?: (percent: number) => void,
): Promise<PositionDrawing> {
  const validationError = validatePositionDrawingFile(file)
  if (validationError) return Promise.reject(new PositionDrawingUploadError(validationError))

  const body = new FormData()
  body.append("drawing", file)

  return new Promise((resolve, reject) => {
    const request = new XMLHttpRequest()
    request.open("POST", enalogUrl("api/cnc/position-drawings"))
    request.responseType = "json"
    request.setRequestHeader("Accept", "application/json")
    const csrf = document.cookie.split("; ").find((cookie) => cookie.startsWith("XSRF-TOKEN="))
    if (csrf) request.setRequestHeader("X-XSRF-TOKEN", decodeURIComponent(csrf.slice("XSRF-TOKEN=".length)))

    request.upload.onprogress = (event) => {
      if (event.lengthComputable) onProgress?.(Math.round(event.loaded * 100 / event.total))
    }
    request.onerror = () => reject(new Error("Drawing upload failed"))
    request.onload = () => {
      if (request.status === 201 && request.response?.storagePath) {
        resolve(request.response)
      } else if (request.status === 413) {
        reject(new PositionDrawingUploadError("too-large"))
      } else {
        if (request.status === 401) window.location.replace(enalogUrl("cnc-ulaz"))
        reject(new Error(request.response?.message || `HTTP ${request.status}`))
      }
    }
    request.send(body)
  })
}

export async function getPositionDrawingDownloadUrl(storagePath: string): Promise<string> {
  return enalogUrl(`api/cnc/position-drawings/${encodeURIComponent(storagePath)}`)
}
