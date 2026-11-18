"use client"

import { useEffect, useState } from "react"
import { useRouter } from "next/navigation"
import { useAuth } from "@/features/auth/use-user"

export default function UsersPage() {
  const { isAuthenticated } = useAuth()
  const [users, setUsers] = useState<Array<{ id: string; name: string; email: string }>>([])
  const [loading, setLoading] = useState(true)
  const router = useRouter()

  useEffect(() => {
    if (!isAuthenticated) {
      router.push("/login")
      return
    }
    fetch("/api/v1/users", {
      headers: { Authorization: `Bearer ${localStorage.getItem("hitachi.access_token")}` },
    })
      .then((r) => r.json())
      .then((data: { data: Array<{ id: string; name: string; email: string }> }) =>
        setUsers(data.data ?? []),
      )
      .finally(() => setLoading(false))
  }, [isAuthenticated, router])

  if (loading) return <div className="p-8">Loading users…</div>
  if (!isAuthenticated) return null

  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-bold">Users</h1>
      <table className="w-full text-left border-collapse">
        <thead>
          <tr className="border-b">
            <th className="pb-2">Name</th>
            <th className="pb-2">Email</th>
          </tr>
        </thead>
        <tbody>
          {users.map((u) => (
            <tr key={u.id} className="border-b">
              <td className="pb-2">{u.name}</td>
              <td className="pb-2">{u.email}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
