import { useCallback, useEffect, useState } from 'react'
import { motion } from 'framer-motion'
import { api } from '../api'
import { Button, Card, PageTitle, inputClass, when } from '../ui'

function Score({ value }) {
  const length = 2 * Math.PI * 52
  return (
    <svg viewBox="0 0 120 120" className="h-36 w-36 shrink-0" role="img" aria-label={`Security score ${value} out of 100`}>
      <circle cx="60" cy="60" r="52" fill="none" stroke="var(--line)" strokeWidth="10" />
      <motion.circle
        cx="60" cy="60" r="52" fill="none" strokeWidth="10" strokeLinecap="round"
        stroke={value >= 80 ? 'var(--good)' : value >= 50 ? 'var(--accent)' : 'var(--bad)'}
        strokeDasharray={length}
        initial={{ strokeDashoffset: length }}
        animate={{ strokeDashoffset: length * (1 - value / 100) }}
        transition={{ duration: 0.9 }}
        transform="rotate(-90 60 60)"
      />
      <text x="60" y="62" textAnchor="middle" fontSize="28" fontWeight="700" fill="var(--text)">{value}</text>
      <text x="60" y="80" textAnchor="middle" fontSize="10" fill="var(--muted)">out of 100</text>
    </svg>
  )
}

export default function Dashboard({ user }) {
  const [data, setData] = useState(null)
  const [q, setQ] = useState('')
  const [error, setError] = useState('')

  const load = useCallback(
    () => api(`/dashboard?q=${encodeURIComponent(q)}`).then(setData).catch((e) => setError(e.message)),
    [q],
  )
  useEffect(() => {
    const timer = setTimeout(load, q ? 300 : 0) // wait until typing pauses
    return () => clearTimeout(timer)
  }, [load, q])

  if (!data) return <p className="text-muted">{error || 'Loading…'}</p>

  const forget = (id) => api(`/devices/${id}`, { method: 'DELETE' }).then(load).catch((e) => setError(e.message))
  const empty = <p className="text-sm text-muted">Nothing matches.</p>

  return (
    <>
      <PageTitle title={`Hello, ${user.name}`} subtitle="Here is how safe your account looks today." />
      <input
        className={`${inputClass} mb-5`}
        placeholder="Search sign-ins, devices and vault items…"
        aria-label="Search"
        value={q}
        maxLength={60}
        onChange={(e) => setQ(e.target.value)}
      />
      {error && <p className="mb-3 text-sm text-bad">{error}</p>}

      <div className="grid gap-5 lg:grid-cols-2">
        <Card title="Security score">
          <div className="flex flex-wrap items-center gap-5">
            <Score value={data.score} />
            <ul className="space-y-1 text-sm">
              {data.checks.map((c) => (
                <li key={c.label} className={c.ok ? 'text-good' : 'text-bad'}>{c.ok ? '✓' : '✗'} {c.label}</li>
              ))}
            </ul>
          </div>
        </Card>

        <Card title="Overview">
          <div className="grid grid-cols-3 gap-3 text-center">
            {[['Encrypted items', data.stats.vault], ['Trusted devices', data.stats.devices], ['Failed sign-ins, 24 h', data.stats.failures]].map(([label, n]) => (
              <div key={label} className="rounded-xl border border-line p-3">
                <p className="font-display text-4xl font-semibold text-accent">{n}</p>
                <p className="text-xs text-muted">{label}</p>
              </div>
            ))}
          </div>
          <h3 className="mt-4 mb-2 text-sm font-semibold">Vault items</h3>
          {data.items.length === 0 ? empty : (
            <ul className="space-y-1 text-sm">
              {data.items.map((i) => <li key={i.id}>🔒 {i.title} <span className="text-muted">({i.size} bytes)</span></li>)}
            </ul>
          )}
        </Card>

        <Card title="Sign-in history">
          {data.events.length === 0 ? empty : (
            <ul className="max-h-72 space-y-2 overflow-y-auto text-sm">
              {data.events.map((e) => (
                <li key={e.id} className="flex flex-wrap justify-between gap-2 border-b border-line pb-1">
                  <span className={e.result === 'success' ? 'text-good' : 'text-bad'}>{e.result}</span>
                  <span className="text-muted">{e.device} · {e.ip} · {when(e.created_at)}</span>
                </li>
              ))}
            </ul>
          )}
        </Card>

        <Card title="Trusted devices">
          {data.devices.length === 0 ? empty : (
            <ul className="space-y-2 text-sm">
              {data.devices.map((d) => (
                <li key={d.id} className="flex items-center justify-between gap-2">
                  <span>{d.label} <span className="text-muted">· {d.ip} · {when(d.last_seen_at)}</span></span>
                  <Button variant="danger" onClick={() => forget(d.id)}>Remove</Button>
                </li>
              ))}
            </ul>
          )}
        </Card>
      </div>
    </>
  )
}
