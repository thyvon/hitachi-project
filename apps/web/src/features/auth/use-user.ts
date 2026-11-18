"use client"

import { useCallback, useState } from "react"
import { unwrap, withAuth } from "@/lib/api-client"
import { clearTokens, getAccessToken, setTokens } from "@/lib/auth/token-store"

interface User {
  id: string
  name: string
  email: string
  roles: string[]
  permissions: string[]
  isActive: boolean
}

export function useUser() {
  const [user, setUser] = useState<User | null>(null)
  const [loading, setLoading] = useState(true)

  const fetchUser = useCallback(async () => {
    try {
      const res = await fetch("/api/v1/auth/me", { ...withAuth(), cache: "no-store" })
      const data = unwrap<User>({ status: res.status, data: await res.json() })
      setUser(data)
    } catch {
      setUser(null)
    } finally {
      setLoading(false)
    }
  }, [])

  const signIn = async (email: string, password: string) => {
    const res = await fetch("/api/v1/auth/login", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ email, password }),
    })
    const data = unwrap<{ access_token: string; refresh_token: string; expires_in: number }>({
      status: res.status,
      data: await res.json(),
    })
    setTokens(data.access_token, data.refresh_token, data.expires_in)
    await fetchUser()
  }

  const signOut = useCallback(() => {
    clearTokens()
    setUser(null)
  }, [])

  return { user, loading, signIn, signOut, fetchUser }
}

export function useAuth() {
  const token = getAccessToken()
  return { isAuthenticated: !!token }
}
