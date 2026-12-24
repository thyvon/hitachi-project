"use client"

import * as React from "react"
import { useTranslations } from "next-intl"
import { useQuery } from "@tanstack/react-query"
import { Collapsible } from "@base-ui/react/collapsible"
import Link from "next/link"
import { usePathname } from "next/navigation"
import {
  ChevronRight,
  ClipboardList,
  FileCheck2,
  LayoutDashboard,
  ShoppingBag,
  ShieldCheck,
  Users,
} from "lucide-react"
import { approvalsInboxCount } from "@/lib/api/approval-request/approval-request"
import { unwrap, withAuth } from "@/lib/api-client"
import {
  Sidebar,
  SidebarContent,
  SidebarGroup,
  SidebarGroupContent,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  SidebarMenuSub,
  SidebarMenuSubButton,
  SidebarMenuSubItem,
  SidebarRail,
  useSidebar,
} from "@/components/ui/sidebar"

type NavChild = {
  key: string
  href: string
}

type NavItem = {
  key: string
  href?: string
  icon: React.ComponentType<{ className?: string }>
  children?: NavChild[]
}

/** Core links + Procurement module group — business modules append more later. */
const navItems: NavItem[] = [
  { key: "dashboard", href: "/", icon: LayoutDashboard },
  {
    key: "procurement",
    icon: ShoppingBag,
    children: [
      { key: "purchaseRequests", href: "/purchase-requests" },
      { key: "supplierEvaluations", href: "/supplier-evaluations" },
    ],
  },
  { key: "users", href: "/users", icon: Users },
  { key: "roles", href: "/roles", icon: ShieldCheck },
  { key: "approvals", href: "/approvals", icon: FileCheck2 },
]

/** Pending decisions waiting on the signed-in user — sidebar badge count. */
function useApprovalsInboxCount(): number | null {
  const query = useQuery({
    queryKey: ["approvals", "inbox", "count"],
    queryFn: async () =>
      unwrap<{ count: number }>(
        await approvalsInboxCount(undefined, withAuth())
      ),
    staleTime: 30_000,
  })

  return query.data?.count ?? null
}

function isPathActive(href: string, pathname: string) {
  return href === "/" ? pathname === "/" : pathname.startsWith(href)
}

/**
 * The most specific matching child wins: `/purchase-requests/new` still
 * lights up "Purchase Requests".
 */
function findActiveChild(children: NavChild[] | undefined, pathname: string) {
  return (children ?? [])
    .filter((child) => isPathActive(child.href, pathname))
    .reduce<NavChild | undefined>(
      (best, child) =>
        !best || child.href.length > best.href.length ? child : best,
      undefined
    )
}

function NavGroup({ item }: { item: NavItem }) {
  const t = useTranslations("nav")
  const pathname = usePathname()
  const { state, toggleSidebar } = useSidebar()
  const activeChild = findActiveChild(item.children, pathname)
  const active = activeChild !== undefined
  const [open, setOpen] = React.useState(active)
  const [wasActive, setWasActive] = React.useState(active)

  if (active !== wasActive) {
    setWasActive(active)
    if (active) setOpen(true)
  }

  const handleOpenChange = (nextOpen: boolean) => {
    if (state === "collapsed") {
      setOpen(true)
      toggleSidebar()
      return
    }
    setOpen(nextOpen)
  }

  return (
    <SidebarMenuItem>
      <Collapsible.Root open={open} onOpenChange={handleOpenChange}>
        <Collapsible.Trigger
          render={<SidebarMenuButton isActive={active} tooltip={t(item.key)} />}
        >
          {item.icon ? <item.icon /> : null}
          <span>{t(item.key)}</span>
          <ChevronRight
            className={
              open
                ? "ml-auto size-4 shrink-0 rotate-90 transition-transform duration-200"
                : "ml-auto size-4 shrink-0 transition-transform duration-200"
            }
          />
        </Collapsible.Trigger>
        <Collapsible.Panel>
          <SidebarMenuSub>
            {(item.children ?? []).map((child) => (
              <SidebarMenuSubItem key={child.key}>
                <SidebarMenuSubButton
                  render={<Link href={child.href} />}
                  isActive={activeChild?.href === child.href}
                >
                  <span>{t(child.key)}</span>
                </SidebarMenuSubButton>
              </SidebarMenuSubItem>
            ))}
          </SidebarMenuSub>
        </Collapsible.Panel>
      </Collapsible.Root>
    </SidebarMenuItem>
  )
}

function NavLinkItem({
  item,
  badge,
}: {
  item: NavItem
  badge?: number | null
}) {
  const t = useTranslations("nav")
  const pathname = usePathname()
  const href = item.href ?? "#"
  const active = isPathActive(href, pathname)

  return (
    <SidebarMenuItem>
      <SidebarMenuButton
        render={<Link href={href} />}
        isActive={active}
        tooltip={t(item.key)}
      >
        {item.icon ? <item.icon /> : null}
        <span>{t(item.key)}</span>
        {badge != null && badge > 0 ? (
          <span className="ml-auto inline-flex min-w-5 items-center justify-center rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-medium text-primary-foreground group-data-[collapsible=icon]:hidden">
            {badge > 99 ? "99+" : badge}
          </span>
        ) : null}
      </SidebarMenuButton>
    </SidebarMenuItem>
  )
}

export function AppSidebar() {
  const approvalsCount = useApprovalsInboxCount()

  return (
    <Sidebar collapsible="icon">
      <SidebarHeader>
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton
              size="lg"
              tooltip="Hitachi"
              render={<Link href="/" />}
              className="h-14! gap-3! group-data-[collapsible=icon]:size-8! group-data-[collapsible=icon]:p-2!"
            >
              <div className="flex h-10 w-16 shrink-0 items-center justify-center rounded-xl bg-primary text-primary-foreground group-data-[collapsible=icon]:size-8! group-data-[collapsible=icon]:rounded-none group-data-[collapsible=icon]:bg-transparent group-data-[collapsible=icon]:text-sidebar-foreground">
                <ClipboardList className="size-6! group-data-[collapsible=icon]:size-4!" />
              </div>
              <span className="text-lg! font-semibold tracking-tight group-data-[collapsible=icon]:hidden">
                Hitachi
              </span>
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarHeader>

      <SidebarContent>
        <SidebarGroup>
          <SidebarGroupContent>
            <SidebarMenu>
              {navItems.map((item) =>
                item.children ? (
                  <NavGroup key={item.key} item={item} />
                ) : (
                  <NavLinkItem
                    key={item.key}
                    item={item}
                    badge={item.key === "approvals" ? approvalsCount : null}
                  />
                )
              )}
            </SidebarMenu>
          </SidebarGroupContent>
        </SidebarGroup>
      </SidebarContent>
      <SidebarRail />
    </Sidebar>
  )
}
