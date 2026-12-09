import { useState } from 'react'
import { Alert, Card, Field, PageTitle } from '../ui'

// Textbook RSA with small numbers, for learning only (no padding).

const isPrime = (n) => {
  if (n < 2n) return false
  for (let i = 2n; i * i <= n; i++) if (n % i === 0n) return false
  return true
}
const gcd = (a, b) => (b ? gcd(b, a % b) : a)

function modPow(base, exp, mod) {
  let result = 1n
  base %= mod
  while (exp > 0n) {
    if (exp & 1n) result = (result * base) % mod // square-and-multiply
    base = (base * base) % mod
    exp >>= 1n
  }
  return result
}

function extendedEuclid(e, phi) {
  let [r0, r1, t0, t1] = [phi, e, 0n, 1n]
  const rows = []
  while (r1 !== 0n) {
    const q = r0 / r1
    rows.push([q, r0, r1, r0 - q * r1])
    ;[r0, r1] = [r1, r0 - q * r1]
    ;[t0, t1] = [t1, t0 - q * t1]
  }
  return { d: ((t0 % phi) + phi) % phi, rows }
}

function compute({ p, q, e, message }) {
  if (![p, q, e].every((v) => /^\d{1,6}$/.test(v))) return { error: 'p, q and e must be whole numbers up to 6 digits.' }
  const [P, Q, E] = [BigInt(p), BigInt(q), BigInt(e)]
  if (!isPrime(P) || !isPrime(Q)) return { error: 'p and q must both be prime.' }
  if (P === Q) return { error: 'p and q must be different.' }
  const n = P * Q
  const phi = (P - 1n) * (Q - 1n)
  if (E <= 1n || E >= phi || gcd(E, phi) !== 1n) return { error: `e must be between 1 and ${phi} and share no factor with it.` }
  if (n <= 126n) return { error: 'Choose larger primes: n must exceed 126 to hold a character.' }
  const chars = [...message]
  if (chars.some((c) => BigInt(c.codePointAt(0)) >= n)) return { error: 'A character is too large for n.' }
  const { d, rows } = extendedEuclid(E, phi)
  const m = chars.map((c) => BigInt(c.codePointAt(0)))
  const c = m.map((x) => modPow(x, E, n))
  const back = c.map((x) => modPow(x, d, n))
  return { n, phi, d, rows, m, c, back, P, Q, E, text: back.map((x) => String.fromCodePoint(Number(x))).join('') }
}

const Step = ({ number, title, children }) => (
  <Card title={`${number}. ${title}`}>
    <div className="mono text-sm">{children}</div>
  </Card>
)

export default function Playground() {
  const [form, setForm] = useState({ p: '61', q: '53', e: '17', message: 'HELLO' })
  const r = compute(form)
  const bind = (key) => ({ value: form[key], onChange: (ev) => setForm({ ...form, [key]: ev.target.value }) })

  return (
    <>
      <PageTitle title="RSA Playground" subtitle="Play with small numbers and watch RSA work, one step at a time." />
      <Card>
        <div className="grid gap-3 sm:grid-cols-4">
          <Field label="Prime p" {...bind('p')} />
          <Field label="Prime q" {...bind('q')} />
          <Field label="Public exponent e" {...bind('e')} />
          <Field label="Message" maxLength={12} {...bind('message')} />
        </div>
      </Card>
      <div className="mt-4">
        {r.error ? <Alert>{r.error}</Alert> : (
          <div className="grid gap-4 md:grid-cols-2">
            <Step number={1} title="Modulus">n = p × q = {`${r.P} × ${r.Q} = ${r.n}`}</Step>
            <Step number={2} title="Euler's totient">φ(n) = (p−1)(q−1) = {`${r.phi}`}</Step>
            <Step number={3} title="Private exponent (extended Euclid)">
              {r.rows.map(([q, a, b, rem], i) => <p key={i} className="text-muted">{`${a} = ${q} × ${b} + ${rem}`}</p>)}
              <p className="mt-2">d = e⁻¹ mod φ(n) = {`${r.d}`}</p>
              <p className="text-good">check: e × d mod φ(n) = {`${(r.E * r.d) % r.phi}`}</p>
            </Step>
            <Step number={4} title="Keys">
              <p>Public key (e, n) = ({`${r.E}, ${r.n}`})</p>
              <p>Private key (d, n) = ({`${r.d}, ${r.n}`})</p>
            </Step>
            <Step number={5} title="Encrypt: c = mᵉ mod n">
              {r.m.map((m, i) => <p key={i}>{`'${[...form.message][i]}' = ${m} → ${r.c[i]}`}</p>)}
            </Step>
            <Step number={6} title="Decrypt: m = cᵈ mod n">
              {r.c.map((c, i) => <p key={i}>{`${c} → ${r.back[i]}`}</p>)}
              <p className="mt-2 text-good">Recovered: {r.text}</p>
            </Step>
          </div>
        )}
      </div>
      <p className="mt-4 text-sm text-muted">
        The same letter always gives the same number here. The real vault uses 2048-bit keys with OAEP padding, which adds randomness and fixes this.
      </p>
    </>
  )
}
