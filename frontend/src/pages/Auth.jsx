import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import QRCode from 'qrcode'
import { api, rsaEncrypt } from '../api'
import { Alert, Button, Card, Field, PageTitle, useAction } from '../ui'

const Shell = ({ title, subtitle, children }) => (
  <div className="mx-auto mt-4 max-w-md">
    <PageTitle title={title} subtitle={subtitle} />
    <Card>{children}</Card>
  </div>
)

const rules = (password, username) => [
  ['10 or more characters', password.length >= 10 && password.length <= 72],
  ['Uppercase letter', /[A-Z]/.test(password)],
  ['Lowercase letter', /[a-z]/.test(password)],
  ['Number', /\d/.test(password)],
  ['Symbol', /[^A-Za-z0-9]/.test(password)],
  ['Does not contain your username', !!password && !(username && password.toLowerCase().includes(username.toLowerCase()))],
]

function Strength({ password, username = '' }) {
  const list = rules(password, username)
  const passed = list.filter(([, ok]) => ok).length
  const color = passed === list.length ? 'bg-good' : passed >= 4 ? 'bg-accent' : 'bg-bad'
  return (
    <div>
      <div className="mb-2 h-1.5 rounded bg-line">
        <div className={`h-1.5 rounded transition-all ${color}`} style={{ width: `${password ? (passed / list.length) * 100 : 0}%` }} />
      </div>
      <ul className="grid grid-cols-2 gap-x-3 text-xs">
        {list.map(([label, ok]) => (
          <li key={label} className={ok ? 'text-good' : 'text-muted'}>{ok ? '✓' : '○'} {label}</li>
        ))}
      </ul>
    </div>
  )
}

const RecoveryKey = ({ value }) => (
  <div className="rounded-md border border-warm bg-warm/10 p-3">
    <p className="text-sm font-semibold">Your recovery key. We only show it once.</p>
    <p className="mono my-1 text-lg">{value}</p>
    <p className="text-xs text-muted">Please write it down somewhere safe. If you forget your password, you will need this key and the code we email you.</p>
  </div>
)

/** Step 2: either enter a code, or first scan the QR code. */
function SecondFactor({ setup, onSignedIn }) {
  const [code, setCode] = useState('')
  const [qr, setQr] = useState('')
  const action = useAction()
  const navigate = useNavigate()

  if (setup.otpauth && !qr) QRCode.toDataURL(setup.otpauth, { margin: 1, width: 200 }).then(setQr)

  const submit = (e) => {
    e.preventDefault()
    action.run(async () => {
      const { user } = await api('/otp', { method: 'POST', body: { code } })
      onSignedIn(user)
      navigate('/dashboard')
    })
  }

  return (
    <Shell title="One more step" subtitle="Open your authenticator app and type the 6-digit code it shows.">
      <form onSubmit={submit} className="space-y-4">
        {setup.recovery_key && <RecoveryKey value={setup.recovery_key} />}
        {setup.step === 'setup' && (
          <div className="text-center">
            <p className="mb-2 text-sm text-muted">First time? Scan this with Google or Microsoft Authenticator.</p>
            {qr && <img src={qr} alt="QR code for your authenticator app" className="mx-auto rounded-lg" />}
            <p className="mono mt-2 text-xs text-muted" data-testid="totp-secret">{setup.secret}</p>
          </div>
        )}
        <input
          value={code}
          onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
          inputMode="numeric"
          autoComplete="one-time-code"
          aria-label="6-digit code"
          placeholder="••••••"
          className="mono w-full rounded-md border border-line bg-panel py-3 text-center text-3xl tracking-[0.5em]"
          autoFocus
        />
        {action.alert}
        <Button type="submit" className="w-full" disabled={code.length !== 6 || action.busy || action.locked > 0}>Verify</Button>
      </form>
    </Shell>
  )
}

export function Login({ onSignedIn }) {
  const [form, setForm] = useState({ username: '', password: '' })
  const [second, setSecond] = useState(null)
  const action = useAction()

  if (second) return <SecondFactor setup={second} onSignedIn={onSignedIn} />

  const submit = (e) => {
    e.preventDefault()
    action.run(async () => {
      const password_cipher = await rsaEncrypt(form.password)
      setSecond(await api('/login', { method: 'POST', body: { username: form.username, password_cipher } }))
    })
  }
  const bind = (key) => ({ value: form[key], onChange: (e) => setForm({ ...form, [key]: e.target.value }), required: true })

  return (
    <Shell title="Welcome back" subtitle="Sign in to see your dashboard. Your password is locked with RSA before it leaves this page.">
      <form onSubmit={submit} className="space-y-4">
        <Field label="Username" autoComplete="username" {...bind('username')} />
        <Field label="Password" type="password" autoComplete="current-password" {...bind('password')} />
        {action.alert}
        <Button type="submit" className="w-full" disabled={action.busy || action.locked > 0}>
          {action.busy ? 'Checking…' : 'Sign in'}
        </Button>
        <div className="flex justify-between text-sm">
          <Link to="/recover" className="text-accent underline underline-offset-4">Forgot your password?</Link>
          <Link to="/register" className="text-accent underline underline-offset-4">New here? Create an account</Link>
        </div>
      </form>
    </Shell>
  )
}

export function Register({ onSignedIn }) {
  const [form, setForm] = useState({ name: '', username: '', email: '', password: '', confirm: '' })
  const [second, setSecond] = useState(null)
  const action = useAction()

  if (second) return <SecondFactor setup={second} onSignedIn={onSignedIn} />

  const strong = rules(form.password, form.username).every(([, ok]) => ok)
  const submit = (e) => {
    e.preventDefault()
    action.run(async () => {
      if (form.password !== form.confirm) throw new Error('Those two passwords are different. Please check them.')
      const { name, username, email } = form
      const password_cipher = await rsaEncrypt(form.password)
      setSecond(await api('/register', { method: 'POST', body: { name, username, email, password_cipher } }))
    })
  }
  const bind = (key) => ({ value: form[key], onChange: (e) => setForm({ ...form, [key]: e.target.value }), required: true })

  return (
    <Shell title="Create your account" subtitle="It takes a minute. We will make you a personal RSA-2048 key pair to protect your vault.">
      <form onSubmit={submit} className="space-y-4">
        <Field label="Full name" {...bind('name')} />
        <Field label="Username (3 to 20 letters, numbers or _)" autoComplete="username" {...bind('username')} />
        <Field label="Email" type="email" {...bind('email')} />
        <Field label="Password" type="password" autoComplete="new-password" {...bind('password')} />
        <Strength password={form.password} username={form.username} />
        <Field label="Confirm password" type="password" autoComplete="new-password" {...bind('confirm')} />
        {action.alert}
        <Button type="submit" className="w-full" disabled={!strong || action.busy}>
          {action.busy ? 'Making your keys, one moment…' : 'Register'}
        </Button>
      </form>
    </Shell>
  )
}

export function Recover() {
  const [form, setForm] = useState({ email: '', code: '', recovery: '', password: '' })
  const [sent, setSent] = useState('')
  const [done, setDone] = useState('')
  const action = useAction()
  const bind = (key) => ({ value: form[key], onChange: (e) => setForm({ ...form, [key]: e.target.value }), required: true })

  const requestCode = (e) => {
    e.preventDefault()
    action.run(async () => setSent((await api('/recovery/request', { method: 'POST', body: { email: form.email } })).message))
  }
  const reset = (e) => {
    e.preventDefault()
    action.run(async () => {
      const body = {
        email: form.email,
        code: form.code,
        recovery_cipher: await rsaEncrypt(form.recovery, 'recovery key'),
        password_cipher: await rsaEncrypt(form.password),
      }
      setDone((await api('/recovery/reset', { method: 'POST', body })).recovery_key)
    })
  }

  return (
    <Shell title="Get back in" subtitle="No worries. We will email you a code, and you will need the recovery key you saved at sign-up.">
      {done ? (
        <div className="space-y-4">
          <Alert tone="good">All done. Your password is changed and every old session was signed out.</Alert>
          <RecoveryKey value={done} />
          <Link to="/login" className="text-accent underline underline-offset-4">Back to sign in</Link>
        </div>
      ) : !sent ? (
        <form onSubmit={requestCode} className="space-y-4">
          <Field label="Email" type="email" {...bind('email')} />
          {action.alert}
          <Button type="submit" className="w-full" disabled={action.busy}>Send code</Button>
        </form>
      ) : (
        <form onSubmit={reset} className="space-y-4">
          <Alert tone="good">{sent}</Alert>
          <Field label="6-digit code from email" inputMode="numeric" {...bind('code')} />
          <Field label="Recovery key" {...bind('recovery')} />
          <Field label="New password" type="password" autoComplete="new-password" {...bind('password')} />
          <Strength password={form.password} />
          {action.alert}
          <Button type="submit" className="w-full" disabled={action.busy || action.locked > 0}>Reset password</Button>
        </form>
      )}
    </Shell>
  )
}
