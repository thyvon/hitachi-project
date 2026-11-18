import { authHeaders, clearTokens, getRefreshToken, setTokens } from "@/lib/auth/token-store"

const REFRESH_ENDPOINT = "/api/v1/auth/refresh"
let refreshing: Promise<string | null> | null = null

export function installAuthRefresh(): void {
  if (typeof window === "undefined") return

  const originalFetch = window.fetch.bind(window)

  window.fetch = async (input: RequestInfo | URL, init?: RequestInit): Promise<Response> => {
    const url = String(input)

    // Never touch auth endpoints
    if (url.endsWith("/auth/login") || url.endsWith("/auth/refresh") || url.endsWith("/auth/logout")) {
      return originalFetch(input, init)
    }

    const response = await originalFetch(input, { ...init, headers: { ...(init?.headers as object), ...authHeaders() } })

    // Only replay once per 401
    if (response.status === 401 && refreshing === null) {
      refreshing = (async () => {
        const refreshToken = getRefreshToken()
        if (!refreshToken) return null
        try {
          const res = await originalFetch(REFRESH_ENDPOINT, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ refresh_token: refreshToken }),
          })
          if (!res.ok) {
            clearTokens()
            return null
          }
          const data = await res.json()
          setTokens(data.access_token, data.refresh_token, data.expires_in ?? 900)
          return data.access_token
        } catch {
          clearTokens()
          return null
        } finally {
          refreshing = null
        }
      })()

      const newToken = await refreshing
      if (!newToken) {
        clearTokens()
        if (typeof window !== "undefined" && window.location.pathname !== "/login") {
          window.location.replace("/login")
        }
        return new Response(JSON.stringify({ message: "Session expired" }), { status: 401 })
      }

      return originalFetch(input, {
        ...init,
        headers: { ...(init?.headers as object), Authorization: `Bearer ${newToken}` },
      })
    }

    if (response.status === 401 || response.status === 403) {
      clearTokens()
      if (typeof window !== "undefined" && window.location.pathname !== "/login") {
        window.location.replace("/login")
      }
    }

    return response
  }
}
