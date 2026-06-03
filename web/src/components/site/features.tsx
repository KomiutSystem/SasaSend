import {
  Boxes,
  Globe2,
  KeyRound,
  MessageSquareText,
  Navigation,
  Store,
  Terminal,
  Wallet,
} from "lucide-react";
import { Reveal } from "./reveal";
import { cn } from "@/lib/utils";

type Feature = {
  icon: typeof Boxes;
  title: string;
  body: string;
  className?: string;
  accent?: boolean;
};

const FEATURES: Feature[] = [
  {
    icon: MessageSquareText,
    title: "SMS both parties, automatically",
    body: "Tracking code on creation, plus 'ready for pickup', 'out for delivery' and OTP — sent to sender and recipient over each operator's own gateway. Works on any phone, no app.",
    className: "lg:col-span-2",
    accent: true,
  },
  {
    icon: Navigation,
    title: "Live rider tracking",
    body: "Assigned riders stream GPS; anyone with the code watches it move in real time.",
  },
  {
    icon: Boxes,
    title: "Multi-tenant by design",
    body: "Every operator is fully walled off — their agents, parcels, riders and branding.",
  },
  {
    icon: KeyRound,
    title: "OTP-confirmed handover",
    body: "A one-time code closes every delivery — proof for sender, recipient and operator.",
  },
  {
    icon: Store,
    title: "Pickup-point network",
    body: "Model shops, kiosks and hubs as collection points with hours and geolocation.",
  },
  {
    icon: Wallet,
    title: "We never touch the money",
    body: "No COD, no escrow. Operators keep their cash flow; you pay a flat monthly fee to use the platform.",
    className: "lg:col-span-2",
    accent: true,
  },
  {
    icon: Globe2,
    title: "Country-agnostic",
    body: "Currency, phone formats and regions are data — launch in Kenya, expand anywhere.",
  },
  {
    icon: Terminal,
    title: "Clean REST API",
    body: "Token-auth endpoints for every resource — build your own apps on top.",
  },
];

export function Features() {
  return (
    <section id="features" className="relative mx-auto max-w-7xl px-5 py-24 md:px-8 md:py-32">
      <Reveal className="max-w-2xl">
        <p className="font-mono text-xs uppercase tracking-[0.25em] text-amber">What you get</p>
        <h2 className="font-display mt-4 text-4xl font-bold leading-tight tracking-tight sm:text-5xl">
          Everything a delivery network needs. None of the parts that slow it down.
        </h2>
      </Reveal>

      <div className="mt-14 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {FEATURES.map((f, i) => (
          <Reveal key={f.title} delay={(i % 4) * 0.06} className={cn("h-full", f.className)}>
            <article
              className={cn(
                "group flex h-full flex-col rounded-2xl border border-border bg-white p-6 shadow-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-md",
                f.accent && "bg-gradient-to-br from-white to-sand"
              )}
            >
              <div
                className={cn(
                  "grid size-11 place-items-center rounded-xl border border-border bg-sand text-amber transition-colors group-hover:border-amber/40",
                  f.accent && "bg-amber text-primary-foreground"
                )}
              >
                <f.icon className="size-5" />
              </div>
              <h3 className="font-display mt-5 text-lg font-semibold">{f.title}</h3>
              <p className="mt-2 text-sm leading-relaxed text-muted-foreground">{f.body}</p>
            </article>
          </Reveal>
        ))}
      </div>
    </section>
  );
}
