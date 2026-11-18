import { NextResponse } from "next/server"
import type { NextRequest } from "next/server"

export function middleware(request: NextRequest) {
  const { pathname } = request.nextUrl
  const token = request.cookies.get("hitachi.access_token")?.value

  // Tokens live in localStorage, not cookies, so middleware cannot read them.
  // Auth redirects are handled client-side. This middleware is a placeholder
  // for future cookie-based or header-based checks.
  void pathname
  void token
  return NextResponse.next()
}

export const config = {
  matcher: ["/((?!api|_next/static|_next/image|favicon.ico).*)"],
}
