import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { forgotPassword, resetPassword } from '../api/auth'
import { ApiError, getFieldErrors } from '../api/client'

const ERRORS = {
  400: 'รหัสไม่ถูกต้องหรือหมดอายุ ถ้ากรอกผิดหลายครั้งให้ขอรหัสใหม่',
  429: 'ลองบ่อยเกินไป รอสักครู่แล้วลองใหม่',
  503: 'ส่งอีเมลไม่สำเร็จในตอนนี้ กรุณาลองใหม่ภายหลัง',
}

function errorText(error) {
  if (!(error instanceof ApiError)) return 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาลองใหม่'
  return ERRORS[error.status] ?? error.message
}

export default function ForgotPasswordPage() {
  const navigate = useNavigate()
  const [step, setStep] = useState('email')
  const [form, setForm] = useState({ email: '', code: '', password: '' })
  const [fieldErrors, setFieldErrors] = useState({})
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)
  const [cooldown, setCooldown] = useState(0)

  useEffect(() => {
    if (cooldown <= 0) return undefined
    const timer = setTimeout(() => setCooldown(cooldown - 1), 1000)
    return () => clearTimeout(timer)
  }, [cooldown])

  function update(event) {
    const { name, value } = event.target
    setForm((current) => ({ ...current, [name]: name === 'code' ? value.replace(/\D/g, '').slice(0, 6) : value }))
  }

  async function requestCode(event) {
    event?.preventDefault()
    setMessage('')
    setFieldErrors({})
    setBusy(true)
    try {
      const result = await forgotPassword(form.email)
      setStep('reset')
      setCooldown(result.resend_after)
    } catch (error) {
      setFieldErrors(getFieldErrors(error))
      setMessage(errorText(error))
    } finally {
      setBusy(false)
    }
  }

  async function submitReset(event) {
    event.preventDefault()
    setMessage('')
    setFieldErrors({})
    setBusy(true)
    try {
      await resetPassword(form)
      navigate('/login', { replace: true, state: { notice: 'ตั้งรหัสผ่านใหม่แล้ว เข้าสู่ระบบด้วยรหัสผ่านใหม่ได้เลย' } })
    } catch (error) {
      setFieldErrors(getFieldErrors(error))
      setMessage(errorText(error))
    } finally {
      setBusy(false)
    }
  }

  return (
    <main className="shell">
      <section className="card auth-card">
        <div className="doc-chrome">
          <span className="doc-mark">TEAM FINDER</span>
        </div>
        <h1>ลืมรหัสผ่าน</h1>
        {step === 'email'
          ? <p>กรอกอีเมลที่ใช้สมัคร เราจะส่งรหัส 6 หลักไปให้ตั้งรหัสผ่านใหม่</p>
          : <p>ถ้า {form.email} มีบัญชีอยู่ เราส่งรหัสไปแล้ว ตรวจกล่องจดหมาย (และโฟลเดอร์สแปม) รหัสใช้ได้ 15 นาที</p>}
        {message && <div className="alert" role="alert">{message}</div>}

        {step === 'email' ? (
          <form onSubmit={requestCode}>
            <label className="field">
              <span>อีเมล</span>
              <input
                name="email"
                type="email"
                value={form.email}
                onChange={update}
                autoComplete="email"
                required
                aria-invalid={Boolean(fieldErrors.email)}
              />
              {fieldErrors.email && <small className="field-error">{fieldErrors.email}</small>}
            </label>
            <button className="button" type="submit" disabled={busy}>
              {busy ? 'กำลังส่ง…' : 'ส่งรหัส'}
            </button>
          </form>
        ) : (
          <form onSubmit={submitReset}>
            <label className="field">
              <span>รหัส 6 หลัก</span>
              <input
                name="code"
                value={form.code}
                onChange={update}
                inputMode="numeric"
                autoComplete="one-time-code"
                pattern="\d{6}"
                required
                aria-invalid={Boolean(fieldErrors.code)}
              />
              {fieldErrors.code && <small className="field-error">{fieldErrors.code}</small>}
            </label>
            <label className="field">
              <span>รหัสผ่านใหม่ (อย่างน้อย 8 ตัว)</span>
              <input
                name="password"
                type="password"
                value={form.password}
                onChange={update}
                autoComplete="new-password"
                minLength={8}
                maxLength={72}
                required
                aria-invalid={Boolean(fieldErrors.password)}
              />
              {fieldErrors.password && <small className="field-error">{fieldErrors.password}</small>}
            </label>
            <div className="form-actions">
              <button className="button" type="submit" disabled={busy || form.code.length !== 6}>
                {busy ? 'กำลังบันทึก…' : 'ตั้งรหัสผ่านใหม่'}
              </button>
              <button className="button secondary" type="button" onClick={() => requestCode()} disabled={busy || cooldown > 0}>
                {cooldown > 0 ? `ขอรหัสใหม่ได้ใน ${cooldown} วินาที` : 'ส่งรหัสอีกครั้ง'}
              </button>
            </div>
          </form>
        )}

        <p className="auth-link">
          นึกออกแล้ว? <Link to="/login">กลับไปเข้าสู่ระบบ</Link>
        </p>
      </section>
    </main>
  )
}
