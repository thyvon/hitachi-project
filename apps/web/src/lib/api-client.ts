import { authHeaders } from "@/lib/auth/token-store"

export class ApiError extends Error {
  readonly statusCode: number
  readonly error?: string
  readonly errors?: Record<string, string[]>

  constructor(
    statusCode: number,
    message: string,
    error?: string,
    errors?: Record<string, string[]>,
  ) {
    super(message)
    this.name = "ApiError"
    this.statusCode = statusCode
    this.error = error
    this.errors = errors
  }
}

function assertOk(response: { status: number; data: unknown }): void {
  if (response.status >= 400) {
    const body = response.data as {
      message?: string
      error?: string
      errors?: Record<string, string[]>
    }
    throw new ApiError(
      response.status,
      body?.message ?? `Request failed (${response.status})`,
      body?.error,
      body?.errors,
    )
  }
}

export function unwrap<T>(response: { status: number; data: unknown }): T {
  assertOk(response)
  return (response.data as { data: T }).data
}

export function unwrapWithMeta<T, M = unknown>(response: {
  status: number
  data: unknown
}): { data: T; meta?: M } {
  assertOk(response)
  return response.data as { data: T; meta?: M }
}

export function withAuth(options?: RequestInit): RequestInit {
  return { ...options, headers: { ...authHeaders(), ...(options?.headers ?? {}) } }
}

export async function fetchPrintPdf(url: string): Promise<Blob> {
  const response = await fetch(url, withAuth())

  if (!response.ok) {
    const body = (await response.json().catch(() => null)) as {
      message?: string
      error?: string
    } | null
    throw new ApiError(
      response.status,
      body?.message ?? `Request failed (${response.status})`,
      body?.error,
    )
  }

  return response.blob()
}
