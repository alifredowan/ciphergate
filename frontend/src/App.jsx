import { useEffect, useState, useSyncExternalStore } from 'react'
import { NavLink, Navigate, Route, Routes, useNavigate } from 'react-router-dom'
import { AnimatePresence, motion } from 'framer-motion'
import { api, loadServerKey, xray } from './api'
import { Button } from './ui'
import { Login, Recover, Register } from './pages/Auth'
import Dashboard from './pages/Dashboard'
import Vault from './pages/Vault'
import AttackLab from './pages/AttackLab'
import Playground from './pages/Playground'
import Admin from './pages/Admin'
import Cipher from './pages/Cipher'
import Hash from './pages/Hash'
import Mailbox from './pages/Mailbox'

function XRayPanel({ open, onClose }) {
  const steps = useSyncExternalStore(xray.subscribe, xray.get)
  return (
    <AnimatePresence>
      {open && (
        <motion.aside
          initial={{ x: '100%' }}
          animate={{ x: 0 }}
          exit={{ x: '100%' }}
          transition={{ type: 'tween', duration: 0.25 }}
          className="fixed inset-y-0 right-0 z-30 w-full max-w-sm overflow-y-auto border-l border-line bg-panel p-4 shadow-2xl"
        >
          <div className="mb-3 flex items-center justify-between">
            <h2 className="font-semibold text-accent">X-Ray: what just happened</h2>
            <div className="flex gap-2">
              <Button variant="ghost" onClick={xray.clear}>Clear</Button>
              <Button variant="ghost" onClick={onClose}>Close</Button>
            </div>
          </div>
          {steps.length === 0 && <p className="text-sm text-muted">Sign in or encrypt something to see each security step.</p>}
          <ol className="space-y-2">
            {steps.map((s) => (
              <motion.li key={s.id} initial={{ opacity: 0, x: 20 }} animate={{ opacity: 1, x: 0 }} className="rounded-lg border border-line p-3">
                <p className="text-sm font-medium">{s.title}</p>
                <p className="mono text-xs text-muted">{s.detail}</p>
                <p className="mt-1 text-[11px] text-muted">{s.at}</p>
              </motion.li>
            ))}
          </ol>
        </motion.aside>
      )}
    </AnimatePresence>
  )
}

export default function App() {
  const [user, setUser] = useState(undefined)
  const [demo, setDemo] = useState(false)
  const [open, setOpen] = useState(false)
  const [theme, setTheme] = useState(() => localStorage.getItem('theme') || 'dark')
  const navigate = useNavigate()

  useEffect(() => {
    api('/me').then((r) => setUser(r.user)).catch(() => setUser(null))
    loadServerKey().then((k) => setDemo(k.demo)).catch(() => {})
  }, [])

  useEffect(() => {
    document.documentElement.dataset.theme = theme
    localStorage.setItem('theme', theme)
  }, [theme])

  if (user === undefined) return <p className="p-8 text-muted">Loading…</p>

  async function logout() {
    await api('/logout', { method: 'POST' }).catch(() => {})
    setUser(null)
    navigate('/login')
  }

  const links = [
    ...(user
      ? [['/dashboard', 'Dashboard'], ['/vault', 'RSA Vault'], ['/cipher', 'Cipher Tool'], ['/hash', 'Hash Tool'], ...(user.role === 'admin' ? [['/admin', 'Admin']] : [])]
      : [['/login', 'Sign in'], ['/register', 'Register']]),
    ['/playground', 'RSA Playground'],
    ...(demo ? [['/lab', 'Attack Lab'], ['/mailbox', 'Demo Mailbox']] : []),
  ]
  const signedIn = (page) => (user ? page : <Navigate to="/login" replace />)
  const signedOut = (page) => (user ? <Navigate to="/dashboard" replace /> : page)

  return (
    <>
      <header className="sticky top-0 z-20 border-b border-line bg-panel/90 backdrop-blur">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
          <span className="text-lg font-bold tracking-tight">
            <span className="text-accent">Cipher</span>Gate
          </span>
          <nav className="flex flex-1 flex-wrap gap-1">
            {links.map(([to, label]) => (
              <NavLink
                key={to}
                to={to}
                className={({ isActive }) => `rounded-lg px-3 py-1.5 text-sm ${isActive ? 'bg-accent/15 text-accent' : 'text-muted hover:text-text'}`}
              >
                {label}
              </NavLink>
            ))}
          </nav>
          <Button variant="ghost" onClick={() => setTheme(theme === 'dark' ? 'light' : 'dark')}>
            {theme === 'dark' ? 'Light' : 'Dark'}
          </Button>
          {demo && <Button variant="ghost" onClick={() => setOpen(!open)}>X-Ray</Button>}
          {user && <Button variant="ghost" onClick={logout}>Sign out</Button>}
        </div>
      </header>

      <main className="mx-auto max-w-6xl px-4 py-8">
        <Routes>
          <Route path="/login" element={signedOut(<Login onSignedIn={setUser} />)} />
          <Route path="/register" element={signedOut(<Register onSignedIn={setUser} />)} />
          <Route path="/recover" element={signedOut(<Recover />)} />
          <Route path="/dashboard" element={signedIn(<Dashboard user={user} />)} />
          <Route path="/vault" element={signedIn(<Vault />)} />
          <Route path="/cipher" element={signedIn(<Cipher />)} />
          <Route path="/hash" element={signedIn(<Hash />)} />
          <Route path="/admin"element={signedIn(user?.role === 'admin' ? <Admin /> : <Navigate to="/dashboard" replace />)} />
          <Route path="/playground" element={<Playground />} />
          <Route path="/lab" element={<AttackLab />} />
          <Route path="/mailbox" element={<Mailbox />} />
          <Route path="*" element={<Navigate to={user ? '/dashboard' : '/login'} replace />} />
        </Routes>
      </main>

      <XRayPanel open={open} onClose={() => setOpen(false)} />
    </>
  )
}
