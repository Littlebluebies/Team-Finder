import { useId, useState } from 'react'
import { groupSkills } from '../api/skills'

function Chevron() {
  return (
    <svg className="skill-group-chevron" width="12" height="12" viewBox="0 0 12 12" aria-hidden="true">
      <path d="M4.5 2.5 8 6l-3.5 3.5" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="square" />
    </svg>
  )
}

function Cross() {
  return (
    <svg width="10" height="10" viewBox="0 0 10 10" aria-hidden="true">
      <path d="M2 2l6 6M8 2 2 8" fill="none" stroke="currentColor" strokeWidth="1.5" />
    </svg>
  )
}

function Option({ skill, checked, onToggle }) {
  return (
    <label className="skill-option">
      <input type="checkbox" checked={checked} onChange={() => onToggle(skill.id)} />
      <span>{skill.name}</span>
    </label>
  )
}

// Register, profile and post forms. 57 skills in 9 groups: groups fold to one line each,
// the picked skills sit on top as removable tags, and typing searches every group at once.
export default function SkillPicker({ skills, selected, onToggle }) {
  const [query, setQuery] = useState('')
  const [openGroups, setOpenGroups] = useState([])
  const searchId = useId()

  const needle = query.trim().toLowerCase()
  const groups = groupSkills(skills)
  const picked = skills.filter((skill) => selected.includes(skill.id))
  const matches = needle === ''
    ? []
    : groups
      .map(([group, items]) => [group, items.filter((skill) => skill.name.toLowerCase().includes(needle))])
      .filter(([, items]) => items.length > 0)

  function toggleGroup(group) {
    setOpenGroups((current) => current.includes(group)
      ? current.filter((item) => item !== group)
      : [...current, group])
  }

  return (
    <div className="skill-picker">
      <div className="skill-picked" aria-live="polite">
        {picked.length === 0
          ? <span className="skill-picked-empty">ยังไม่ได้เลือกทักษะ</span>
          : picked.map((skill) => (
            <button
              key={skill.id}
              type="button"
              className="skill-tag"
              onClick={() => onToggle(skill.id)}
              aria-label={`เอา ${skill.name} ออก`}
            >
              {skill.name}
              <Cross />
            </button>
          ))}
      </div>

      <label className="skill-search" htmlFor={searchId}>
        <span className="visually-hidden">ค้นหาทักษะ</span>
        <input
          id={searchId}
          type="search"
          value={query}
          onChange={(event) => setQuery(event.target.value)}
          onKeyDown={(event) => { if (event.key === 'Enter') event.preventDefault() }}
          placeholder="ค้นหาทักษะ เช่น ตัดต่อ, การตลาด, CAD"
          autoComplete="off"
        />
      </label>

      {needle !== '' ? (
        matches.length === 0
          ? <p className="skill-empty">ไม่พบทักษะที่ตรงกับ “{query.trim()}”</p>
          : matches.map(([group, items]) => (
            <div className="skill-group is-open" key={group}>
              <p className="skill-group-label">{group}</p>
              <div className="skill-grid">
                {items.map((skill) => (
                  <Option key={skill.id} skill={skill} checked={selected.includes(skill.id)} onToggle={onToggle} />
                ))}
              </div>
            </div>
          ))
      ) : (
        <div className="skill-groups">
          {groups.map(([group, items]) => {
            const open = openGroups.includes(group)
            const count = items.filter((skill) => selected.includes(skill.id)).length
            const bodyId = `${searchId}-${group}`
            return (
              <div className={`skill-group${open ? ' is-open' : ''}`} key={group}>
                <button
                  type="button"
                  className="skill-group-head"
                  aria-expanded={open}
                  aria-controls={bodyId}
                  onClick={() => toggleGroup(group)}
                >
                  <Chevron />
                  <span className="skill-group-name">{group}</span>
                  <span className={`skill-group-count${count > 0 ? ' has-picks' : ''}`}>
                    {count > 0 ? `เลือก ${count}/${items.length}` : items.length}
                  </span>
                </button>
                {open && (
                  <div className="skill-grid" id={bodyId}>
                    {items.map((skill) => (
                      <Option key={skill.id} skill={skill} checked={selected.includes(skill.id)} onToggle={onToggle} />
                    ))}
                  </div>
                )}
              </div>
            )
          })}
        </div>
      )}
    </div>
  )
}
