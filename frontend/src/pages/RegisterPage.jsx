import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { register } from '../api/auth'
import { ApiError, getFieldErrors } from '../api/client'
import { getSkills } from '../api/skills'
import { OUTSIDER, getFaculties } from '../api/faculties'
import StudyFields from '../components/StudyFields'
import AuthLinks from '../components/AuthLinks'
import SkillPicker from '../components/SkillPicker'

const initialForm = {
  email: '', password: '', display_name: '', faculty: '', major: '', year: '1', line_id: '',
}

export default function RegisterPage({ onAuth }) {
  const [form, setForm] = useState(initialForm)
  const [skills, setSkills] = useState([])
  const [faculties, setFaculties] = useState([])
  const [selectedSkills, setSelectedSkills] = useState([])
  const [fieldErrors, setFieldErrors] = useState({})
  const [message, setMessage] = useState('')
  const [loadingSkills, setLoadingSkills] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const navigate = useNavigate()

  useEffect(() => {
    let active = true
    Promise.all([getSkills(), getFaculties()])
      .then(([items, facultyItems]) => {
        if (!active) return
        setSkills(items)
        setFaculties(facultyItems)
      })
      .catch(() => { if (active) setMessage('โหลดรายการทักษะและคณะไม่สำเร็จ กรุณารีเฟรชหน้า') })
      .finally(() => { if (active) setLoadingSkills(false) })
    return () => { active = false }
  }, [])

  function update(event) {
    setForm((current) => ({ ...current, [event.target.name]: event.target.value }))
  }

  function toggleSkill(id) {
    setSelectedSkills((current) => current.includes(id)
      ? current.filter((item) => item !== id)
      : [...current, id])
  }

  async function submit(event) {
    event.preventDefault()
    setFieldErrors({})
    setMessage('')
    if (selectedSkills.length === 0) {
      setFieldErrors({ skill_ids: 'เลือกอย่างน้อย 1 ทักษะ' })
      return
    }

    setSubmitting(true)
    try {
      const year = form.faculty === OUTSIDER ? null : Number(form.year)
      const result = await register({ ...form, year, skill_ids: selectedSkills })
      onAuth(result)
      navigate('/verify-email')
    } catch (error) {
      if (error instanceof ApiError) {
        setFieldErrors(getFieldErrors(error))
        setMessage(error.message)
      } else {
        setMessage('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาตรวจว่า backend กำลังรันอยู่')
      }
    } finally {
      setSubmitting(false)
    }
  }

  const fields = [
    ['display_name', 'ชื่อที่แสดง', 'text', 'name'],
    ['email', 'อีเมล', 'email', 'email'],
    ['password', 'รหัสผ่าน (อย่างน้อย 8 ตัวอักษร)', 'password', 'new-password'],
    ['line_id', 'LINE ID', 'text', 'off'],
  ]

  return (
    <main className="shell">
      <section className="card auth-card">
        <div className="doc-chrome">
          <span className="doc-mark">TEAM FINDER</span>
        </div>
        <h1>สมัครสมาชิก</h1>
        <p>สร้างบัญชีเพื่อเริ่มหาทีมและสมาชิกร่วมโปรเจกต์</p>
        {message && <div className="alert" role="alert">{message}</div>}
        <form onSubmit={submit}>
          {fields.map(([name, label, type, autoComplete]) => (
            <label className="field" key={name}>
              <span>{label}</span>
              <input
                id={name}
                name={name}
                type={type}
                value={form[name]}
                onChange={update}
                autoComplete={autoComplete}
                required
                minLength={name === 'password' ? 8 : undefined}
                maxLength={name === 'password' ? 72 : undefined}
                aria-invalid={Boolean(fieldErrors[name])}
                aria-describedby={fieldErrors[name] ? `${name}-error` : undefined}
              />
              {fieldErrors[name] && <small id={`${name}-error`} className="field-error">{fieldErrors[name]}</small>}
            </label>
          ))}
          <StudyFields form={form} onChange={update} fieldErrors={fieldErrors} faculties={faculties} />
          <p className="privacy-note">LINE ID จะแสดงให้บุคคลที่เกี่ยวข้องเมื่อใบสมัครได้รับการตอบรับเท่านั้น</p>
          <fieldset
            className="skills-fieldset"
            disabled={loadingSkills || submitting}
            aria-invalid={Boolean(fieldErrors.skill_ids)}
            aria-describedby={fieldErrors.skill_ids ? 'skill-ids-error' : undefined}
          >
            <legend>ทักษะของคุณ</legend>
            {loadingSkills ? <p>กำลังโหลดทักษะ…</p> : (
              <SkillPicker skills={skills} selected={selectedSkills} onToggle={toggleSkill} />
            )}
            {fieldErrors.skill_ids && <small id="skill-ids-error" className="field-error" role="alert">{fieldErrors.skill_ids}</small>}
          </fieldset>
          <button className="button" type="submit" disabled={submitting || loadingSkills}>
            {submitting ? 'กำลังสมัคร…' : 'สมัครสมาชิก'}
          </button>
        </form>
        <AuthLinks register />
      </section>
    </main>
  )
}
