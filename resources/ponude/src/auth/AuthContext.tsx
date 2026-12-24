import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react"
import { api } from "../api"
import { enalogUrl } from "../urls"
import { normalizePermissions, type UserPermissions, type UserRole } from "./permissions"

export type { UserRole, UserPermissions } from "./permissions"

export type UserProfile = {
  uid: string
  imePrezime: string
  email: string
  canChangePassword: boolean
  username?: string
  role: UserRole
  aktivan: boolean
  permissions: UserPermissions
}

type AuthContextValue = {
  profile: UserProfile | null
  loading: boolean
  error: string
  logout: () => Promise<void>
}

const AuthContext = createContext<AuthContextValue | undefined>(undefined)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [profile, setProfile] = useState<UserProfile | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState("")

  useEffect(() => {
    localStorage.removeItem('cnc_token')
    api.get('/auth/me')
      .then((data) => {
        const role = data.role
        if (role !== "superadmin" && role !== "admin" && role !== "kalkulant") {
          setError("Korisnički nalog nema važeću ulogu.")
          setLoading(false)
          return
        }

        setProfile({
          uid: String(data.id),
          imePrezime: data.imePrezime || data.email || "Korisnik",
          canChangePassword: data.canChangePassword === true,
          username: data.username,
          email: data.email || "",
          role,
          aktivan: data.aktivan !== false,
          permissions: normalizePermissions(data.permissions),
        })
        setLoading(false)
      })
      .catch((err) => {
        setError(err.message || "CNC pristup nije dostupan.")
        setLoading(false)
      })
  }, [])

  const logout = useCallback(async () => {
    await api.post('/auth/logout')
    setProfile(null)
    window.location.replace(enalogUrl('auth/login'))
  }, [])

  const value = useMemo(() => ({ profile, loading, error, logout }), [profile, loading, error, logout])

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  const context = useContext(AuthContext)
  if (!context) {
    throw new Error("useAuth se mora koristiti unutar AuthProvider komponente.")
  }
  return context
}
