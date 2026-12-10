import { useLanguage } from "../i18n"
import type { ReactNode } from "react"
import { Navigate } from "react-router-dom"
import { useAuth } from "../auth/AuthContext"

export default function RequireAuth({ children }: { children: ReactNode }) {
  const { t } = useLanguage()

  const { profile, loading } = useAuth()

  if (loading) {
    return (
      <div className="auth-check-screen" role="status">
        {t("Provjera prijave...")}</div>
    )
  }

  if (!profile) {
    return <Navigate to="/login" replace />
  }

  return <>{children}</>
}
