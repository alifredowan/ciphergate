import { useRef, useState } from 'react'
import { api, rsaEncrypt } from '../api'
import { Button, Card, PageTitle, inputClass } from '../ui'

const Log = ({ lines }) =>
  lines.length > 0 && (
    <ul className="mono mt-3 space-y-1 rounded-md bg-line/40 p-3 text-xs">
      {lines.map(([tone, text], i) => (
        <li key={i} className={tone === 'good' ? 'text-good' : tone === 'bad' ? 'text-bad' : 'text-muted'}>{text}</li>
      ))}
    </ul>
  )

function SqlInjection() {
  const [input, setInput] = useState("' OR '1'='1")
  const [lines, setLines] = useState([])
  const attack = async () => {
    try {
      const r = await api('/lab/sqli', { method: 'POST', body: { input } })
      setLines([
        ['bad', `If we glued strings (never run): ${r.unsafe_sql}`],
        ['muted', `What really ran: ${r.safe_sql}`],
        ['muted', `Bound value: ${JSON.stringify(r.bindings)}`],
        ['good', `Blocked: the input was treated as plain text. Rows matched: ${r.matches}`],
      ])
    } catch (e) {
      setLines([['bad', e.message]])
    }
  }
  return (
    <Card title="1. SQL injection">
      <div className="flex gap-2">
        <input className={inputClass} aria-label="SQL injection input" value={input} maxLength={100} onChange={(e) => setInput(e.target.value)} />
        <Button onClick={attack}>Attack</Button>
      </div>
      <Log lines={lines} />
    </Card>
  )
}

function Xss() {
  const [input, setInput] = useState('<img src=x onerror="alert(1)">')
  const [shown, setShown] = useState('')
  const [lines, setLines] = useState([])
  const target = useRef(null)

  const attack = () => {
    setShown(input)
    setTimeout(() => setLines([
      ['muted', `HTML React actually wrote: ${target.current.innerHTML}`],
      ['good', 'Blocked: the tags were escaped, so nothing ran.'],
    ]))
  }

  // Second layer: even a script forced into the page is refused by the CSP header.
  const forceScript = () => {
    let blocked = false
    const onViolation = () => { blocked = true }
    document.addEventListener('securitypolicyviolation', onViolation)
    const script = document.createElement('script')
    script.textContent = 'window.__hacked = true'
    document.body.appendChild(script)
    setTimeout(() => {
      document.removeEventListener('securitypolicyviolation', onViolation)
      script.remove()
      const ran = window.__hacked === true
      delete window.__hacked
      setLines([ran
        ? ['bad', 'The script ran: open the app from the Laravel server, which sends the CSP header.']
        : ['good', `Blocked: the inline script did not run${blocked ? ' (Content-Security-Policy violation)' : ''}.`]])
    }, 100)
  }

  return (
    <Card title="2. Cross-site scripting (XSS)">
      <div className="flex flex-wrap gap-2">
        <input className={`${inputClass} flex-1`} aria-label="XSS input" value={input} onChange={(e) => setInput(e.target.value)} />
        <Button onClick={attack}>Post comment</Button>
        <Button variant="ghost" onClick={forceScript}>Force a script</Button>
      </div>
      {shown && <p ref={target} className="mono mt-3 rounded-lg border border-line p-2 text-sm">{shown}</p>}
      <Log lines={lines} />
    </Card>
  )
}

function Csrf() {
  const [lines, setLines] = useState([])
  const send = async (csrf) => {
    const label = csrf ? 'Real app request (with token)' : 'Forged request (no token)'
    try {
      const r = await api('/lab/transfer', { method: 'POST', csrf })
      setLines((l) => [...l, [csrf ? 'good' : 'bad', `${label}: 200 ${r.message}`]])
    } catch (e) {
      setLines((l) => [...l, ['good', `${label}: ${e.status} ${e.message} (blocked)`]])
    }
  }
  return (
    <Card title="3. Cross-site request forgery (CSRF)">
      <p className="mb-2 text-sm text-muted">Another website can make your browser send cookies, but it cannot read the secret token.</p>
      <div className="flex flex-wrap gap-2">
        <Button onClick={() => send(false)}>Send forged request</Button>
        <Button variant="ghost" onClick={() => send(true)}>Send genuine request</Button>
      </div>
      <Log lines={lines} />
    </Card>
  )
}

function BruteForce() {
  const [lines, setLines] = useState([])
  const [busy, setBusy] = useState(false)
  const attack = async () => {
    setBusy(true)
    setLines([])
    const username = `target_${Math.floor(Math.random() * 1e6)}` // never a real account
    for (const guess of ['123456', 'password', 'qwerty', 'letmein', 'admin123']) {
      try {
        const password_cipher = await rsaEncrypt(guess, 'guess')
        await api('/login', { method: 'POST', body: { username, password_cipher } })
      } catch (e) {
        const locked = e.status === 429
        setLines((l) => [...l, [locked ? 'good' : 'muted', `${guess}: ${e.message}${e.data?.locked_seconds ? ` (${e.data.locked_seconds} s)` : ''}`]])
      }
    }
    setBusy(false)
  }
  return (
    <Card title="4. Brute-force guessing">
      <p className="mb-2 text-sm text-muted">Tries five common passwords against a throwaway username.</p>
      <Button onClick={attack} disabled={busy}>Start guessing</Button>
      <Log lines={lines} />
    </Card>
  )
}

export default function AttackLab() {
  return (
    <>
      <PageTitle title="Attack Lab" subtitle="Go on, try to break in. Watch how each defence answers. Only available in demo mode." />
      <div className="grid gap-5 lg:grid-cols-2">
        <SqlInjection />
        <Xss />
        <Csrf />
        <BruteForce />
      </div>
    </>
  )
}
