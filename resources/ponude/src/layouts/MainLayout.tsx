import { useLanguage } from "../i18n"
import { NavLink, Outlet, useNavigate } from 'react-router-dom'
import { LanguageSwitcher } from "../i18n"
import { useAuth } from '../auth/AuthContext'
import { hasPermission, isAdministrator, roleLabels } from '../auth/permissions'
import './MainLayout.css'
import './AuthHeader.css'

function MainLayout() {
  const { t } = useLanguage()

  const { profile, logout } = useAuth()
  const navigate = useNavigate()
  const isAdmin = isAdministrator(profile?.role)
  const can = (module: Parameters<typeof hasPermission>[1], action: Parameters<typeof hasPermission>[2] = 'view') =>
    hasPermission(profile, module, action)
  const displayName = profile?.imePrezime || profile?.email || 'Korisnik'
  const roleLabel = t(roleLabels[profile?.role ?? 'kalkulant'])
  const avatar = displayName
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase() || 'K'

  async function handleLogout() {
    try {
      await logout()
    } catch (error) {
      console.error('Greška pri odjavi:', error)
      window.alert('Odjava nije uspjela. Pokušajte ponovo.')
    }
  }

  const hasDatabaseLinks = ['customers', 'materials', 'machines', 'treatments'].some(
    (module) => can(module as 'customers' | 'materials' | 'machines' | 'treatments', 'view'),
  )

  return (
    <div className="app-layout">
      <aside className="sidebar">
        <div className="sidebar-logo">
          <div className="logo-box">{t("CNC")}</div>
          <div>
            <div className="logo-title">{t("CNC Quoting")}</div>
            <div className="logo-subtitle">{t("System")}</div>
          </div>
        </div>

        <nav className="sidebar-nav">
          <div className="nav-section-title">{t("GLAVNO")}</div>

          {can('dashboard', 'view') && (
            <NavLink to="/" end className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
              <span className="nav-icon">⌂</span><span>{t("Dashboard")}</span>
            </NavLink>
          )}

          {can('quotes', 'create') && (
            <NavLink
              to="/new-quote"
              onClick={(event) => {
                // "Nova ponuda" uvijek znači potpuno novu, praznu kalkulaciju,
                // čak i kada je korisnik već na ovoj ruti ili uređuje spremljenu ponudu.
                const isModifiedClick =
                  event.button !== 0 || event.metaKey || event.altKey || event.ctrlKey || event.shiftKey
                if (!isModifiedClick) {
                  event.preventDefault()
                  navigate(`/new-quote?new=${typeof crypto !== "undefined" && crypto.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`}`, { state: null })
                }
              }}
              className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}
            >
              <span className="nav-icon">＋</span><span>{t("Nova ponuda")}</span>
            </NavLink>
          )}

          {can('quotes', 'view') && (
            <NavLink to="/quotes" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
              <span className="nav-icon">▤</span><span>{t("Pretraži ponude")}</span>
            </NavLink>
          )}

          {can('positions', 'view') && (
            <NavLink to="/positions" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
              <span className="nav-icon">⌕</span><span>{t("Pretraži poziciju")}</span>
            </NavLink>
          )}

          {can('history', 'view') && (
            <NavLink to="/position-history" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
              <span className="nav-icon">↺</span><span>{t("Historija kalkulacija")}</span>
            </NavLink>
          )}

          {can('analysis', 'view') && (
            <NavLink to="/analysis" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
              <span className="nav-icon">▥</span><span>{t("Analiza")}</span>
            </NavLink>
          )}

          {(hasDatabaseLinks || isAdmin) && (
            <>
              <div className="nav-divider" />
              <div className="nav-section-title">{t("BAZA PODATAKA")}</div>

              {can('customers', 'view') && (
                <NavLink to="/customers" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
                  <span className="nav-icon">♙</span><span>{t("Kupci")}</span>
                </NavLink>
              )}

              {can('materials', 'view') && (
                <NavLink to="/materials" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
                  <span className="nav-icon">◆</span><span>{t("Materijali")}</span>
                </NavLink>
              )}

              {can('machines', 'view') && (
                <NavLink to="/machines" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
                  <span className="nav-icon">⚙</span><span>{t("Mašine i satnice")}</span>
                </NavLink>
              )}

              {can('treatments', 'view') && (
                <NavLink to="/treatments" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
                  <span className="nav-icon">◈</span><span>{t("Obrade")}</span>
                </NavLink>
              )}
            </>
          )}

          {isAdmin && (
            <>
              <div className="nav-divider" />
              <div className="nav-section-title">{t("POSTAVKE")}</div>
              <NavLink to="/users" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
                <span className="nav-icon">♙</span><span>{t("Korisnici i privilegije")}</span>
              </NavLink>
              <NavLink to="/pdf-designer" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}><span className="nav-icon">▧</span><span>{t("PDF Designer")}</span></NavLink>
              <NavLink to="/activity-log" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
                <span className="nav-icon">☷</span><span>{t("Evidencija aktivnosti")}</span>
              </NavLink>
              <NavLink to="/settings" className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
                <span className="nav-icon">⚙</span><span>{t("Postavke")}</span>
              </NavLink>
            </>
          )}
        </nav>

        <div className="sidebar-footer">
          <div className="footer-status">
            <span className="status-dot" /><span>{t("Sistem aktivan")}</span>
          </div>
          <div className="version">{t("CNC Quoting System v1.0")}</div>
        </div>
      </aside>

      <div className="main-area">
        <header className="top-header">
          <div className="breadcrumb">{t("CNC Quoting System")}</div>
          <div className="header-right-actions">
            <LanguageSwitcher />
            <div className="header-user">
              <div className="header-user-info">
                <strong>{displayName}{profile?.username ? ` (${profile.username})` : ""}</strong>
                <span>{roleLabel}</span>
              </div>
              <div className="header-avatar" aria-label={`Korisnik ${displayName}`}>
                {avatar}
              </div>
              <NavLink className="header-logout" to="/settings/account">{t("Postavke računa")}</NavLink>
              <button type="button" className="header-logout" onClick={handleLogout}>
                {t("Odjava")}
              </button>
            </div>
          </div>
        </header>

        <main className="page-content"><Outlet /></main>
      </div>
    </div>
  )
}

export default MainLayout
