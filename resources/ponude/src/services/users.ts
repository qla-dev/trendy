import { api } from "../api"
import { normalizePermissions, type UserPermissions, type UserRole } from "../auth/permissions"

export interface ManagedUser {
  uid: string
  linked: boolean
  username?: string
  imePrezime: string
  email: string
  role: UserRole
  aktivan: boolean
  permissions: UserPermissions
  createdAt?: unknown
  updatedAt?: unknown
}

interface CreateManagedUserInput {
  login: string
  permissions: UserPermissions
}

interface UpdateManagedUserInput {
  uid: string
  imePrezime: string
  aktivan: boolean
  permissions: UserPermissions
}

export async function getManagedUsers(): Promise<ManagedUser[]> {
  const data = await api.get<any[]>('/users')
  return data.map<ManagedUser>((u) => ({
    uid: String(u.id),
    linked: u.linked,
    username: u.username,
    imePrezime: u.imePrezime ?? u.ime_prezime ?? "",
    email: u.email ?? "",
    role: u.role === "admin" || u.role === "superadmin" ? u.role : "kalkulant",
    aktivan: u.aktivan === true,
    permissions: normalizePermissions(u.permissions),
    createdAt: u.created_at,
    updatedAt: u.updated_at,
  })).sort((a, b) => {
    const rank = { superadmin: 0, admin: 1, kalkulant: 2 }
    if (a.role !== b.role) return rank[a.role] - rank[b.role]
    if (a.aktivan !== b.aktivan) return a.aktivan ? -1 : 1
    return a.imePrezime.localeCompare(b.imePrezime, "bs")
  })
}

export async function createManagedUser(input: CreateManagedUserInput): Promise<string> {
  const result = await api.post<any>('/users', {
    login: input.login.trim(),
    permissions: input.permissions,
  })
  return String(result.id)
}

export async function updateManagedUser(input: UpdateManagedUserInput): Promise<void> {
  await api.put(`/users/${input.uid}`, {
    ime_prezime: input.imePrezime.trim(),
    aktivan: input.aktivan,
    permissions: input.permissions,
  })
}

export async function linkManagedUser(uid: string, login: string) {
  await api.post(`/users/${uid}/link`, { login })
}
