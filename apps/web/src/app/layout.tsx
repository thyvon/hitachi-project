import type { Metadata } from "next"
import { Geist_Mono, Inter, Battambang, Caveat } from "next/font/google"
import localFont from "next/font/local"
import { getLocale, getMessages } from "next-intl/server"
import Providers from "@/app/providers"
import { ThemeProvider } from "@/components/layout/theme-provider"
import "./globals.css"

const inter = Inter({
  variable: "--font-inter",
  subsets: ["latin"],
})

const geistMono = Geist_Mono({
  variable: "--font-geist-mono",
  subsets: ["latin"],
})

const battambang = Battambang({
  variable: "--font-battambang",
  subsets: ["khmer"],
  weight: ["300", "400", "700", "900"],
})

const caveat = Caveat({
  variable: "--font-caveat",
  subsets: ["latin"],
})

// Company print face; Khmer text falls through to Battambang.
const twCenMt = localFont({
  src: "../fonts/tw-cen-mt.ttf",
  variable: "--font-tw-cen",
  weight: "400",
  style: "normal",
})

// Locale cookie is read per-request by next-intl; the root layout blocks prerender.
export const instant = false

export const metadata: Metadata = {
  title: "Hitachi",
  description: "Hitachi — single-tenant business system",
}

export default async function RootLayout({
  children,
}: {
  children: React.ReactNode
}) {
  const locale = await getLocale()
  const messages = await getMessages()

  return (
    <html
      lang={locale}
      suppressHydrationWarning
      className={`${inter.variable} ${geistMono.variable} ${battambang.variable} ${caveat.variable} ${twCenMt.variable} h-full antialiased`}
    >
      <body className="font-sans min-h-full flex flex-col">
        <ThemeProvider>
          <Providers locale={locale} messages={messages}>
            {children}
          </Providers>
        </ThemeProvider>
      </body>
    </html>
  )
}
