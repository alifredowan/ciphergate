import { useEffect, useState } from 'react'
import { api, rsaEncrypt } from '../api'
import { Button, Card, Field, PageTitle, inputClass, useAction, when } from '../ui'

function download(result) {
  const bytes = Uint8Array.from(atob(result.content), (c) => c.charCodeAt(0))
  const url = URL.createObjectURL(new Blob([bytes], { type: 'application/octet-stream' }))
  const link = Object.assign(document.createElement('a'), { href: url, download: result.filename })
  link.click()
  URL.revokeObjectURL(url)
}

function Item({ item, onDeleted }) {
  const [cipher, setCipher] = useState(null)
  const [password, setPassword] = useState('')
  const [plain, setPlain] = useState(null)
  const action = useAction()

  const decrypt = (e) => {
    e.preventDefault()
    action.run(async () => {
      const password_cipher = await rsaEncrypt(password)
      const result = await api(`/vault/${item.id}/decrypt`, { method: 'POST', body: { password_cipher } })
      setPassword('')
      if (result.filename) download(result)
      setPlain(result.filename ? 'File decrypted and downloaded.' : new TextDecoder().decode(Uint8Array.from(atob(result.content), (c) => c.charCodeAt(0))))
    })
  }

  return (
    <li className="rounded-xl border border-line p-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <p className="font-medium">🔒 {item.title}</p>
          <p className="text-xs text-muted">{item.filename ?? 'Text note'} · {item.size} bytes · {when(item.created_at)}</p>
        </div>
        <div className="flex gap-2">
          <Button variant="ghost" onClick={() => (cipher ? setCipher(null) : action.run(async () => setCipher(await api(`/vault/${item.id}`))))}>
            {cipher ? 'Hide' : 'View stored data'}
          </Button>
          <Button variant="danger" onClick={() => window.confirm(`Delete "${item.title}" permanently?`) && action.run(async () => { await api(`/vault/${item.id}`, { method: 'DELETE' }); onDeleted() })}>
            Delete
          </Button>
        </div>
      </div>
      {cipher && (
        <div className="mono mt-2 rounded-md bg-line/40 p-2 text-xs text-muted">
          <p className="text-text">RSA-encrypted AES key:</p>
          <p>{cipher.wrapped_key}</p>
          <p className="mt-2 text-text">AES-256-GCM ciphertext:</p>
          <p>{cipher.ciphertext_preview}</p>
        </div>
      )}
      <form onSubmit={decrypt} className="mt-2 flex gap-2">
        <input type="password" className={inputClass} placeholder="Password to unlock your private key" aria-label={`Password to decrypt ${item.title}`} value={password} onChange={(e) => setPassword(e.target.value)} required />
        <Button type="submit" disabled={action.busy || action.locked > 0}>Decrypt</Button>
      </form>
      {plain !== null && (
        <div className="mt-2 rounded-lg border border-good p-2 text-sm">
          <pre className="whitespace-pre-wrap break-words font-sans">{plain}</pre>
          <button className="mt-1 text-xs text-accent" onClick={() => setPlain(null)}>Hide</button>
        </div>
      )}
      <div className="mt-2">{action.alert}</div>
    </li>
  )
}

export default function Vault() {
  const [items, setItems] = useState([])
  const [title, setTitle] = useState('')
  const [text, setText] = useState('')
  const [file, setFile] = useState(null)
  const [dragging, setDragging] = useState(false)
  const action = useAction()

  const load = () => api('/vault').then((r) => setItems(r.items))
  useEffect(() => { load() }, [])

  const choose = (f) => {
    setFile(f ?? null)
    if (f && !title) setTitle(f.name.slice(0, 120))
  }

  const submit = (e) => {
    e.preventDefault()
    const form = e.target
    action.run(async () => {
      if (file && file.size > 2 * 1024 * 1024) throw new Error('Files can be at most 2 MB.')
      const body = new FormData()
      body.append('title', title)
      if (file) body.append('file', file)
      else body.append('text', text)
      await api('/vault', { method: 'POST', body })
      setTitle('')
      setText('')
      setFile(null)
      form.reset()
      await load()
    })
  }

  return (
    <>
      <PageTitle title="RSA Vault" subtitle="Each item gets its own fresh AES key, and your RSA public key locks that key away." />
      <div className="grid gap-5 lg:grid-cols-5">
        <Card title="Encrypt something" className="self-start lg:col-span-2">
          <form onSubmit={submit} className="space-y-3">
            <Field label="Title" value={title} maxLength={120} onChange={(e) => setTitle(e.target.value)} required />
            <textarea className={`${inputClass} h-28`} placeholder="Type a secret note…" aria-label="Secret note" value={text} disabled={!!file} onChange={(e) => setText(e.target.value)} required={!file} />
            <label
              onDragOver={(e) => { e.preventDefault(); setDragging(true) }}
              onDragLeave={() => setDragging(false)}
              onDrop={(e) => { e.preventDefault(); setDragging(false); choose(e.dataTransfer.files[0]) }}
              className={`block cursor-pointer rounded-xl border-2 border-dashed p-4 text-center text-sm ${dragging ? 'border-accent text-accent' : 'border-line text-muted'}`}
            >
              {file ? `${file.name} (${Math.ceil(file.size / 1024)} KB)` : 'Drop a file here, or click to choose (max 2 MB)'}
              <input type="file" className="sr-only" onChange={(e) => choose(e.target.files[0])} />
            </label>
            {file && <button type="button" className="text-xs text-accent" onClick={() => setFile(null)}>Remove file</button>}
            {action.alert}
            <Button type="submit" className="w-full" disabled={action.busy}>Encrypt and store</Button>
          </form>
        </Card>
        <Card title={`Your encrypted items (${items.length})`} className="lg:col-span-3">
          {items.length === 0 ? <p className="text-sm text-muted">Your vault is empty.</p> : (
            <ul className="space-y-3">{items.map((i) => <Item key={i.id} item={i} onDeleted={load} />)}</ul>
          )}
        </Card>
      </div>
    </>
  )
}
