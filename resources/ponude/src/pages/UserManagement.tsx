import { useLanguage } from "../i18n"
import { useEffect, useMemo, useState, type FormEvent } from "react"
import {
  ACTION_LABELS,
  isAdministrator,
  roleLabels,
  createDefaultPermissions,
  PERMISSION_GROUPS,
  validatePermissionDependencies,
  type PermissionAction,
  type PermissionModule,
  type UserPermissions,
} from "../auth/permissions"
import {
  createManagedUser,
  getManagedUsers,
  linkManagedUser,
  updateManagedUser,
  type ManagedUser,
} from "../services/users"
import "./UserManagement.css"

type UserFormState = {
  imePrezime: string
  email: string
  aktivan: boolean
  permissions: UserPermissions
}

function createEmptyForm(): UserFormState {
  return {
    imePrezime: "",
    email: "",
    aktivan: true,
    permissions: createDefaultPermissions(),
  }
}

function getEnabledPermissionCount(permissions: UserPermissions): number {
  return PERMISSION_GROUPS.reduce((total, group) => {
    return total + group.actions.filter((action) => permissions[group.key][action] === true).length
  }, 0)
}

function UserManagement() {
  const { t } = useLanguage()

  const [users, setUsers] = useState<ManagedUser[]>([])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [modalOpen, setModalOpen] = useState(false)
  const [editingUid, setEditingUid] = useState<string | null>(null)
  const [form, setForm] = useState<UserFormState>(createEmptyForm)
  const [error, setError] = useState("")
  const [message, setMessage] = useState("")
  const [search, setSearch] = useState("")

  async function loadUsers() {
    try {
      setLoading(true)
      setError("")
      setUsers(await getManagedUsers())
    } catch (loadError) {
      console.error("Greška pri učitavanju korisnika:", loadError)
      setError("Korisnike nije moguće učitati. Provjeri administratorski pristup i prava pristupa.")
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void loadUsers()
  }, [])

  const filteredUsers = useMemo(() => {
    const normalized = search.trim().toLocaleLowerCase()
    if (!normalized) return users
    return users.filter((user) =>
      `${user.imePrezime} ${user.email}`.toLocaleLowerCase().includes(normalized),
    )
  }, [users, search])

  function openCreateForm() {
    setEditingUid(null)
    setForm(createEmptyForm())
    setError("")
    setMessage("")
    setModalOpen(true)
  }

  function openEditForm(user: ManagedUser) {
    if (isAdministrator(user.role)) return
    setEditingUid(user.uid)
    setForm({
      imePrezime: user.imePrezime,
      email: user.email,
      aktivan: user.aktivan,
      permissions: user.permissions,
    })
    setError("")
    setMessage("")
    setModalOpen(true)
  }

  function closeForm() {
    if (saving) return
    setModalOpen(false)
    setEditingUid(null)
    setForm(createEmptyForm())
    setError("")
  }

  function setPermission(module: PermissionModule, action: PermissionAction, checked: boolean) {
    setForm((current) => {
      const permissions = {
        ...current.permissions,
        [module]: { ...current.permissions[module] },
      }

      // Pregled ponuda je obavezan; pristup Dashboardu ostaje po izboru administratora.
      if (module === "quotes" && action === "view") return current

      permissions[module][action] = checked

      if (action === "view" && !checked) {
        permissions[module].create = false
        permissions[module].update = false
        permissions[module].delete = false
      }
      if (action !== "view" && checked) {
        permissions[module].view = true
      }

      return { ...current, permissions }
    })
  }

  async function handleSave(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError("")
    setMessage("")

    const name = form.imePrezime.trim()
    if (editingUid && name.length < 2) {
      setError("Unesi ime i prezime korisnika.")
      return
    }
    const dependencyError = validatePermissionDependencies(form.permissions)
    if (dependencyError) {
      setError(dependencyError)
      return
    }

    try {
      setSaving(true)
      if (editingUid) {
        await updateManagedUser({
          uid: editingUid,
          imePrezime: name,
          aktivan: form.aktivan,
          permissions: form.permissions,
        })
        setMessage("Korisnički podaci i privilegije su sačuvani.")
      } else {
        await createManagedUser({
          login: form.email.trim(),
          permissions: form.permissions,
        })
        setMessage("CNC pristup je dodijeljen.")
      }

      setModalOpen(false)
      setEditingUid(null)
      setForm(createEmptyForm())
      await loadUsers()
    } catch (saveError) {
      console.error("Greška pri spremanju korisnika:", saveError)
      const code =
        typeof saveError === "object" && saveError !== null && "code" in saveError
          ? String((saveError as { code?: unknown }).code ?? "")
          : ""
      const detail = saveError instanceof Error ? saveError.message : "Nepoznata greška."
      if (code === "auth/email-already-in-use" || code.includes("already-exists") || detail.includes("Korisnik s ovom e-mail adresom već postoji")) {
        setError("Korisnik s ovom e-mail adresom već postoji.")
      } else if (code === "permission-denied") {
        setError("Kreiranje profila je odbijeno. Provjeri da li koristiš administratorski račun.")
      } else if (detail.startsWith("Unesite ") || detail.startsWith("Početna lozinka") || detail.startsWith("Pregled ponuda")) {
        setError(detail)
      } else {
        setError(`Korisnika nije moguće sačuvati. ${detail}`)
      }
    } finally {
      setSaving(false)
    }
  }

  async function linkAccount(user: ManagedUser) {
    const login = window.prompt(`eNalog korisničko ime ili e-mail za CNC profil ${user.imePrezime} (${user.email})`)
    if (!login?.trim()) return
    try {
      await linkManagedUser(user.uid, login.trim())
      await loadUsers()
      setMessage("CNC profil je povezan.")
    } catch (err) {
      setError(err instanceof Error ? err.message : "Povezivanje nije uspjelo.")
    }
  }

  return (
    <div className="user-management-page">
      <div className="user-management-header">
        <div>
          <p className="user-management-eyebrow">{t("ADMINISTRACIJA SISTEMA")}</p>
          <h1>{t("Korisnici i privilegije")}</h1>
          <p>{t("CNC pristup i privilegije postojećih eNalog korisnika.")}</p>
        </div>
        <button type="button" className="user-management-primary" onClick={openCreateForm}>
          {t("Dodijeli CNC pristup")}</button>
      </div>

      {message && <div className="user-management-alert is-success" role="status">{message}</div>}
      {error && !modalOpen && <div className="user-management-alert is-error" role="alert">{error}</div>}

      <section className="user-management-card">
        <div className="user-management-toolbar">
          <div>
            <h2>{t("Korisnički računi")}</h2>
            <p>{users.length} {t("korisnika ukupno · Administratorski računi imaju sva prava.")}</p>
          </div>
          <input
            type="search"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
            placeholder={t("Pretraži ime ili e-mail...")}
            aria-label={t("Pretraži korisnike")}
          />
        </div>

        {loading ? (
          <div className="user-management-empty">{t("Učitavanje korisnika...")}</div>
        ) : filteredUsers.length === 0 ? (
          <div className="user-management-empty">{t("Nema korisnika koji odgovaraju pretrazi.")}</div>
        ) : (
          <div className="user-management-table-wrap">
            <table className="user-management-table">
              <thead>
                <tr>
                  <th>{t("Korisnik")}</th>
                  <th>{t("E-mail")}</th>
                  <th>{t("Uloga")}</th>
                  <th>{t("Status")}</th>
                  <th>{t("Dodijeljena prava")}</th>
                  <th>{t("Akcije")}</th>
                </tr>
              </thead>
              <tbody>
                {filteredUsers.map((user) => (
                  <tr key={user.uid}>
                    <td><strong>{user.imePrezime || "Bez imena"}</strong>{user.username && <small> ({user.username})</small>}</td>
                    <td>{user.email}</td>
                    <td>{t(roleLabels[user.role])}</td>
                    <td>
                      <span className={`user-status ${user.aktivan ? "is-active" : "is-inactive"}`}>
                        {user.aktivan ? t("Aktivan") : t("Neaktivan")}
                      </span>
                    </td>
                    <td>{isAdministrator(user.role) ? t("Sva prava") : `${getEnabledPermissionCount(user.permissions)} ${t("privilegija")}`}</td>
                    <td>
                      <div className="user-table-actions">
                        {!user.linked && <button className="user-action-button" onClick={() => void linkAccount(user)}>Poveži eNalog račun</button>}
                        {!isAdministrator(user.role) && (
                          <>
                            <button type="button" className="user-action-button" onClick={() => openEditForm(user)}>{t("Uredi")}</button>

                          </>
                        )}
                        {isAdministrator(user.role) && <span className="user-admin-lock">{t("Zaštićen račun")}</span>}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      <div className="user-management-note">
        <strong>{t("Napomena o finansijskim podacima:")}</strong> {t("korisnik s pravom pregleda ponuda može vidjeti prodajne cijene, interne troškove i maržu pojedinačne ponude. Pristup stranici Analiza dodjeljuje se zasebno.")}</div>

      {modalOpen && (
        <div className="user-modal-backdrop" role="presentation" onMouseDown={(event) => {
          if (event.target === event.currentTarget) closeForm()
        }}>
          <section className="user-modal" role="dialog" aria-modal="true" aria-labelledby="user-modal-title">
            <div className="user-modal-header">
              <div>
                <p className="user-management-eyebrow">{t("KORISNIČKI RAČUN")}</p>
                <h2 id="user-modal-title">{editingUid ? t("Uredi korisnika") : t("Novi korisnik")}</h2>
                <p>{editingUid ? t("Promijeni podatke, status i privilegije.") : t("Kreiraj kalkulanta i odredi mu početne privilegije.")}</p>
              </div>
              <button type="button" className="user-modal-close" onClick={closeForm} aria-label={t("Zatvori")}>×</button>
            </div>

            <form onSubmit={handleSave}>
              <div className="user-form-grid">
                {editingUid ? <strong>{form.imePrezime}</strong> : (
                  <label>eNalog korisničko ime ili e-mail
                    <input value={form.email} onChange={(event) => setForm((current) => ({ ...current, email: event.target.value }))} required />
                  </label>
                )}
                {editingUid && (
                  <label className="user-active-toggle">
                    <input
                      type="checkbox"
                      checked={form.aktivan}
                      onChange={(event) => setForm((current) => ({ ...current, aktivan: event.target.checked }))}
                    />
                    {t("Korisnički račun je aktivan")}</label>
                )}
              </div>

              <div className="user-permissions-heading">
                <div>
                  <h3>{t("Privilegije")}</h3>
                  <p>{t("Označi šta korisnik smije pregledati, kreirati, mijenjati ili brisati.")}</p>
                </div>
                <span>{t("Kalkulant")}</span>
              </div>

              <div className="user-permission-list">
                {PERMISSION_GROUPS.map((group) => (
                  <div className="user-permission-row" key={group.key}>
                    <div className="user-permission-module">
                      <strong>{t(group.label)}</strong>
                      {group.key === "quotes" && <small>{t("Pregled uključuje troškove i maržu ponude.")}</small>}
                    </div>
                    <div className="user-permission-actions">
                      {group.actions.map((action) => {
                        const fixed = group.key === "quotes" && action === "view"
                        return (
                          <label key={action} className={fixed ? "is-fixed" : ""}>
                            <input
                              type="checkbox"
                              checked={form.permissions[group.key][action] === true}
                              disabled={fixed}
                              onChange={(event) => setPermission(group.key, action, event.target.checked)}
                            />
                            {t(ACTION_LABELS[action])}
                          </label>
                        )
                      })}
                    </div>
                  </div>
                ))}
              </div>

              {error && <div className="user-management-alert is-error" role="alert">{error}</div>}

              <div className="user-modal-footer">
                <button type="button" className="user-management-secondary" onClick={closeForm} disabled={saving}>{t("Odustani")}</button>
                <button type="submit" className="user-management-primary" disabled={saving}>
                  {saving ? t("Spremanje...") : editingUid ? t("Sačuvaj izmjene") : t("Dodijeli pristup")}
                </button>
              </div>
            </form>
          </section>
        </div>
      )}
    </div>
  )
}

export default UserManagement
