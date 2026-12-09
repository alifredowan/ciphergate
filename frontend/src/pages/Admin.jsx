import { useCallback, useEffect, useState } from 'react'
import { api } from '../api'
import { Alert, Button, Card, PageTitle, inputClass, when } from '../ui'

export default function Admin() {
  const [q, setQ] = useState('')
  const [users, setUsers] = useState([])
  const [entries, setEntries] = useState([])
  const [report, setReport] = useState(null)
  const [error, setError] = useState('')
  const fail = (e) => setError(e.message)

  const loadUsers = useCallback(() => api(`/admin/users?q=${encodeURIComponent(q)}`).then((r) => setUsers(r.users)).catch(fail), [q])
  const loadAudit = () => api('/admin/audit').then((r) => setEntries(r.entries)).catch(fail)

  useEffect(() => {
    const timer = setTimeout(loadUsers, 250)
    return () => clearTimeout(timer)
  }, [loadUsers])
  useEffect(() => { loadAudit() }, [])

  const verify = (tamper_id) => api('/admin/audit/verify', { method: 'POST', body: { tamper_id } }).then(setReport).catch(fail)
  const unlock = (id) => api(`/admin/users/${id}/unlock`, { method: 'POST' }).then(() => { loadUsers(); loadAudit() }).catch(fail)

  return (
    <>
      <PageTitle title="Admin" subtitle="Everyone who signed up, who is locked out, and a tamper-proof log of what happened." />
      <Alert>{error}</Alert>
      <Card title="Users">
        <input className={`${inputClass} mb-3`} placeholder="Search by name, username or email…" aria-label="Search users" value={q} maxLength={60} onChange={(e) => setQ(e.target.value)} />
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="text-muted">
              <tr>{['Username', 'Name', 'Email', 'Role', 'Items', 'Devices', 'Status'].map((h) => <th key={h} className="p-2">{h}</th>)}</tr>
            </thead>
            <tbody>
              {users.map((u) => (
                <tr key={u.id} className="border-t border-line">
                  <td className="p-2">{u.username}</td>
                  <td className="p-2">{u.name}</td>
                  <td className="p-2">{u.email}</td>
                  <td className="p-2">{u.role}</td>
                  <td className="p-2">{u.vault_items_count}</td>
                  <td className="p-2">{u.devices_count}</td>
                  <td className="p-2">
                    {u.locked ? <Button variant="danger" onClick={() => unlock(u.id)}>Locked: unlock</Button> : <span className="text-good">Active</span>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Card>

      <Card
        title="Audit log"
        className="mt-5"
        action={
          <div className="flex flex-wrap gap-2">
            <Button onClick={() => verify(null)}>Verify signatures</Button>
            <Button variant="ghost" disabled={!entries.length} onClick={() => verify(entries[entries.length - 1].id)}>Simulate tampering</Button>
          </div>
        }
      >
        {report && (
          <div className="mb-3">
            <Alert tone={report.intact ? 'good' : 'bad'}>
              {report.intact
                ? `All ${report.checked} entries have valid hashes and RSA signatures.`
                : report.broken.map((b) => `Entry #${b.id} failed: ${b.reasons.join(', ')}.`).join(' ')}
            </Alert>
          </div>
        )}
        <ul className="max-h-96 space-y-2 overflow-y-auto text-sm">
          {entries.map((e) => (
            <li key={e.id} className="border-b border-line pb-1">
              <p>#{e.id} <b>{e.action}</b> {e.details} <span className="text-muted">· user {e.user_id ?? '-'} · {e.ip} · {when(e.stamp)}</span></p>
              <p className="mono text-xs text-muted">hash {e.hash.slice(0, 32)}… · signature {e.signature.slice(0, 32)}…</p>
            </li>
          ))}
        </ul>
      </Card>
    </>
  )
}
