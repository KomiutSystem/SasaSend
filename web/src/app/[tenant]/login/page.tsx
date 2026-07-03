"use client";

import { useEffect, useState, type FormEvent } from "react";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { ArrowRight, Loader2 } from "lucide-react";
import { getTenantConfig, login, setTenant, type TenantConfig } from "@/lib/api";

/**
 * White-label TENANT staff sign-in — /<tenant>/login (e.g. /nicco/login).
 *
 * Design: "the fleet livery". A courier's identity is its paint — so the
 * page is a dark stage with the tenant's two brand colors sweeping across
 * it like the painted bands on their vehicles, and a white door card for
 * staff to sign in. Everything is parametric from /api/tenant/config:
 * swap the tenant, repaint the bus.
 *
 * Deliberately NO self-registration: the platform provisions each courier's
 * admin, and that admin hires managers/agents from the Staff page. In
 * production this same page is served at <tenant>.sasasend.app/login.
 */
export default function TenantLoginPage() {
  const { tenant } = useParams<{ tenant: string }>();
  const router = useRouter();

  const [config, setConfig] = useState<TenantConfig | null>(null);
  const [booting, setBooting] = useState(true);
  const [notFound, setNotFound] = useState(false);

  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!tenant) return;
    getTenantConfig(tenant)
      .then(setConfig)
      .catch(() => setNotFound(true))
      .finally(() => setBooting(false));
  }, [tenant]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    setLoading(true);
    setError(null);
    try {
      const data = await login(email, password);

      // Remember whose door this browser came in through — the dashboard
      // wears this brand, and logout returns here.
      if (config) {
        setTenant({
          subdomain: config.subdomain ?? tenant,
          display_name: config.display_name,
          logo_url: config.logo_url,
          brand_color: config.brand_color,
          theme: config.theme,
        });
      }

      // Land each role on its own home: admins on the company-wide
      // dashboard, managers/agents/riders on the operational one.
      const roles = data.user.roles ?? [];
      if (roles.includes("super-admin")) {
        router.push("/console");
      } else if (roles.includes("provider-admin")) {
        router.push("/dashboard/admin");
      } else {
        router.push("/dashboard");
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : "Sign in failed");
      setLoading(false);
    }
  }

  // ── Brand tokens (parametric; Nicco: red/blue on ink) ──────────────────
  const colors = config?.theme?.colors ?? {};
  const primary = colors.primary || config?.brand_color || "#3CBD96";
  const primaryDark = colors.primaryDark || primary;
  const ink = colors.ink || "#0B1220";
  const muted = colors.muted || "#64748B";
  const radius = config?.theme?.radius || "14px";
  const name = config?.display_name ?? "";
  const wordmark = (config?.theme?.wordmark || name).toUpperCase();

  const stageStyle = {
    background: `radial-gradient(120% 90% at 15% 0%, ${mix(ink, "#ffffff", 0.06)} 0%, ${ink} 55%)`,
  };

  if (booting) {
    return (
      <div className="grid min-h-screen place-items-center" style={{ background: "#0B1220" }}>
        <Loader2 className="size-5 animate-spin text-white/30" />
      </div>
    );
  }

  if (notFound || !config) {
    return (
      <div className="grid min-h-screen place-items-center px-6" style={{ background: "#0B1220" }}>
        <div className="max-w-sm text-center">
          <p className="font-display text-2xl font-extrabold text-white">Company not found</p>
          <p className="mt-3 text-sm leading-relaxed text-white/50">
            There is no company at this address. Check the link your administrator gave you.
          </p>
        </div>
      </div>
    );
  }

  return (
    <div className="relative min-h-screen overflow-hidden" style={stageStyle}>
      {/* ── Signature: the fleet livery — two painted bands + a pinstripe ── */}
      <div aria-hidden className="pointer-events-none absolute inset-0">
        {/* Band A — primary */}
        <div
          className="livery-band absolute"
          style={{
            top: "14%",
            left: "-12vmax",
            width: "150vmax",
            height: "clamp(110px, 17vh, 190px)",
            transform: "rotate(-9deg)",
            background: `linear-gradient(98deg, ${primaryDark} 0%, ${primary} 45%, ${primaryDark} 100%)`,
            boxShadow: "0 24px 60px -18px rgba(0,0,0,.55)",
          }}
        />
        {/* Pinstripe echo */}
        <div
          className="livery-band livery-band-delay absolute"
          style={{
            top: "calc(14% + clamp(110px, 17vh, 190px) + 14px)",
            left: "-12vmax",
            width: "150vmax",
            height: "6px",
            transform: "rotate(-9deg)",
            background: "rgba(255,255,255,.22)",
          }}
        />
        {/* Band B — a second coat of the brand color, lower and thinner */}
        <div
          className="livery-band livery-band-delay absolute"
          style={{
            bottom: "8%",
            left: "-12vmax",
            width: "150vmax",
            height: "clamp(64px, 10vh, 120px)",
            transform: "rotate(-9deg)",
            background: `linear-gradient(98deg, ${primaryDark} 0%, ${primary} 55%, ${primaryDark} 100%)`,
            boxShadow: "0 18px 48px -16px rgba(0,0,0,.5)",
            opacity: 0.9,
          }}
        />
      </div>

      {/* ── Route-board wordmark ── */}
      <header className="relative z-10 flex items-center gap-3 px-6 pt-6 sm:px-10 sm:pt-8">
        {config.logo_url ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={config.logo_url} alt={name} className="h-8 w-auto" />
        ) : (
          <span aria-hidden className="block size-3.5" style={{ background: primary }} />
        )}
        <span
          className="font-display text-sm font-extrabold text-white sm:text-base"
          style={{ letterSpacing: "0.22em" }}
        >
          {wordmark}
        </span>
      </header>

      {/* ── The door ── */}
      <main className="relative z-10 flex items-center justify-center px-5 pb-24 pt-10 sm:pt-14">
        <div
          className="door-card w-full max-w-[420px] bg-white p-7 sm:p-9"
          style={{ borderRadius: `calc(${radius} + 6px)`, boxShadow: "0 32px 80px -24px rgba(0,0,0,.6)" }}
        >
          <h1
            className="font-display text-[26px] font-extrabold leading-tight tracking-tight"
            style={{ color: ink }}
          >
            {name}
          </h1>
          <p className="mt-1.5 text-[14px]" style={{ color: muted }}>
            Sign in to continue.
          </p>

          {error && (
            <div
              className="mt-5 border-l-2 bg-red-50 px-4 py-3 text-sm text-red-700"
              style={{ borderColor: "#DC2626", borderRadius: `calc(${radius} - 6px)` }}
              role="alert"
            >
              {error}
            </div>
          )}

          <form onSubmit={onSubmit} className="mt-6 space-y-4">
            <label className="block">
              <span className="mb-1.5 block text-[13px] font-semibold" style={{ color: ink }}>
                Email
              </span>
              <input
                type="email"
                required
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                placeholder="you@company.co.ke"
                autoComplete="email"
                className="tenant-input h-12 w-full border bg-white px-4 text-[15px] outline-none transition-shadow placeholder:text-slate-400"
                style={{ color: ink, borderColor: "#E2E8F0", borderRadius: radius, ["--brand" as string]: primary }}
              />
            </label>

            <label className="block">
              <span className="mb-1.5 block text-[13px] font-semibold" style={{ color: ink }}>
                Password
              </span>
              <input
                type="password"
                required
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                placeholder="Your password"
                autoComplete="current-password"
                className="tenant-input h-12 w-full border bg-white px-4 text-[15px] outline-none transition-shadow placeholder:text-slate-400"
                style={{ color: ink, borderColor: "#E2E8F0", borderRadius: radius, ["--brand" as string]: primary }}
              />
            </label>

            <button
              type="submit"
              disabled={loading}
              className="group inline-flex h-12 w-full items-center justify-center gap-2 text-[15px] font-semibold text-white transition-colors disabled:opacity-70"
              style={{ background: loading ? primaryDark : primary, borderRadius: radius }}
              onMouseEnter={(e) => (e.currentTarget.style.background = primaryDark)}
              onMouseLeave={(e) => { if (!loading) e.currentTarget.style.background = primary; }}
            >
              {loading ? (
                <>
                  <Loader2 className="size-4 animate-spin" />
                  Signing in…
                </>
              ) : (
                <>
                  Sign in
                  <ArrowRight className="size-4 transition-transform group-hover:translate-x-0.5" />
                </>
              )}
            </button>

            <div className="text-center">
              <Link
                href="/forgot-password"
                className="text-[13px] font-medium hover:underline"
                style={{ color: primaryDark }}
              >
                Forgot password?
              </Link>
            </div>
          </form>

        </div>
      </main>

      {/* ── Stage footer: the plate ── */}
      <footer className="absolute inset-x-0 bottom-0 z-10 flex items-center justify-end gap-3 px-6 pb-5 sm:px-10">
        <span className="text-[11px] text-white/35">
          {config.country === "KE" ? "Kenya" : config.country} · {config.currency}
        </span>
        <span
          className="rounded-md border border-white/15 px-2.5 py-1 font-mono text-[11px] uppercase tracking-wider text-white/45"
          title="Your company address"
        >
          {config.subdomain}
        </span>
      </footer>

      {/* Load orchestration + focus styles; stilled for reduced motion. */}
      <style>{`
        .livery-band { animation: livery-in .7s cubic-bezier(.22,.8,.3,1) both; }
        .livery-band-delay { animation-delay: .1s; }
        .door-card { animation: door-in .5s cubic-bezier(.22,.8,.3,1) .18s both; }
        @keyframes livery-in {
          from { opacity: 0; translate: -48px 0; }
          to   { opacity: 1; translate: 0 0; }
        }
        @keyframes door-in {
          from { opacity: 0; translate: 0 16px; }
          to   { opacity: 1; translate: 0 0; }
        }
        .tenant-input:focus {
          border-color: var(--brand);
          box-shadow: 0 0 0 3px color-mix(in srgb, var(--brand) 18%, transparent);
        }
        @media (prefers-reduced-motion: reduce) {
          .livery-band, .livery-band-delay, .door-card { animation: none; }
        }
      `}</style>
    </div>
  );
}

/** Blend two hex colors — used to warm the stage backdrop from the ink. */
function mix(hexA: string, hexB: string, t: number): string {
  const a = hexA.replace("#", "");
  const b = hexB.replace("#", "");
  if (a.length !== 6 || b.length !== 6) return hexA;
  const ch = (i: number) =>
    Math.round(
      parseInt(a.slice(i, i + 2), 16) * (1 - t) + parseInt(b.slice(i, i + 2), 16) * t,
    )
      .toString(16)
      .padStart(2, "0");
  return `#${ch(0)}${ch(2)}${ch(4)}`;
}
