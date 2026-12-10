import type { AppLanguage } from "../i18n"

/** Validates a positive whole-number delivery period entered in the export dialog. */
export function parseDeliveryDays(raw: string): number | null {
  const value = raw.trim()
  if (!/^\d+$/.test(value)) return null

  const days = Number(value)
  return Number.isSafeInteger(days) && days > 0 ? days : null
}

/** Formats the customer-facing delivery term in the selected document language. */
export function formatDeliveryTerm(days: number, language: AppLanguage): string {
  const amount = Math.trunc(days)

  if (language === "de") {
    return `Lieferzeit: ${amount} ${amount === 1 ? "Tag" : "Tage"} ab Bestellung.`
  }

  if (language === "en") {
    return `Delivery time: ${amount} ${amount === 1 ? "day" : "days"} from order.`
  }

  const lastTwoDigits = amount % 100
  const unit = amount % 10 === 1 && lastTwoDigits !== 11 ? "dan" : "dana"
  return `Rok isporuke: ${amount} ${unit} od narudžbe.`
}
