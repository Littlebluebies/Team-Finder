import { apiFetch } from './client'

export function getSkills() {
  return apiFetch('/skills')
}

// The API sends skills already ordered by group; split them into [groupName, skills[]] runs.
export function groupSkills(skills) {
  const groups = []
  for (const skill of skills) {
    const last = groups[groups.length - 1]
    if (last && last[0] === skill.group) last[1].push(skill)
    else groups.push([skill.group, [skill]])
  }
  return groups
}
