"use client"

import { useState } from "react"
import { useForm } from "react-hook-form"
import { z } from "zod"
import { zodResolver } from "@hookform/resolvers/zod"
import { useUser } from "@/features/auth/use-user"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { useRouter } from "next/navigation"

const schema = z.object({
  email: z.string().email(),
  password: z.string().min(1),
})

export default function LoginPage() {
  const router = useRouter()
  const { signIn } = useUser()
  const [error, setError] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)

  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { email: "admin@hitachi.local", password: "password" },
  })

  const onSubmit = async (values: z.infer<typeof schema>) => {
    setSubmitting(true)
    setError(null)
    try {
      await signIn(values.email, values.password)
      router.push("/")
    } catch (e) {
      setError(
        e instanceof Error && (e as { statusCode?: number }).statusCode === 403
          ? "Account is deactivated."
          : "Invalid credentials.",
      )
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-muted/50 p-4">
      <form
        onSubmit={form.handleSubmit(onSubmit)}
        className="w-full max-w-sm space-y-4 bg-card p-6 rounded-lg shadow"
      >
        <h1 className="text-2xl font-bold">Hitachi</h1>
        <p className="text-muted-foreground text-sm">Sign in to your account</p>
        {error && (
          <div className="rounded-md bg-red-50 p-3 text-sm text-red-700">{error}</div>
        )}
        <div className="space-y-2">
          <Label htmlFor="email">Email</Label>
          <Input {...form.register("email")} id="email" placeholder="admin@hitachi.local" />
          {form.formState.errors.email && (
            <p className="text-sm text-destructive">{form.formState.errors.email.message}</p>
          )}
        </div>
        <div className="space-y-2">
          <Label htmlFor="password">Password</Label>
          <Input type="password" {...form.register("password")} id="password" />
          {form.formState.errors.password && (
            <p className="text-sm text-destructive">{form.formState.errors.password.message}</p>
          )}
        </div>
        <Button type="submit" disabled={submitting} className="w-full">
          Sign in
        </Button>
      </form>
    </div>
  )
}
