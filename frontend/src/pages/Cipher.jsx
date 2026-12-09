import { useEffect, useState } from 'react'
import { api } from '../api'
import { Alert, Button, Card, PageTitle, inputClass, useAction } from '../ui'

const bytesOf = (base64) => Uint8Array.from(atob(base64), (c) => c.charCodeAt(0))

function saveFile(base64, filename, type = 'application/octet-stream') {
  const url = URL.createObjectURL(new Blob([bytesOf(base64)], { type }))
  Object.assign(document.createElement('a'), { href: url, download: filename }).click()
  URL.revokeObjectURL(url)
}

/** Key k input with a show/hide switch. */
function KeyField({ value, onChange, label = 'Key k' }) {
  const [show, setShow] = useState(false)
  return (
    <label className="block">
      <span className="mb-1 block text-sm text-muted">{label} (8 or more characters)</span>
      <div className="flex gap-2">
        <input
          type={show ? 'text' : 'password'}
          className={inputClass}
          aria-label={label}
          autoComplete="off"
          maxLength={128}
          value={value}
          onChange={(e) => onChange(e.target.value)}
        />
        <Button variant="ghost" onClick={() => setShow(!show)}>{show ? 'Hide' : 'Show'}</Button>
      </div>
    </label>
  )
}

function Modes({ mode, onChange }) {
  return (
    <div className="mb-3 inline-flex rounded-lg border border-line p-0.5 text-sm" role="tablist">
      {[['text', 'Text'], ['file', 'File']].map(([id, label]) => (
        <button
          key={id}
          type="button"
          role="tab"
          aria-selected={mode === id}
          onClick={() => onChange(id)}
          className={`rounded-md px-4 py-1 ${mode === id ? 'bg-accent text-on-accent' : 'text-muted'}`}
        >
          {label}
        </button>
      ))}
    </div>
  )
}

function Drop({ file, onFile, hint }) {
  const [over, setOver] = useState(false)
  return (
    <label
      onDragOver={(e) => { e.preventDefault(); setOver(true) }}
      onDragLeave={() => setOver(false)}
      onDrop={(e) => { e.preventDefault(); setOver(false); onFile(e.dataTransfer.files[0] ?? null) }}
      className={`block cursor-pointer rounded-xl border-2 border-dashed p-5 text-center text-sm ${over ? 'border-accent text-accent' : 'border-line text-muted'}`}
    >
      {file ? `${file.name} (${Math.ceil(file.size / 1024)} KB)` : hint}
      <input type="file" className="sr-only" onChange={(e) => onFile(e.target.files[0] ?? null)} />
    </label>
  )
}

function Encrypt() {
  const [mode, setMode] = useState('text')
  const [text, setText] = useState('')
  const [file, setFile] = useState(null)
  const [key, setKey] = useState('')
  const [result, setResult] = useState(null)
  const [copied, setCopied] = useState(false)
  const action = useAction()

  const submit = (e) => {
    e.preventDefault()
    action.run(async () => {
      if (mode === 'file' && !file) throw new Error('Choose a file first.')
      if (file && file.size > 2 * 1024 * 1024) throw new Error('Files can be at most 2 MB.')
      const body = new FormData()
      body.append('key', key)
      if (mode === 'file') body.append('file', file)
      else body.append('text', text)
      setResult(await api('/tools/encrypt', { method: 'POST', body }))
    })
  }

  return (
    <Card title="Encrypt" className="self-start">
      <form onSubmit={submit} className="space-y-3">
        <Modes mode={mode} onChange={(m) => { setMode(m); setResult(null) }} />
        {mode === 'text' ? (
          <textarea className={`${inputClass} h-32`} aria-label="Text to encrypt" placeholder="Type or paste text…" value={text} onChange={(e) => setText(e.target.value)} required />
        ) : (
          <Drop file={file} onFile={setFile} hint="Drop any file here, or click to choose (image, document, anything, max 2 MB)" />
        )}
        <KeyField value={key} onChange={setKey} />
        {action.alert}
        <Button type="submit" className="w-full" disabled={action.busy || key.length < 8}>
          {action.busy ? 'Encrypting…' : 'Encrypt'}
        </Button>
      </form>
      {result?.kind === 'text' && (
        <div className="mt-4">
          <p className="mb-1 text-sm text-muted">Encrypted text ({result.size} bytes)</p>
          <textarea readOnly aria-label="Encrypted text" className={`${inputClass} mono h-32 text-xs`} value={result.output} />
          <Button variant="ghost" className="mt-2" onClick={() => navigator.clipboard.writeText(result.output).then(() => setCopied(true))}>
            {copied ? 'Copied' : 'Copy'}
          </Button>
        </div>
      )}
      {result?.kind === 'file' && (
        <div className="mt-4 rounded-lg border border-good p-3 text-sm">
          <p className="text-good">Encrypted: {result.filename} ({result.size} bytes)</p>
          <Button className="mt-2" onClick={() => saveFile(result.content, result.filename)}>Download encrypted file</Button>
        </div>
      )}
    </Card>
  )
}

function Decrypt() {
  const [mode, setMode] = useState('text')
  const [text, setText] = useState('')
  const [file, setFile] = useState(null)
  const [key, setKey] = useState('')
  const [result, setResult] = useState(null)
  const [preview, setPreview] = useState('')
  const action = useAction()

  useEffect(() => () => preview && URL.revokeObjectURL(preview), [preview])

  const submit = (e) => {
    e.preventDefault()
    action.run(async () => {
      if (mode === 'file' && !file) throw new Error('Choose the encrypted .cgv file first.')
      const body = new FormData()
      body.append('key', key)
      if (mode === 'file') body.append('file', file)
      else body.append('text', text)
      const r = await api('/tools/decrypt', { method: 'POST', body })
      setPreview(r.kind === 'file' && r.mime?.startsWith('image/') ? URL.createObjectURL(new Blob([bytesOf(r.content)], { type: r.mime })) : '')
      setResult(r)
      if (r.kind === 'file') saveFile(r.content, r.filename, r.mime)
    })
  }

  return (
    <Card title="Decrypt" className="self-start">
      <form onSubmit={submit} className="space-y-3">
        <Modes mode={mode} onChange={(m) => { setMode(m); setResult(null) }} />
        {mode === 'text' ? (
          <textarea className={`${inputClass} mono h-32 text-xs`} aria-label="Encrypted text to decrypt" placeholder="Paste text that starts with CG1." value={text} onChange={(e) => setText(e.target.value)} required />
        ) : (
          <Drop file={file} onFile={setFile} hint="Drop an encrypted .cgv file here, or click to choose" />
        )}
        <KeyField value={key} onChange={setKey} label="Key k to decrypt" />
        {action.alert}
        <Button type="submit" className="w-full" disabled={action.busy || action.locked > 0 || !key}>
          {action.busy ? 'Decrypting…' : 'Decrypt'}
        </Button>
      </form>
      {result?.kind === 'text' && (
        <div className="mt-4 rounded-lg border border-good p-3">
          <p className="mb-1 text-sm text-good">Decrypted text</p>
          <pre className="whitespace-pre-wrap break-words font-sans text-sm">{result.output}</pre>
        </div>
      )}
      {result?.kind === 'file' && (
        <div className="mt-4 rounded-lg border border-good p-3 text-sm">
          <Alert tone="good">Decrypted and saved as {result.filename}.</Alert>
          {preview && <img src={preview} alt="Decrypted preview" className="mt-3 max-h-56 rounded-lg" />}
        </div>
      )}
    </Card>
  )
}

export default function Cipher() {
  return (
    <>
      <PageTitle title="Cipher Tool" subtitle="Lock any text or file with a key of your choice. Only the same key, used inside this app, can open it again." />
      <div className="grid gap-5 lg:grid-cols-2">
        <Encrypt />
        <Decrypt />
      </div>
      <p className="mt-4 text-sm text-muted">
        AES-256-GCM, with the key made from k (PBKDF2) and this application's own secret. Other programs cannot open the result even if they know k. Three wrong keys in a row lock the tool for a minute.
      </p>
    </>
  )
}
