import { Navigate } from "react-router-dom"
import { useAuth } from "../auth/AuthContext"

export default function Login() {
  const { profile, loading, error } = useAuth()
  if (loading) return <p role="status">Provjera prijave…</p>
  if (profile) return <Navigate to="/" replace />
  return <main className="auth-check-screen"><p role="alert">{error || "Potrebna je prijava u eNalog."}</p><a href="/">Otvori eNalog</a></main>
}
