import { useEffect, useState } from 'react'
import { motion } from 'framer-motion'

export const Card = ({ title, action, children, className = '' }) => (
  <motion.section
    initial={{ opacity: 0, y: 10 }}
    animate={{ opacity: 1, y: 0 }}
    className={`soft-shadow rounded-xl border border-line bg-panel p-6 ${className}`}
  >
    {(title || action) && (
      <header className="mb-4 flex items-center justify-between gap-3">
        <h2 className="text-lg font-semibold">{title}</h2>
        {action}
      </header>
    )}
    {children}
  </motion.section>
)

export function Button({ variant = 'primary', className = '', ...props }) {
  const style = {
    primary: 'bg-accent text-on-accent font-medium hover:brightness-95 active:translate-y-px',
    ghost: 'border border-line text-text hover:bg-line/40',
    danger: 'border border-bad text-bad hover:bg-bad/10',
  }[variant]
  return <button type="button" {...props} className={`rounded-md px-4 py-2 text-sm transition ${style} ${className}`} />
}

export const inputClass = 'w-full rounded-md border border-line bg-panel px-3 py-2 text-sm text-text placeholder:text-muted/70 focus:border-accent'

export const Field = ({ label, ...props }) => (
  <label className="block">
    <span className="mb-1 block text-sm font-medium text-text/80">{label}</span>
    <input {...props} className={inputClass} />
  </label>
)

export const Alert = ({ tone = 'bad', children }) =>
  children ? (
    <div
      role="alert"
      className={`rounded-md border-l-4 px-3 py-2 text-sm ${tone === 'good' ? 'border-good bg-good/10 text-good' : 'border-bad bg-bad/10 text-bad'}`}
    >
      {children}
    </div>
  ) : null

export const PageTitle = ({ title, subtitle }) => (
  <div className="mb-6">
    <h1 className="text-3xl font-semibold">{title}</h1>
    <p className="mt-1 max-w-2xl text-[15px] text-muted">{subtitle}</p>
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
    <Alert>{locked > 0 ? `Too many tries. Take a breath and try again in ${locked} s.` : error.includes('Temporarily locked') ? '' : error}</Alert>
  )

  return { run, busy, locked, alert }
}

export const when = (iso) => new Date(iso).toLocaleString()
