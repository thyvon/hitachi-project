const ACCESS = "hitachi.access_token"
const REFRESH = "hitachi.refresh_token"
const EXPIRES_AT = "hitachi.access_expires_at"

export function setTokens(access: string, refresh: string, expiresInSeconds: number): void {
  localStorage.setItem(ACCESS, access)
  localStorage.setItem(REFRESH, refresh)
  localStorage.setItem(EXPIRES_AT, String(Date.now() + expiresInSeconds * 1000))
}

export function getAccessToken(): string | null {
  return localStorage.getItem(ACCESS)
}

export function getRefreshToken(): string | null {
  return localStorage.getItem(REFRESH)
}

export function clearTokens(): void {
  localStorage.removeItem(ACCESS)
  localStorage.removeItem(REFRESH)
  localStorage.removeItem(EXPIRES_AT)
}

export function isAccessTokenExpiringSoon(thresholdMs = 60_000): boolean {
  const raw = localStorage.getItem(EXPIRES_AT)
  if (!raw) return true
  return Number(raw) - Date.now() <= thresholdMs
}

export function authHeaders(): Record<string, string> {
  const token = getAccessToken()
  return token ? { Authorization: `Bearer ${token}` } : {}
}

export function isAuthenticated(): boolean {
  return getAccessToken() !== null
}
