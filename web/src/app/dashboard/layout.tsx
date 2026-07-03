"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import {
  Bike,
  Building2,
  LayoutDashboard,
  LogOut,
  Package,
  Plus,
  Receipt,
  ShieldCheck,
  Store,
  Users,
  Wallet,
} from "lucide-react";
import {
  getTenant,
  getToken,
  getUser,
  hasRole,
  loginPath,
  logout,
  refreshMe,
  type TenantBrand,
  type User,
} from "@/lib/api";
import { cn } from "@/lib/utils";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";

type NavItem = {
  label: string;
  href: string;
  icon: typeof LayoutDashboard;
  /** Show only when the user has one of these roles; undefined = everyone. */
  roles?: string[];
};

const NAV: NavItem[] = [
  { label: "Overview", href: "/dashboard", icon: LayoutDashboard },
  { label: "Parcels", href: "/dashboard/parcels", icon: Package },
  { label: "Payments", href: "/dashboard/payments", icon: Wallet, roles: ["provider-admin", "manager"] },
  { label: "Riders", href: "/dashboard/riders", icon: Bike },
  { label: "Pickup points", href: "/dashboard/pickup-points", icon: Store },
  { label: "Admin", href: "/dashboard/admin", icon: ShieldCheck, roles: ["provider-admin"] },
  { label: "Staff", href: "/dashboard/admin/staff", icon: Users, roles: ["provider-admin"] },
  { label: "Branches", href: "/dashboard/admin/branches", icon: Building2, roles: ["provider-admin"] },
  { label: "Billing", href: "/dashboard/billing", icon: Receipt, roles: ["provider-admin"] },
];

function visibleNav(user: User | null): NavItem[] {
  return NAV.filter((n) => !n.roles || n.roles.some((r) => hasRole(user, r)));
}

export default function DashboardLayout({ children }: { children: React.ReactNode }) {
  const router = useRouter();
  const pathname = usePathname();
  const [ready, setReady] = useState(false);
  const [user, setUserState] = useState<User | null>(null);
  const [brand, setBrand] = useState<TenantBrand | null>(null);

  useEffect(() => {
    if (!getToken()) {
      // Back to the door this browser came in through.
      router.replace(loginPath());
      return;
    }
    const u = getUser();
    // Platform staff live in the console, not the tenant dashboard.
    if (hasRole(u, "super-admin")) {
      router.replace("/console");
      return;
    }

    // Paint instantly from the caches…
    setUserState(u);
    setBrand(getTenant());
    setReady(true);

    // …then revalidate against the server: refreshes who is signed in and
    // whose brand to wear; a revoked token 401s and bounces to their door.
    refreshMe()
      .then((fresh) => {
        setUserState(fresh);
        setBrand(getTenant());
      })
      .catch(() => {
        /* 401 already handled by the api layer */
      });
  }, [router]);

  async function onLogout() {
    await logout();
    router.replace(loginPath());
  }

  const brandPrimary = brand?.theme?.colors?.primary || brand?.brand_color || "#6FCF97";
  const brandName = brand?.display_name;

  if (!ready) {
    return (
      <div className="grid min-h-screen place-items-center bg-[#F6FBF8] text-sm text-[#777E90]">
        Loading…
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-[#F6FBF8]">
      {/* Sidebar (desktop) */}
      <aside className="fixed inset-y-0 left-0 hidden w-64 flex-col border-r border-[#E6EFE9] bg-white lg:flex">
        <div className="flex h-20 items-center gap-2.5 px-6">
          {brandName ? (
            <>
              {brand?.logo_url ? (
                // eslint-disable-next-line @next/next/no-img-element
                <img src={brand.logo_url} alt={brandName} className="h-8 w-auto" />
              ) : (
                <span
                  className="grid size-8 shrink-0 place-items-center rounded-lg text-sm font-extrabold text-white"
                  style={{ background: brandPrimary }}
                >
                  {brandName.charAt(0).toUpperCase()}
                </span>
              )}
              <span className="font-display truncate text-lg font-extrabold tracking-tight text-[#204945]">
                {brandName}
              </span>
            </>
          ) : (
            <>
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src="/figma/logo.svg" alt="" className="h-8 w-auto" />
              <span className="font-display text-lg font-extrabold tracking-tight text-[#204945]">
                Sasa<span className="text-[#3CBD96]">Send</span>
              </span>
            </>
          )}
        </div>
        <nav className="flex-1 space-y-1 px-3 py-2">
          {visibleNav(user).map((n) => {
            const active = pathname === n.href;
            return (
              <Link
                key={n.href}
                href={n.href}
                className={cn(
                  "flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-colors",
                  active
                    ? "bg-[#E8F7EF] text-[#204945]"
                    : "text-[#6b7770] hover:bg-[#F3F8F5] hover:text-[#204945]"
                )}
              >
                <n.icon className={cn("size-[18px]", active ? "text-[#3CBD96]" : "text-[#9aa7a0]")} />
                {n.label}
              </Link>
            );
          })}
        </nav>
        <div className="border-t border-[#E6EFE9] p-3">
          <button
            onClick={onLogout}
            className="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-[#6b7770] transition-colors hover:bg-[#F3F8F5] hover:text-[#204945]"
          >
            <LogOut className="size-[18px] text-[#9aa7a0]" />
            Sign out
          </button>
        </div>
      </aside>

      {/* Main */}
      <div className="lg:pl-64">
        {/* Topbar */}
        <header className="sticky top-0 z-30 flex h-16 items-center justify-between gap-4 border-b border-[#E6EFE9] bg-white/90 px-4 backdrop-blur sm:px-6 lg:px-8">
          <div className="flex items-center gap-2.5 lg:hidden">
            {brandName ? (
              <>
                {brand?.logo_url ? (
                  // eslint-disable-next-line @next/next/no-img-element
                  <img src={brand.logo_url} alt={brandName} className="h-7 w-auto" />
                ) : (
                  <span
                    className="grid size-7 shrink-0 place-items-center rounded-lg text-xs font-extrabold text-white"
                    style={{ background: brandPrimary }}
                  >
                    {brandName.charAt(0).toUpperCase()}
                  </span>
                )}
                <span className="font-display truncate text-base font-extrabold text-[#204945]">
                  {brandName}
                </span>
              </>
            ) : (
              <>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src="/figma/logo.svg" alt="" className="h-7 w-auto" />
                <span className="font-display text-base font-extrabold text-[#204945]">
                  Sasa<span className="text-[#3CBD96]">Send</span>
                </span>
              </>
            )}
          </div>
          <div className="ml-auto flex items-center gap-3">
            <Link
              href="/dashboard/parcels/new"
              className="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold text-white transition-opacity hover:opacity-90"
              style={{ background: brandPrimary }}
            >
              <Plus className="size-4" />
              <span className="hidden sm:inline">Book a delivery</span>
            </Link>
            <div className="hidden text-right sm:block">
              <p className="text-sm font-semibold text-foreground">{user?.name || "Operator"}</p>
              <p className="text-xs text-muted-foreground">{user?.email}</p>
            </div>
            <DropdownMenu>
              <DropdownMenuTrigger className="grid size-9 place-items-center rounded-full bg-[#E8F7EF] text-sm font-bold text-[#3CBD96] outline-none focus-visible:ring-2 focus-visible:ring-[#6FCF97] focus-visible:ring-offset-2">
                {(user?.name || user?.email || "O").charAt(0).toUpperCase()}
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" className="w-56">
                <DropdownMenuGroup>
                  <DropdownMenuLabel className="font-normal">
                    <div className="text-sm font-semibold text-foreground">{user?.name || "Operator"}</div>
                    <div className="truncate text-xs text-muted-foreground">{user?.email}</div>
                  </DropdownMenuLabel>
                </DropdownMenuGroup>
                <DropdownMenuSeparator />
                <DropdownMenuGroup>
                  <DropdownMenuItem onClick={onLogout} className="text-red-600 focus:text-red-600">
                    <LogOut className="size-4" />
                    Sign out
                  </DropdownMenuItem>
                </DropdownMenuGroup>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        </header>

        {/* Mobile nav */}
        <nav className="flex gap-2 overflow-x-auto border-b border-[#E6EFE9] bg-white px-4 py-2 lg:hidden">
          {visibleNav(user).map((n) => {
            const active = pathname === n.href;
            return (
              <Link
                key={n.href}
                href={n.href}
                className={cn(
                  "whitespace-nowrap rounded-full px-3.5 py-1.5 text-sm font-medium",
                  active ? "bg-[#E8F7EF] text-[#204945]" : "text-[#6b7770]"
                )}
              >
                {n.label}
              </Link>
            );
          })}
        </nav>

        <main className="px-4 py-6 sm:px-6 lg:px-8">{children}</main>
      </div>
    </div>
  );
}
