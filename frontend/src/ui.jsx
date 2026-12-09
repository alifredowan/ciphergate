import { useEffect, useState } from 'react'
import { motion } from 'framer-motion'

export const Card = ({ title, action, children, className = '' }) => (
  <motion.section
    initial={{ opacity: 0, y: 10 }}
    animate={{ opacity: 1, y: 0 }}
    className={`rounded-2xl border border-line bg-panel p-5 ${className}`}
  >
    {(title || action) && (
      <header className="mb-3 flex items-center justify-between gap-3">
        <h2 className="text-base font-semibold">{title}</h2>
        {action}
      </header>
    )}
    {children}
  </motion.section>
)

export function Button({ variant = 'primary', className = '', ...props }) {
  const style = {
    primary: 'bg-accent text-on-accent font-semibold hover:brightness-110',
    ghost: 'border border-line hover:border-accent',
    danger: 'border border-bad text-bad hover:bg-bad/10',
  }[variant]
  return <button type="button" {...props} className={`rounded-lg px-4 py-2 text-sm transition ${style} ${className}`} />
}

export const inputClass = 'w-full rounded-lg border border-line bg-bg px-3 py-2 text-sm text-text placeholder:text-muted'

export const Field = ({ label, ...props }) => (
  <label className="block">
    <span className="mb-1 block text-sm text-muted">{label}</span>
    <input {...props} className={inputClass} />
  </label>
)

export const Alert = ({ tone = 'bad', children }) =>
  children ? (
    <div role="alert" className={`rounded-lg border px-3 py-2 text-sm ${tone === 'good' ? 'border-good text-good' : 'border-bad text-bad'}`}>
      {children}
    </div>
  ) : null

export const PageTitle = ({ title, subtitle }) => (
  <div className="mb-5">
    <h1 className="text-2xl font-bold">{title}</h1>
    <p className="text-sm text-muted">{subtitle}</p>
  </div>
)

/** Handles busy state, errors and the lockout countdown for any form. */
export function useAction() {
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [locked, setLocked] = useState(0)

  useEffect(() => {
    if (locked <= 0) return
    const timer = setTimeout(() => setLocked((s) => s - 1), 1000)
    return () => clearTimeout(timer)
  }, [locked])

  async function run(fn) {
    setError('')
    setBusy(true)
    try {
      await fn()
    } catch (e) {
      if (e.data?.locked_seconds) setLocked(e.data.locked_seconds)
      const left = e.data?.attempts_left
      setError(left ? `${e.message} ${left} attempt${left > 1 ? 's' : ''} left.` : e.message)
    } finally {
      setBusy(false)
    }
  }

  const alert = (
    <Alert>{locked > 0 ? `Locked. Try again in ${locked} s.` : error.includes('Temporarily locked') ? '' : error}</Alert>
  )

  return { run, busy, locked, alert }
}

export const when = (iso) => new Date(iso).toLocaleString()
