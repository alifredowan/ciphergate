import { useEffect, useState } from 'react'
import { api } from '../api'
import { Button, Card, PageTitle, when } from '../ui'

export default function Mailbox() {
  const [mails, setMails] = useState([])
  const load = () => api('/lab/mailbox').then((r) => setMails(r.mails)).catch(() => setMails([]))
  useEffect(() => { load() }, [])

  return (
    <>
      <PageTitle title="Demo Mailbox" subtitle="Every email the app would have sent. Demo mode only, because anyone can read it." />
      <Card title={`${mails.length} messages`} action={<Button variant="ghost" onClick={load}>Refresh</Button>}>
        <ul className="space-y-3">
          {mails.map((m) => (
            <li key={m.id} className="rounded-lg border border-line p-3">
              <p className="font-medium">{m.subject}</p>
              <p className="text-xs text-muted">To {m.to} · {when(m.created_at)}</p>
              <pre className="mt-2 whitespace-pre-wrap font-sans text-sm">{m.body}</pre>
            </li>
          ))}
        </ul>
      </Card>
    </>
  )
}
