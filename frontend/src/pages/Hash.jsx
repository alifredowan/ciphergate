import { useState } from 'react'
import { api } from '../api'
import { Alert, Button, Card, PageTitle, inputClass, useAction } from '../ui'

export default function Hash() {
  const [mode, setMode] = useState('text')
  const [text, setText] = useState('')
  const [file, setFile] = useState(null)
  const [expected, setExpected] = useState('')
  const [result, setResult] = useState(null)
  const action = useAction()

  const submit = (e) => {
    e.preventDefault()
    action.run(async () => {
      if (mode === 'file' && !file) throw new Error('Choose a file first.')
      if (mode === 'file' && file.size > 10 * 1024 * 1024) throw new Error('Files can be at most 10 MB.')
      if (mode === 'text') {
        setResult(await api('/tools/hash', { method: 'POST', body: { text, expected: expected.trim() } }))
        return
      }
      const body = new FormData()
      body.append('file', file)
      if (expected.trim()) body.append('expected', expected.trim())
      setResult(await api('/tools/hash', { method: 'POST', body }))
    })
  }

  return (
    <>
      <PageTitle title="Hash Tool" subtitle="A hash is a short fingerprint of your data. You cannot turn it back, and changing one letter changes the whole thing." />
      <div className="grid gap-5 lg:grid-cols-2">
        <Card title="Input" className="self-start">
          <form onSubmit={submit} className="space-y-3">
            <div className="inline-flex rounded-lg border border-line p-0.5 text-sm" role="tablist">
              {[['text', 'Text'], ['file', 'File']].map(([id, label]) => (
                <button key={id} type="button" role="tab" aria-selected={mode === id} onClick={() => { setMode(id); setResult(null) }}
                  className={`rounded-md px-4 py-1 ${mode === id ? 'bg-accent text-on-accent' : 'text-muted'}`}>{label}</button>
              ))}
            </div>
            {mode === 'text' ? (
              <textarea className={`${inputClass} h-28`} aria-label="Text to hash" placeholder="Type or paste text…" value={text} onChange={(e) => setText(e.target.value)} required />
            ) : (
              <label className="block cursor-pointer rounded-xl border-2 border-dashed border-line p-5 text-center text-sm text-muted">
                {file ? `${file.name} (${Math.ceil(file.size / 1024)} KB)` : 'Click to choose a file (max 10 MB)'}
                <input type="file" className="sr-only" onChange={(e) => setFile(e.target.files[0] ?? null)} />
              </label>
            )}
            <label className="block">
              <span className="mb-1 block text-sm text-muted">Expected hash (optional): check whether the data matches</span>
              <input className={`${inputClass} mono`} aria-label="Expected hash" value={expected} onChange={(e) => setExpected(e.target.value)} maxLength={200} />
            </label>
            {action.alert}
            <Button type="submit" className="w-full" disabled={action.busy}>Compute hashes</Button>
          </form>
        </Card>

        <Card title="Result" className="self-start">
          {!result ? <p className="text-sm text-muted">Hashes will appear here.</p> : (
            <div className="space-y-3">
              {result.match === false && <Alert>Does not match: the data differs from the one that made the expected hash.</Alert>}
              {result.match && <Alert tone="good">Match: identical to the expected {result.hashes.find((h) => h.algo === result.match).label} hash.</Alert>}
              <ul className="space-y-3">
                {result.hashes.map((h) => (
                  <li key={h.algo} className={`rounded-lg border p-3 ${result.match === h.algo ? 'border-good' : 'border-line'}`}>
                    <p className="text-sm font-medium">{h.label} <span className="text-muted">· {h.bits} bits</span></p>
                    <p className="mono mt-1 text-xs text-muted">{h.hash}</p>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </Card>
      </div>
    </>
  )
}
