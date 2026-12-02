"use client"

import Link from "next/link"
import { Button } from "@/components/ui/button"
import { useMe } from "@/hooks/use-me"

export function DashboardPage() {
  const meQuery = useMe()
  const user = meQuery.data ?? null

  if (meQuery.isPending) return <div className="p-8">Loading…</div>
  if (!user) return <div className="p-8">Not authenticated.</div>

  return (
    <div className="space-y-4">
      <p className="text-muted-foreground">
        Welcome, {user.name} ({user.email}).
      </p>
      <div className="flex gap-2">
        <Link href="/users">
          <Button>Users</Button>
        </Link>
      </div>
    </div>
  )
}
