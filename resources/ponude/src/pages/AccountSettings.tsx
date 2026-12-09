import { useState, type FormEvent } from "react"
import { api } from "../api"
import { useAuth } from "../auth/AuthContext"
import { useLanguage } from "../i18n"
import "./Settings.css"

export default function AccountSettings() {
  const { profile } = useAuth()
  const { t } = useLanguage()
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState("")
  const [saved, setSaved] = useState(false)

  async function changePassword(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (saving) return
    const form = event.currentTarget
    setSaving(true)
    setSaved(false)
    setError("")
    try {
      await api.post("/auth/password", Object.fromEntries(new FormData(form)))
      form.reset()
      setSaved(true)
    } catch (err) {
      setError(err instanceof Error ? err.message : String(err))
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="settings-page">
      <div className="settings-header"><div>
        <h1>{t("Postavke računa")}</h1>
        <p>{profile?.imePrezime} ({profile?.username})</p>
      </div></div>
      {profile?.canChangePassword && (
        <section className="settings-section">
          <div className="settings-section-header"><h2>{t("Promijeni lozinku")}</h2></div>
          <form className="settings-form" onSubmit={changePassword}>
            <div className="settings-form-grid">
              <label>{t("Trenutna lozinka")}<input type="password" name="current_password" autoComplete="current-password" required /></label>
              <label>{t("Nova lozinka")}<input type="password" name="password" autoComplete="new-password" minLength={8} maxLength={72} required /></label>
              <label>{t("Potvrdi novu lozinku")}<input type="password" name="password_confirmation" autoComplete="new-password" minLength={8} maxLength={72} required /></label>
            </div>
            {error && <p role="alert">{error}</p>}
            {saved && <p role="status">{t("Lozinka je promijenjena.")}</p>}
            <div className="settings-form-actions">
              <button className="primary-button" type="submit" disabled={saving}>
                {saving ? t("Spremanje...") : t("Promijeni lozinku")}
              </button>
            </div>
          </form>
        </section>
      )}
    </div>
  )
}
