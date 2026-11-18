"use client"

import { useRouter } from "next/navigation"
import Link from "next/link"
import { Button } from "@/components/ui/button"
import { useUser } from "@/features/auth/use-user"

export default function DashboardPage() {
  const { user, loading, signOut } = useUser()
  const router = useRouter()

  if (loading) return <div className="p-8">Loading…</div>
  if (!user) return <div className="p-8">Not authenticated.</div>

  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-bold">Dashboard</h1>
      <p className="text-muted-foreground">
        Welcome, {user.name} ({user.email}).
      </p>
      <div className="flex gap-2">
        <Link href="/users">
          <Button>Users</Button>
        </Link>
        <Button
          onClick={() => {
            signOut()
            router.push("/login")
          }}
          variant="destructive"
        >
          Sign out
        </Button>
      </div>
    </div>
  )
}
