import { groupSkills } from '../api/skills'

// Checkbox list of skills under group headings; used by register, profile and post forms.
export default function SkillPicker({ skills, selected, onToggle }) {
  return groupSkills(skills).map(([group, items]) => (
    <div className="skill-group" key={group}>
      <h3 className="skill-group-title">{group}</h3>
      <div className="skill-grid">
        {items.map((skill) => (
          <label className="skill-option" key={skill.id}>
            <input
              type="checkbox"
              checked={selected.includes(skill.id)}
              onChange={() => onToggle(skill.id)}
            />
            <span>{skill.name}</span>
          </label>
        ))}
      </div>
    </div>
  ))
}
