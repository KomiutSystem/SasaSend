"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import Link from "next/link";
import { useParams } from "next/navigation";
import {
  ArrowRight,
  Bell,
  CheckCircle2,
  Clock,
  Loader2,
  MapPin,
  Navigation,
  PackageCheck,
  Phone,
  Radio,
  Search,
  ShieldCheck,
  Truck,
} from "lucide-react";
import { api, getTenantConfig, type TenantConfig } from "@/lib/api";

/**
 * White-label tenant LANDING page — /<tenant> (e.g. /nicco). In production
 * this is the root of the courier's own domain (niccomoversparcels.co.ke)
 * or their subdomain — the Next middleware rewrites the host onto this route.
 *
 * Audience: the courier's CUSTOMERS. The hero is a live-tracking console —
 * people arrive holding an SMS with a code. Everything is themed from the
 * tenant's brand colour, so one page dresses itself for any courier.
 */

type TrackEvent = { type?: string; created_at?: string };

type TrackResult = {
  tracking_code: string;
  state: string;
  state_label: string;
  delivery_type?: string;
  sender_name?: string;
  recipient_name?: string;
  created_at?: string;
  events?: TrackEvent[];
};

/** Where a state sits on the customer-facing journey (0..3). */
const STEP_OF: Record<string, number> = {
  created: 0,
  received_at_origin: 1,
  in_transit: 1,
  arrived_at_destination: 2,
  ready_for_pickup: 2,
  out_for_delivery: 2,
  delivered: 3,
};

const STEPS = ["Booked", "In transit", "Almost there", "Delivered"];
const STEP_ICONS = [PackageCheck, Truck, Navigation, CheckCircle2];

const DEAD_STATES = new Set(["cancelled", "returned", "lost"]);

/** Curved courier route used by the live-map hero visual (400×300 space). */
const ROUTE = "M36,256 C132,232 150,150 232,132 C300,117 316,84 366,52";

function humanizeEvent(t?: string) {
  if (!t) return "Update";
  return t.replace(/[_-]+/g, " ").replace(/\b\w/g, (c) => c.toUpperCase());
}

function eventTime(iso?: string) {
  if (!iso) return "";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return "";
  return `${d.toLocaleDateString(undefined, { month: "short", day: "numeric" })} · ${d.toLocaleTimeString(
    undefined,
    { hour: "2-digit", minute: "2-digit" },
  )}`;
}

export default function TenantLandingPage() {
  const { tenant } = useParams<{ tenant: string }>();

  const [config, setConfig] = useState<TenantConfig | null>(null);
  const [booting, setBooting] = useState(true);
  const [notFound, setNotFound] = useState(false);

  const [code, setCode] = useState("");
  const [tracking, setTracking] = useState(false);
  const [result, setResult] = useState<TrackResult | null>(null);
  const [trackError, setTrackError] = useState<string | null>(null);
  const resultRef = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    if (!tenant) return;
    getTenantConfig(tenant)
      .then(setConfig)
      .catch(() => setNotFound(true))
      .finally(() => setBooting(false));
  }, [tenant]);

  async function onTrack(e: FormEvent) {
    e.preventDefault();
    const clean = code.trim().toUpperCase();
    if (!clean) return;
    setTracking(true);
    setTrackError(null);
    setResult(null);
    try {
      const d = await api<{ data: TrackResult }>(`/api/track/${encodeURIComponent(clean)}`);
      setResult(d.data);
      requestAnimationFrame(() =>
        resultRef.current?.scrollIntoView({ behavior: "smooth", block: "start" }),
      );
    } catch {
      setTrackError("We couldn't find that code. Check the SMS we sent you and try again.");
    } finally {
      setTracking(false);
    }
  }

  const colors = config?.theme?.colors ?? {};
  const primary = colors.primary || config?.brand_color || "#3CBD96";
  const primaryDark = colors.primaryDark || `color-mix(in srgb, ${primary} 78%, #08080a)`;
  const ink = colors.ink || "#0B1220";
  const muted = colors.muted || "#64748B";
  const name = config?.display_name ?? "";
  const wordmark = (config?.theme?.wordmark || name).toUpperCase();

  // Brand tints that hold up for ANY primary colour (red, green, blue…).
  const withA = (pct: number) => `color-mix(in srgb, ${primary} ${pct}%, transparent)`;
  const onWhite = (pct: number) => `color-mix(in srgb, ${primary} ${pct}%, #ffffff)`;

  if (booting) {
    return (
      <div className="grid min-h-screen place-items-center bg-white">
        <Loader2 className="size-5 animate-spin" style={{ color: withA(45) }} />
      </div>
    );
  }

  if (notFound || !config) {
    return (
      <div className="grid min-h-screen place-items-center bg-white px-6">
        <div className="max-w-sm text-center">
          <p className="font-display text-2xl font-extrabold text-slate-800">Company not found</p>
          <p className="mt-3 text-sm leading-relaxed text-slate-500">
            There is no company at this address.
          </p>
        </div>
      </div>
    );
  }

  const step = result ? STEP_OF[result.state] ?? 0 : 0;
  const dead = result ? DEAD_STATES.has(result.state) : false;
  const fillPct = (step / (STEPS.length - 1)) * 100;
  const events = (result?.events ?? []).slice().reverse().slice(0, 6);

  const renderLogo = () =>
    config.logo_url ? (
      // eslint-disable-next-line @next/next/no-img-element
      <img src={config.logo_url} alt={name} className="h-8 w-auto" />
    ) : (
      <span
        aria-hidden
        className="grid size-8 place-items-center rounded-lg text-white"
        style={{ background: `linear-gradient(135deg, ${primary}, ${primaryDark})` }}
      >
        <Truck className="size-4" />
      </span>
    );

  return (
    <div className="min-h-screen bg-white" style={{ color: ink }}>
      {/* Livery stripe — the brand's paint across the very top */}
      <div
        aria-hidden
        className="h-1 w-full"
        style={{ background: `linear-gradient(90deg, ${primaryDark}, ${primary} 50%, ${primaryDark})` }}
      />

      {/* Sticky glass header */}
      <header className="sticky top-0 z-40 border-b border-slate-100/70 bg-white/75 backdrop-blur-xl">
        <div className="mx-auto flex max-w-6xl items-center justify-between px-5 py-3.5 sm:px-8">
          <div className="flex items-center gap-2.5">
            {renderLogo()}
            <span
              className="font-display text-sm font-extrabold sm:text-[15px]"
              style={{ color: ink, letterSpacing: "0.16em" }}
            >
              {wordmark}
            </span>
          </div>
          <div className="flex items-center gap-2">
            {config.support_phone && (
              <a
                href={`tel:${config.support_phone.replace(/\s/g, "")}`}
                className="hidden items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors hover:bg-slate-50 sm:inline-flex"
                style={{ color: muted }}
              >
                <Phone className="size-4" />
                {config.support_phone}
              </a>
            )}
            <Link
              href={`/${tenant}/login`}
              className="rounded-lg px-4 py-2 text-sm font-semibold text-white shadow-sm transition-transform hover:-translate-y-px"
              style={{ background: ink }}
            >
              Staff sign in
            </Link>
          </div>
        </div>
      </header>

      <main>
        {/* ─────────────────────────── Hero ─────────────────────────── */}
        <section className="relative overflow-hidden">
          {/* Ambient brand aurora + faint grid */}
          <div aria-hidden className="pointer-events-none absolute inset-0 -z-10">
            <div className="bg-grid absolute inset-0 opacity-[0.5]" />
            <div
              className="absolute -right-28 -top-40 size-[38rem] rounded-full blur-3xl"
              style={{ background: withA(15) }}
            />
            <div
              className="absolute -left-40 top-40 size-[32rem] rounded-full blur-3xl"
              style={{ background: withA(9) }}
            />
            <div className="absolute inset-x-0 bottom-0 h-40 bg-gradient-to-b from-transparent to-white" />
          </div>

          <div className="mx-auto grid max-w-6xl items-center gap-10 px-5 py-14 sm:px-8 lg:grid-cols-[1.05fr_0.95fr] lg:py-20">
            {/* Left — copy + tracker */}
            <div>
              <span
                className="inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs font-semibold"
                style={{ borderColor: withA(28), color: primaryDark, background: withA(7) }}
              >
                <span className="relative flex size-2">
                  <span
                    className="absolute inline-flex h-full w-full animate-ping rounded-full opacity-75"
                    style={{ background: primary }}
                  />
                  <span className="relative inline-flex size-2 rounded-full" style={{ background: primary }} />
                </span>
                Live parcel tracking
              </span>

              <h1
                className="font-display mt-5 text-[2.6rem] font-extrabold leading-[1.02] tracking-tight sm:text-[3.1rem] lg:text-[3.4rem]"
                style={{ color: ink }}
              >
                Your parcel, <span style={{ color: primary }}>live</span>.
                <br />
                Every step of the way.
              </h1>

              <p className="mt-5 max-w-md text-[15px] leading-relaxed sm:text-base" style={{ color: muted }}>
                Drop in the code from your SMS and watch it move — from the branch, onto the road,
                all the way to the doorstep.
              </p>

              {/* Tracker console */}
              <form
                onSubmit={onTrack}
                className="mt-8 flex max-w-xl items-center gap-2 rounded-2xl bg-white p-2 ring-1 ring-slate-100"
                style={{ boxShadow: "0 24px 60px -30px rgba(2,6,23,.4)" }}
              >
                <div className="grid size-11 shrink-0 place-items-center">
                  <Search className="size-5" style={{ color: withA(55) }} />
                </div>
                <input
                  value={code}
                  onChange={(e) => setCode(e.target.value)}
                  placeholder="Enter tracking code"
                  autoCapitalize="characters"
                  autoCorrect="off"
                  spellCheck={false}
                  aria-label="Tracking code"
                  className="h-11 min-w-0 flex-1 bg-transparent font-mono text-[15px] uppercase tracking-wider outline-none placeholder:font-sans placeholder:normal-case placeholder:tracking-normal placeholder:text-slate-400"
                  style={{ color: ink }}
                />
                <button
                  type="submit"
                  disabled={tracking || !code.trim()}
                  className="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl px-5 text-sm font-semibold text-white transition-transform hover:-translate-y-px disabled:translate-y-0 disabled:opacity-60"
                  style={{ background: `linear-gradient(135deg, ${primary}, ${primaryDark})` }}
                >
                  {tracking ? <Loader2 className="size-4 animate-spin" /> : <ArrowRight className="size-4" />}
                  <span className="hidden sm:inline">Track</span>
                </button>
              </form>

              {trackError && (
                <div
                  className="animate-in fade-in slide-in-from-top-1 mt-4 flex max-w-xl items-start gap-2 rounded-xl border px-4 py-3 text-sm"
                  style={{ borderColor: "#FECACA", background: "#FEF2F2", color: "#B91C1C" }}
                  role="alert"
                >
                  <Radio className="mt-0.5 size-4 shrink-0" />
                  {trackError}
                </div>
              )}

              {/* Trust chips */}
              <div className="mt-6 flex flex-wrap items-center gap-x-5 gap-y-2 text-[13px]" style={{ color: muted }}>
                <span className="inline-flex items-center gap-1.5">
                  <Bell className="size-4" style={{ color: primary }} /> SMS at every step
                </span>
                <span className="inline-flex items-center gap-1.5">
                  <ShieldCheck className="size-4" style={{ color: primary }} /> Signed for on delivery
                </span>
                <span className="inline-flex items-center gap-1.5">
                  <Radio className="size-4" style={{ color: primary }} /> Real-time status
                </span>
              </div>
            </div>

            {/* Right — live map visual */}
            <div className="relative">
              <LiveMap primary={primary} primaryDark={primaryDark} ink={ink} withA={withA} />
            </div>
          </div>
        </section>

        {/* ─────────────────────── Tracking result ─────────────────────── */}
        {result && (
          <section ref={resultRef} className="mx-auto max-w-6xl scroll-mt-24 px-5 pb-4 pt-2 sm:px-8">
            <div
              className="animate-in fade-in slide-in-from-bottom-4 mx-auto max-w-3xl overflow-hidden rounded-3xl border border-slate-100 bg-white duration-500"
              style={{ boxShadow: "0 30px 80px -40px rgba(2,6,23,.35)" }}
            >
              {/* Status banner */}
              <div
                className="flex items-center justify-between gap-3 px-6 py-4 sm:px-8"
                style={{
                  background: dead
                    ? "linear-gradient(135deg,#7f1d1d,#b91c1c)"
                    : `linear-gradient(135deg, ${primaryDark}, ${primary})`,
                }}
              >
                <div className="min-w-0">
                  <p className="font-mono text-[12px] uppercase tracking-widest text-white/70">
                    {result.tracking_code}
                  </p>
                  <p className="font-display truncate text-xl font-extrabold text-white sm:text-2xl">
                    {result.state_label}
                  </p>
                </div>
                <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-white/15 text-white ring-1 ring-white/25">
                  {dead ? <Radio className="size-6" /> : (() => {
                    const Icon = STEP_ICONS[step] ?? Truck;
                    return <Icon className="size-6" />;
                  })()}
                </span>
              </div>

              <div className="px-6 py-6 sm:px-8">
                {/* Progress rail */}
                {!dead && (
                  <div className="relative">
                    <div className="absolute left-0 right-0 top-4 h-1 rounded-full bg-slate-100" />
                    <div
                      className="absolute left-0 top-4 h-1 rounded-full transition-[width] duration-700 ease-out"
                      style={{ width: `${fillPct}%`, background: `linear-gradient(90deg, ${primary}, ${primaryDark})` }}
                    />
                    <div className="relative flex justify-between">
                      {STEPS.map((label, i) => {
                        const done = i < step;
                        const active = i === step;
                        const Icon = STEP_ICONS[i];
                        return (
                          <div key={label} className="flex w-16 flex-col items-center gap-2 text-center">
                            <span
                              className="grid size-9 place-items-center rounded-full ring-4 ring-white transition-colors"
                              style={
                                done || active
                                  ? { background: primary, color: "#fff" }
                                  : { background: "#F1F5F9", color: "#94A3B8" }
                              }
                            >
                              {done ? <CheckCircle2 className="size-5" /> : <Icon className="size-4" />}
                            </span>
                            <span
                              className="text-[11px] font-semibold leading-tight"
                              style={{ color: done || active ? ink : "#94A3B8" }}
                            >
                              {label}
                            </span>
                          </div>
                        );
                      })}
                    </div>
                  </div>
                )}

                {/* From / To */}
                <dl className="mt-7 grid grid-cols-2 gap-4">
                  <div className="rounded-2xl p-4" style={{ background: onWhite(5) }}>
                    <dt className="text-[11px] font-semibold uppercase tracking-wide" style={{ color: muted }}>
                      From
                    </dt>
                    <dd className="mt-1 font-semibold" style={{ color: ink }}>
                      {result.sender_name || "—"}
                    </dd>
                  </div>
                  <div className="rounded-2xl p-4" style={{ background: onWhite(5) }}>
                    <dt className="text-[11px] font-semibold uppercase tracking-wide" style={{ color: muted }}>
                      To
                    </dt>
                    <dd className="mt-1 font-semibold" style={{ color: ink }}>
                      {result.recipient_name || "—"}
                    </dd>
                  </div>
                </dl>

                {/* Event timeline */}
                {events.length > 0 && (
                  <div className="mt-7">
                    <p className="text-[11px] font-semibold uppercase tracking-wide" style={{ color: muted }}>
                      Journey
                    </p>
                    <ol className="mt-3 space-y-0">
                      {events.map((ev, i) => (
                        <li key={i} className="flex gap-3">
                          <div className="flex flex-col items-center">
                            <span
                              className="mt-1 size-2.5 rounded-full ring-4 ring-white"
                              style={{ background: i === 0 ? primary : "#CBD5E1" }}
                            />
                            {i < events.length - 1 && <span className="w-px flex-1 bg-slate-200" />}
                          </div>
                          <div className="pb-4">
                            <p className="text-sm font-semibold" style={{ color: ink }}>
                              {humanizeEvent(ev.type)}
                            </p>
                            <p className="mt-0.5 flex items-center gap-1 text-xs" style={{ color: muted }}>
                              <Clock className="size-3" />
                              {eventTime(ev.created_at)}
                            </p>
                          </div>
                        </li>
                      ))}
                    </ol>
                  </div>
                )}

                {result.state === "delivered" && (
                  <div
                    className="mt-5 flex items-center gap-2 rounded-2xl px-4 py-3 text-sm font-medium"
                    style={{ background: withA(9), color: primaryDark }}
                  >
                    <CheckCircle2 className="size-5" />
                    Delivered. Thank you for choosing {name}.
                  </div>
                )}
              </div>
            </div>
          </section>
        )}

        {/* ───────────────────────── How it works ───────────────────────── */}
        <section className="mx-auto max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
          <div className="max-w-xl">
            <p className="text-sm font-semibold uppercase tracking-wide" style={{ color: primary }}>
              How it works
            </p>
            <h2 className="font-display mt-2 text-3xl font-extrabold tracking-tight" style={{ color: ink }}>
              Send it, and stay in the loop.
            </h2>
          </div>

          <div className="mt-10 grid gap-5 sm:grid-cols-3">
            {[
              {
                icon: MapPin,
                title: "Book at any branch",
                body: "Bring your parcel to the stage and pay at the till. That's it — we handle the rest.",
              },
              {
                icon: Bell,
                title: "Get your code by SMS",
                body: "Sender and receiver both get the tracking code the moment the parcel is booked.",
              },
              {
                icon: PackageCheck,
                title: "Track until it lands",
                body: "Follow it here anytime. The receiver confirms handover with a delivery code.",
              },
            ].map((s, i) => (
              <div
                key={s.title}
                className="group relative overflow-hidden rounded-3xl border border-slate-100 bg-white p-6 transition-all duration-300 hover:-translate-y-1"
                style={{ boxShadow: "0 1px 0 rgba(2,6,23,.03)" }}
                onMouseEnter={(e) => (e.currentTarget.style.boxShadow = "0 30px 60px -34px rgba(2,6,23,.3)")}
                onMouseLeave={(e) => (e.currentTarget.style.boxShadow = "0 1px 0 rgba(2,6,23,.03)")}
              >
                <span
                  aria-hidden
                  className="font-display absolute -right-2 -top-3 text-7xl font-black leading-none"
                  style={{ color: withA(8) }}
                >
                  {i + 1}
                </span>
                <span
                  className="relative grid size-12 place-items-center rounded-2xl"
                  style={{ background: withA(11), color: primaryDark }}
                >
                  <s.icon className="size-6" />
                </span>
                <h3 className="font-display relative mt-5 text-lg font-bold" style={{ color: ink }}>
                  {s.title}
                </h3>
                <p className="relative mt-2 text-sm leading-relaxed" style={{ color: muted }}>
                  {s.body}
                </p>
              </div>
            ))}
          </div>
        </section>

        {/* ─────────────────────────── CTA band ─────────────────────────── */}
        <section className="mx-auto max-w-6xl px-5 pb-16 sm:px-8">
          <div
            className="relative overflow-hidden rounded-[2rem] px-8 py-12 sm:px-14 sm:py-14"
            style={{ background: `linear-gradient(135deg, ${primaryDark}, ${primary})` }}
          >
            <div
              aria-hidden
              className="pointer-events-none absolute -right-10 -top-16 size-72 rounded-full"
              style={{ background: "rgba(255,255,255,.10)" }}
            />
            <div
              aria-hidden
              className="pointer-events-none absolute -bottom-20 left-1/3 size-72 rounded-full"
              style={{ background: "rgba(255,255,255,.08)" }}
            />
            <div className="relative flex flex-col items-start justify-between gap-6 sm:flex-row sm:items-center">
              <div>
                <h2 className="font-display text-2xl font-extrabold text-white sm:text-3xl">
                  Sending a parcel today?
                </h2>
                <p className="mt-2 max-w-md text-[15px] leading-relaxed text-white/85">
                  Walk into any {name} branch — booking takes minutes, and both of you get a code to
                  follow it every step of the way.
                </p>
              </div>
              {config.support_phone && (
                <a
                  href={`tel:${config.support_phone.replace(/\s/g, "")}`}
                  className="inline-flex shrink-0 items-center gap-2 rounded-xl bg-white px-6 py-3.5 text-sm font-bold shadow-lg transition-transform hover:-translate-y-px"
                  style={{ color: primaryDark }}
                >
                  <Phone className="size-4" />
                  {config.support_phone}
                </a>
              )}
            </div>
          </div>
        </section>
      </main>

      {/* Footer */}
      <footer className="border-t border-slate-100">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-5 py-8 sm:px-8">
          <div className="flex items-center gap-2.5">
            {renderLogo()}
            <span
              className="font-display text-sm font-extrabold"
              style={{ color: ink, letterSpacing: "0.14em" }}
            >
              {wordmark}
            </span>
          </div>
          <p className="text-xs" style={{ color: muted }}>
            © {new Date().getFullYear()} {name} · {config.country === "KE" ? "Kenya" : config.country}
          </p>
        </div>
      </footer>
    </div>
  );
}

/* ────────────────────────────────────────────────────────────────────────
 * Live map — the hero's animated tracking visual. A courier dot rides a
 * curved route across a dotted map, with a live status chip and pins. Pure
 * SVG motion; falls still under prefers-reduced-motion (via .route-dash).
 * ──────────────────────────────────────────────────────────────────────── */
function LiveMap({
  primary,
  primaryDark,
  ink,
  withA,
}: {
  primary: string;
  primaryDark: string;
  ink: string;
  withA: (pct: number) => string;
}) {
  return (
    <div className="animate-floaty relative mx-auto w-full max-w-[30rem]">
      <div
        className="relative aspect-[4/3] overflow-hidden rounded-[1.75rem] border border-slate-100 bg-white"
        style={{
          boxShadow: "0 40px 90px -50px rgba(2,6,23,.5)",
          backgroundImage: `radial-gradient(${withA(35)} 1px, transparent 1px)`,
          backgroundSize: "18px 18px",
        }}
      >
        {/* soft brand wash */}
        <div
          aria-hidden
          className="pointer-events-none absolute inset-0"
          style={{ background: `radial-gradient(120% 90% at 90% 0%, ${withA(10)}, transparent 55%)` }}
        />

        {/* route */}
        <svg
          viewBox="0 0 400 300"
          preserveAspectRatio="none"
          className="absolute inset-0 h-full w-full"
          aria-hidden
        >
          <path d={ROUTE} fill="none" stroke={withA(18)} strokeWidth="4" strokeLinecap="round" />
          <path
            d={ROUTE}
            fill="none"
            stroke={primary}
            strokeWidth="4"
            strokeLinecap="round"
            className="route-dash"
          />
          {/* moving courier dot */}
          <circle r="9" fill={primary} stroke="#fff" strokeWidth="4" style={{ filter: "drop-shadow(0 4px 8px rgba(2,6,23,.25))" }}>
            <animateMotion dur="6s" repeatCount="indefinite" rotate="0" path={ROUTE} />
          </circle>
        </svg>

        {/* origin marker + pulse */}
        <div className="absolute" style={{ left: "9%", top: "85.3%", transform: "translate(-50%,-50%)" }}>
          <span className="relative flex size-3">
            <span className="pulse-ring absolute inline-flex size-3 rounded-full" style={{ background: withA(60) }} />
            <span className="relative inline-flex size-3 rounded-full ring-2 ring-white" style={{ background: ink }} />
          </span>
        </div>

        {/* destination pin */}
        <div
          className="absolute grid size-9 place-items-center rounded-full bg-white text-white ring-1 ring-slate-100"
          style={{
            left: "91.5%",
            top: "17.3%",
            transform: "translate(-50%,-50%)",
            boxShadow: "0 10px 24px -10px rgba(2,6,23,.4)",
          }}
        >
          <span className="grid size-7 place-items-center rounded-full" style={{ background: primary }}>
            <MapPin className="size-4" />
          </span>
        </div>

        {/* live status chip */}
        <div className="absolute left-4 top-4 flex items-center gap-2 rounded-full bg-white/85 px-3 py-1.5 text-xs font-semibold ring-1 ring-slate-100 backdrop-blur">
          <span className="relative flex size-2">
            <span className="absolute inline-flex h-full w-full animate-ping rounded-full opacity-75" style={{ background: primary }} />
            <span className="relative inline-flex size-2 rounded-full" style={{ background: primary }} />
          </span>
          <span style={{ color: ink }}>On the move</span>
        </div>
      </div>

      {/* floating ETA card */}
      <div
        className="absolute -bottom-5 -left-4 flex items-center gap-3 rounded-2xl bg-white px-4 py-3 ring-1 ring-slate-100 sm:-left-6"
        style={{ boxShadow: "0 24px 50px -28px rgba(2,6,23,.4)" }}
      >
        <span className="grid size-10 place-items-center rounded-xl" style={{ background: withA(12), color: primaryDark }}>
          <Truck className="size-5" />
        </span>
        <div className="leading-tight">
          <p className="text-[11px] font-medium" style={{ color: "#94A3B8" }}>
            Out for delivery
          </p>
          <p className="text-sm font-bold" style={{ color: ink }}>
            Arriving soon
          </p>
        </div>
      </div>

      {/* floating notify pill */}
      <div
        className="absolute -right-3 top-6 hidden items-center gap-2 rounded-xl bg-white px-3 py-2 text-xs font-semibold ring-1 ring-slate-100 sm:flex"
        style={{ boxShadow: "0 18px 40px -24px rgba(2,6,23,.4)", color: ink }}
      >
        <Bell className="size-3.5" style={{ color: primary }} />
        SMS sent
      </div>
    </div>
  );
}
