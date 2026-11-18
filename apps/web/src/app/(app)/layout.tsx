import Link from "next/link"
import { usePathname, useRouter } from "next/navigation"
import { useUser } from "@/features/auth/use-user"

export default function Layout({
  children,
}: {
  children: React.ReactNode
}) {
  const router = useRouter()
  const pathname = usePathname()
  const { signOut } = useUser()

  return (
    <div className="flex h-screen">
      <aside className="w-64 border-r p-4">
        <nav className="space-y-2">
          <Link href="/" className={`block ${pathname === "/" ? "font-bold" : ""}`}>
            Dashboard
          </Link>
          <Link href="/users" className={`block ${pathname === "/users" ? "font-bold" : ""}`}>
            Users
          </Link>
        </nav>
        <button
          onClick={() => {
            signOut()
            router.push("/login")
          }}
          className="mt-auto text-sm text-red-600 underline"
        >
          Sign out
        </button>
      </aside>
      <main className="flex-1 p-8">{children}</main>
    </div>
  )
}
