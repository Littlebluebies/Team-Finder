import { OUTSIDER } from '../api/faculties'
import { YEARS, yearLabel } from '../yearLabel'

// Faculty from the RMUTT list (or บุคคลทั่วไป), free-text major with suggestions from that faculty, year 1–5+.
// Outsiders have no year, so the year field disappears for them.
export default function StudyFields({ form, onChange, fieldErrors, faculties }) {
  const known = faculties.some((faculty) => faculty.name === form.faculty)
  const majors = faculties.find((faculty) => faculty.name === form.faculty)?.majors ?? []
  const outsider = form.faculty === OUTSIDER

  return (
    <>
      <label className="field">
        <span>คณะ</span>
        <select
          name="faculty"
          value={known ? form.faculty : ''}
          onChange={onChange}
          required
          aria-invalid={Boolean(fieldErrors.faculty)}
          aria-describedby={fieldErrors.faculty ? 'faculty-error' : undefined}
        >
          <option value="" disabled>เลือกคณะ</option>
          {faculties.map((faculty) => <option key={faculty.name} value={faculty.name}>{faculty.name}</option>)}
        </select>
        {!known && form.faculty && <small className="field-hint">ข้อมูลเดิม: {form.faculty} — เลือกคณะจากรายการ</small>}
        {fieldErrors.faculty && <small id="faculty-error" className="field-error">{fieldErrors.faculty}</small>}
      </label>
      <label className="field">
        <span>{outsider ? 'สาขา / อาชีพ' : 'สาขา'}</span>
        <input
          name="major"
          value={form.major}
          onChange={onChange}
          list="major-options"
          autoComplete="off"
          placeholder={outsider ? 'เช่น นักออกแบบอิสระ, นักศึกษามหาวิทยาลัยอื่น' : majors.length > 0 ? 'พิมพ์หรือเลือกจากที่เพื่อนในคณะใช้' : ''}
          required
          maxLength={150}
          aria-invalid={Boolean(fieldErrors.major)}
          aria-describedby={fieldErrors.major ? 'major-error' : undefined}
        />
        <datalist id="major-options">
          {majors.map((major) => <option key={major} value={major} />)}
        </datalist>
        {fieldErrors.major && <small id="major-error" className="field-error">{fieldErrors.major}</small>}
      </label>
      {!outsider && (
      <label className="field">
        <span>ชั้นปี</span>
        <select
          name="year"
          value={form.year}
          onChange={onChange}
          required
          aria-invalid={Boolean(fieldErrors.year)}
          aria-describedby={fieldErrors.year ? 'year-error' : undefined}
        >
          {YEARS.map((year) => <option key={year} value={year}>{yearLabel(year)}</option>)}
        </select>
        {fieldErrors.year && <small id="year-error" className="field-error">{fieldErrors.year}</small>}
      </label>
      )}
    </>
  )
}
