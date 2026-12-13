import { apiFetch } from './client'

export function register(payload) {
  return apiFetch('/auth/register', { method: 'POST', body: payload })
}

export function login(payload) {
  return apiFetch('/auth/login', { method: 'POST', body: payload })
}

export function forgotPassword(email) {
  return apiFetch('/auth/password/forgot', { method: 'POST', body: { email } })
}

export function resetPassword(payload) {
  return apiFetch('/auth/password/reset', { method: 'POST', body: payload })
}
