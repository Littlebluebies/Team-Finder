import { useEffect, useState } from 'react'
import { fetchMe, updateMe } from '../api/me'
import { getSkills } from '../api/skills'
import { OUTSIDER, getFaculties } from '../api/faculties'
import StudyFields from '../components/StudyFields'
import { ApiError, getFieldErrors } from '../api/client'
import { getLineAuthorizeUrl, unlinkLine } from '../api/notifications'
import SkillPicker from '../components/SkillPicker'

const initialForm = {
  display_name: '', faculty: '', major: '', year: '1', line_id: '', bio: '',
}

export default function ProfilePage() {
  const [form, setForm] = useState(initialForm)
  const [email, setEmail] = useState('')
  const [skills, setSkills] = useState([])
  const [faculties, setFaculties] = useState([])
  const [selectedSkills, setSelectedSkills] = useState([])
  const [fieldErrors, setFieldErrors] = useState({})
  const [message, setMessage] = useState('')
  const [success, setSuccess] = useState('')
  const [loading, setLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const [lineLinked, setLineLinked] = useState(false)
  const [lineLinkedAt, setLineLinkedAt] = useState('')
  const [lineBusy, setLineBusy] = useState(false)
  const [lineMessage, setLineMessage] = useState('')

  useEffect(() => {
    let active = true
    Promise.all([fetchMe(), getSkills(), getFaculties()])
      .then(([profile, skillItems, facultyItems]) => {
        if (!active) return
        setEmail(profile.email)
        setForm({
          display_name: profile.display_name,
          faculty: profile.faculty,
          major: profile.major,
          year: String(profile.year ?? 1),
          line_id: profile.line_id,
          bio: profile.bio || '',
        })
        setSelectedSkills(profile.skills.map((skill) => skill.id))
        setLineLinked(Boolean(profile.line_linked))
        setLineLinkedAt(profile.line_linked_at || '')
        setSkills(skillItems)
        setFaculties(facultyItems)
      })
      .catch(() => { if (active) setMessage('โหลดโปรไฟล์ไม่สำเร็จ กรุณารีเฟรชหน้า') })
      .finally(() => { if (active) setLoading(false) })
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
    setSuccess('')
    if (selectedSkills.length === 0) {
      setFieldErrors({ skill_ids: 'เลือกอย่างน้อย 1 ทักษะ' })
      return
    }

    setSubmitting(true)
    try {
      const year = form.faculty === OUTSIDER ? null : Number(form.year)
      const profile = await updateMe({ ...form, year, skill_ids: selectedSkills })
      setForm({
        display_name: profile.display_name,
        faculty: profile.faculty,
        major: profile.major,
        year: String(profile.year ?? 1),
        line_id: profile.line_id,
        bio: profile.bio || '',
      })
      setSelectedSkills(profile.skills.map((skill) => skill.id))
      setSuccess('บันทึกโปรไฟล์แล้ว')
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

  async function connectLine() {
    setLineBusy(true)
    setLineMessage('')
    try {
      const data = await getLineAuthorizeUrl()
      window.location.assign(data.url)
    } catch (error) {
      setLineMessage(error instanceof ApiError ? error.message : 'เปิด LINE ไม่สำเร็จ')
      setLineBusy(false)
    }
  }

  async function disconnectLine() {
    setLineBusy(true)
    setLineMessage('')
    try {
      await unlinkLine()
      setLineLinked(false)
      setLineLinkedAt('')
      setLineMessage('ยกเลิกการเชื่อมต่อ LINE แล้ว')
    } catch (error) {
      setLineMessage(error instanceof ApiError ? error.message : 'ยกเลิกไม่สำเร็จ')
    } finally {
      setLineBusy(false)
    }
  }

  if (loading) {
    return <main className="shell page-shell"><p>กำลังโหลดโปรไฟล์…</p></main>
  }

  return (
    <main className="shell page-shell">
      <section className="card form-card">
        <h1>โปรไฟล์ของฉัน</h1>
        <p className="post-info">อีเมล: {email}</p>
        {message && <div className="alert" role="alert">{message}</div>}
        {success && <div className="alert alert-success" role="status">{success}</div>}
        <form onSubmit={submit}>
          <label className="field">
            <span>ชื่อที่แสดง</span>
            <input name="display_name" value={form.display_name} onChange={update} required maxLength={100} />
            {fieldErrors.display_name && <small className="field-error">{fieldErrors.display_name}</small>}
          </label>
          <StudyFields form={form} onChange={update} fieldErrors={fieldErrors} faculties={faculties} />
          <label className="field">
            <span>LINE ID</span>
            <input name="line_id" value={form.line_id} onChange={update} required maxLength={50} />
            {fieldErrors.line_id && <small className="field-error">{fieldErrors.line_id}</small>}
          </label>
          <label className="field">
            <span>แนะนำตัว</span>
            <textarea name="bio" rows={4} value={form.bio} onChange={update} maxLength={2000} />
            {fieldErrors.bio && <small className="field-error">{fieldErrors.bio}</small>}
          </label>
          <p className="privacy-note">LINE ID จะแสดงให้บุคคลที่เกี่ยวข้องเมื่อใบสมัครได้รับการตอบรับเท่านั้น</p>
          <fieldset className="skills-fieldset" disabled={submitting}>
            <legend>ทักษะของคุณ</legend>
            <SkillPicker skills={skills} selected={selectedSkills} onToggle={toggleSkill} />
            {fieldErrors.skill_ids && <small className="field-error" role="alert">{fieldErrors.skill_ids}</small>}
          </fieldset>
          <div className="form-actions">
            <button className="button" type="submit" disabled={submitting}>
              {submitting ? 'กำลังบันทึก…' : 'บันทึกโปรไฟล์'}
            </button>
          </div>
        </form>
      </section>
      <section className="card form-card notification-settings">
        <h2>แจ้งเตือนผ่าน LINE</h2>
        <p className="post-info">อีเมลแจ้งเตือนเปิดตลอด; LINE ต้องเชื่อมบัญชีก่อน</p>
        {lineMessage && <div className="alert" role="alert">{lineMessage}</div>}
        <div className="line-link-state">
          {lineLinked ? (
            <>
              <p className="post-info">
                เชื่อมต่อแล้ว{lineLinkedAt ? ` · ${lineLinkedAt}` : ''}
              </p>
              <button className="button secondary" type="button" onClick={disconnectLine} disabled={lineBusy}>
                {lineBusy ? 'กำลังดำเนินการ…' : 'ยกเลิกการเชื่อมต่อ'}
              </button>
            </>
          ) : (
            <button className="button" type="button" onClick={connectLine} disabled={lineBusy}>
              {lineBusy ? 'กำลังเปิด LINE…' : 'เชื่อมต่อ LINE'}
            </button>
          )}
        </div>
      </section>
    </main>
  )
}
