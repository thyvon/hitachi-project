const ACCESS = "hitachi.access_token"
const REFRESH = "hitachi.refresh_token"
const EXPIRES_AT = "hitachi.access_expires_at"

export function getAccessToken(): string | null {
  if (typeof window === "undefined") return null
  return localStorage.getItem(ACCESS)
}

export function getRefreshToken(): string | null {
  if (typeof window === "undefined") return null
  return localStorage.getItem(REFRESH)
}

/** Epoch millis the current access token stops being accepted by the API. */
export function getAccessTokenExpiresAt(): number | null {
  if (typeof window === "undefined") return null
  const raw = localStorage.getItem(EXPIRES_AT)
  const value = Number(raw)
  return raw !== null && Number.isFinite(value) ? value : null
}

/**
 * True when the access token expires within `marginMs` — a missing stored
 * expiry (a session from before expiry tracking) reads as "already expired"
 * so it is rotated on the very first check.
 */
export function isAccessTokenExpiringSoon(marginMs = 60_000): boolean {
  const expiresAt = getAccessTokenExpiresAt()
  return expiresAt === null || expiresAt - Date.now() <= marginMs
}

export function saveTokens(
  accessToken: string,
  refreshToken: string,
  expiresInSeconds?: number | string,
): void {
  if (typeof window === "undefined") return
  localStorage.setItem(ACCESS, accessToken)
  localStorage.setItem(REFRESH, refreshToken)

  const seconds = Number(expiresInSeconds)
  if (Number.isFinite(seconds) && seconds > 0) {
    localStorage.setItem(EXPIRES_AT, String(Date.now() + seconds * 1000))
  } else {
    localStorage.removeItem(EXPIRES_AT)
  }
}

export function clearTokens(): void {
  if (typeof window === "undefined") return
  localStorage.removeItem(ACCESS)
  localStorage.removeItem(REFRESH)
  localStorage.removeItem(EXPIRES_AT)
}

export function authHeaders(): Record<string, string> {
  const token = getAccessToken()
  return token ? { Authorization: `Bearer ${token}` } : {}
}

export function isAuthenticated(): boolean {
  return getAccessToken() !== null
}
