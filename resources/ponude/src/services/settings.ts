import { api } from "../api"

export interface GeneralSettings {
  transportPricePerKg: number
  ensatPricePerPiece: number
  defaultMarginPercent: number
}

const defaultSettings: GeneralSettings = {
  transportPricePerKg: 0,
  ensatPricePerPiece: 0,
  defaultMarginPercent: 20,
}

function normalizeSettings(data: Partial<GeneralSettings>): GeneralSettings {
  const margin = Number(data.defaultMarginPercent ?? defaultSettings.defaultMarginPercent)
  return {
    transportPricePerKg: Number(data.transportPricePerKg) || 0,
    ensatPricePerPiece: Number(data.ensatPricePerPiece) || 0,
    defaultMarginPercent: Number.isFinite(margin)
      ? Math.min(200, Math.max(0, margin))
      : defaultSettings.defaultMarginPercent,
  }
}

export async function getGeneralSettings(): Promise<GeneralSettings> {
  try {
    return normalizeSettings(await api.get<Partial<GeneralSettings>>("/settings"))
  } catch {
    return defaultSettings
  }
}

export async function updateGeneralSettings(settings: Partial<GeneralSettings>): Promise<GeneralSettings> {
  const saved = await api.put<Partial<GeneralSettings>>("/settings", settings)
  return normalizeSettings(saved)
}
