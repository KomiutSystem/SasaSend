"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import {
  ArrowLeftRight,
  Building2,
  Gauge,
  LogOut,
} from "lucide-react";
import { clearAuth, getToken, getUser, hasRole, logout, type User } from "@/lib/api";
import { cn } from "@/lib/utils";

/**
 * The PLATFORM console — SasaSend staff only. Deliberately styled apart from
 * the tenant dashboard (dark chrome): staff should always know which hat
 * they're wearing. Tenant users who wander in are sent to their dashboard.
 */

const NAV = [
  { label: "Overview", href: "/console", icon: Gauge },
  { label: "Customers", href: "/console/customers", icon: Building2 },
  { label: "Transactions", href: "/console/transactions", icon: ArrowLeftRight },
];

export default function ConsoleLayout({ children }: { children: React.ReactNode }) {
  const router = useRouter();
  const pathname = usePathname();
  const [ready, setReady] = useState(false);
  const [user, setUserState] = useState<User | null>(null);

  useEffect(() => {
    if (!getToken()) {
      router.replace("/login");
      return;
    }
    const u = getUser();
    if (!hasRole(u, "super-admin")) {
      // Not platform staff — this is not their door.
      router.replace("/dashboard");
      return;
    }
    setUserState(u);
    setReady(true);
  }, [router]);

  async function onLogout() {
    await logout();
    clearAuth();
    router.replace("/login");
  }

  if (!ready) {
    return (
      <div className="grid min-h-screen place-items-center bg-slate-950 text-sm text-slate-500">
        Loading…
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-slate-100">
      {/* Sidebar */}
      <aside className="fixed inset-y-0 left-0 hidden w-64 flex-col bg-slate-950 lg:flex">
        <div className="flex h-20 items-center gap-2.5 px-6">
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img src="/figma/logo.svg" alt="SasaSend" className="h-8 w-auto" />
          <div>
            <span className="font-display block text-lg font-extrabold leading-tight tracking-tight text-white">
              Sasa<span className="text-[#3CBD96]">Send</span>
            </span>
            <span className="block text-[11px] font-semibold uppercase tracking-widest text-slate-500">
              Console
            </span>
          </div>
        </div>
        <nav className="flex-1 space-y-1 px-3 py-2">
          {NAV.map((n) => {
            const active = pathname === n.href;
            return (
              <Link
                key={n.href}
                href={n.href}
                className={cn(
                  "flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-colors",
                  active
                    ? "bg-slate-800 text-white"
                    : "text-slate-400 hover:bg-slate-900 hover:text-white"
                )}
              >
                <n.icon className={cn("size-[18px]", active ? "text-[#3CBD96]" : "text-slate-500")} />
                {n.label}
              </Link>
            );
          })}
        </nav>
        <div className="border-t border-slate-800 p-3">
          <div className="px-3 pb-2">
            <p className="truncate text-sm font-semibold text-white">{user?.name || "Platform staff"}</p>
            <p className="truncate text-xs text-slate-500">{user?.email}</p>
          </div>
          <button
            onClick={onLogout}
            className="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-400 transition-colors hover:bg-slate-900 hover:text-white"
          >
            <LogOut className="size-[18px] text-slate-500" />
            Sign out
          </button>
        </div>
      </aside>

      {/* Main */}
      <div className="lg:pl-64">
        {/* Mobile top bar */}
        <header className="flex h-14 items-center justify-between bg-slate-950 px-4 lg:hidden">
          <span className="font-display text-base font-extrabold text-white">
            Sasa<span className="text-[#3CBD96]">Send</span>{" "}
            <span className="text-[11px] font-semibold uppercase tracking-widest text-slate-500">Console</span>
          </span>
          <button onClick={onLogout} className="text-sm text-slate-400">Sign out</button>
        </header>
        <nav className="flex gap-2 overflow-x-auto bg-slate-900 px-4 py-2 lg:hidden">
          {NAV.map((n) => {
            const active = pathname === n.href;
            return (
              <Link
                key={n.href}
                href={n.href}
                className={cn(
                  "whitespace-nowrap rounded-full px-3.5 py-1.5 text-sm font-medium",
                  active ? "bg-slate-800 text-white" : "text-slate-400"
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
