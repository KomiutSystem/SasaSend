import Link from "next/link";
import { Check } from "lucide-react";
import { Reveal } from "./reveal";
import { cn } from "@/lib/utils";

const TIERS = [
  {
    name: "Starter",
    price: "5,000",
    unit: "/mo",
    blurb: "For a single-town crew finding its feet.",
    features: [
      "Up to 500 parcels / month",
      "1 pickup hub",
      "SMS over your own sender ID",
      "Live tracking & OTP confirmation",
    ],
    cta: "Start free trial",
    featured: false,
  },
  {
    name: "Growth",
    price: "15,000",
    unit: "/mo",
    blurb: "For networks scaling across counties.",
    features: [
      "Up to 2,000 parcels / month",
      "Unlimited hubs & riders",
      "Full REST API access",
      "Priority support",
      "Then KES 15 / extra parcel",
    ],
    cta: "Onboard your network",
    featured: true,
  },
  {
    name: "Scale",
    price: "Custom",
    unit: "",
    blurb: "For multi-region operators & aggregators.",
    features: [
      "Unlimited parcels",
      "Multi-country, multi-currency",
      "Dedicated support & SLA",
      "Onboarding assistance",
    ],
    cta: "Talk to us",
    featured: false,
  },
];

export function Pricing() {
  return (
    <section id="pricing" className="mx-auto max-w-7xl px-5 py-24 md:px-8 md:py-32">
      <Reveal className="mx-auto max-w-2xl text-center">
        <p className="font-mono text-xs uppercase tracking-[0.25em] text-amber">Pricing</p>
        <h2 className="font-display mt-4 text-4xl font-bold leading-tight tracking-tight sm:text-5xl">
          Pay to use the platform. That&apos;s it.
        </h2>
        <p className="mt-4 text-lg text-muted-foreground">
          A flat monthly subscription per operator — no per-delivery cut, no COD float. Prices
          in KES; billed in your local currency as you expand.
        </p>
      </Reveal>

      <div className="mt-14 grid gap-5 lg:grid-cols-3">
        {TIERS.map((t, i) => (
          <Reveal key={t.name} delay={i * 0.08} className="h-full">
            <div
              className={cn(
                "flex h-full flex-col rounded-3xl border p-7",
                t.featured
                  ? "border-amber/40 bg-gradient-to-b from-sand to-white glow-amber"
                  : "border-border bg-white shadow-sm"
              )}
            >
              <div className="flex items-center justify-between">
                <h3 className="font-display text-xl font-bold">{t.name}</h3>
                {t.featured && (
                  <span className="rounded-full bg-amber px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-primary-foreground">
                    Most popular
                  </span>
                )}
              </div>
              <p className="mt-2 text-sm text-muted-foreground">{t.blurb}</p>

              <div className="mt-6 flex items-end gap-1.5">
                {t.price !== "Custom" && (
                  <span className="font-mono text-sm text-muted-foreground">KES</span>
                )}
                <span className="font-display text-5xl font-bold leading-none">{t.price}</span>
                <span className="pb-1 text-sm text-muted-foreground">{t.unit}</span>
              </div>

              <ul className="mt-7 space-y-3">
                {t.features.map((f) => (
                  <li key={f} className="flex items-start gap-2.5 text-sm">
                    <Check
                      className={cn(
                        "mt-0.5 size-4 shrink-0",
                        t.featured ? "text-amber" : "text-lime"
                      )}
                    />
                    <span className="text-foreground/90">{f}</span>
                  </li>
                ))}
              </ul>

              <Link
                href={t.name === "Scale" ? "/register?plan=scale" : "/register"}
                className={cn(
                  "mt-8 inline-flex items-center justify-center rounded-full px-5 py-3 text-sm font-semibold transition-transform hover:-translate-y-0.5",
                  t.featured
                    ? "bg-amber text-primary-foreground"
                    : "border border-border bg-white text-foreground hover:bg-secondary"
                )}
              >
                {t.cta}
              </Link>
            </div>
          </Reveal>
        ))}
      </div>
    </section>
  );
}
