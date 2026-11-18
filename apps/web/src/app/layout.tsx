import { IntlProvider } from "next-intl"
import Providers from "@/app/providers"
import { locale } from "@/i18n/config"
import messages from "@/messages/en.json"

export const metadata = {
  title: "Hitachi",
  description: "Single-tenant procurement system",
}

export default function RootLayout({
  children,
}: {
  children: React.ReactNode
}) {
  return (
    <html lang="en">
      <body>
        <IntlProvider locale={locale} messages={messages}>
          <Providers locale={locale} messages={messages}>{children}</Providers>
        </IntlProvider>
      </body>
    </html>
  )
}
