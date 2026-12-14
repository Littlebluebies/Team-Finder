import { apiFetch } from './client'

export function getFaculties() {
  return apiFetch('/faculties')
}

// Last choice in the faculty list: people outside RMUTT. They have no study year.
export const OUTSIDER = 'บุคคลทั่วไป'
