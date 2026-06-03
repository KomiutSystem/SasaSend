import { Check, X } from "lucide-react";
import { Reveal } from "./reveal";

const US = [
  "You own the customer, the cash and the brand",
  "Onboard your existing agents & riders in minutes",
  "Flat monthly fee — costs don't balloon with success",
  "Multi-tenant: every operator fully isolated",
];

const THEM = [
  "Hand your customers to someone else's brand",
  "Locked into one operator's fixed network",
  "Per-delivery cuts and COD floats to reconcile",
  "Your data mixed into a single shared system",
];

export function Platform() {
  return (
    <section className="mx-auto max-w-7xl px-5 py-24 md:px-8 md:py-32">
      <Reveal className="mx-auto max-w-3xl text-center">
        <p className="font-mono text-xs uppercase tracking-[0.25em] text-amber">The difference</p>
        <h2 className="font-display mt-4 text-4xl font-bold leading-tight tracking-tight sm:text-5xl">
          We&apos;re not another courier.
          <br />
          We&apos;re the <span className="text-amber">rails couriers run on.</span>
        </h2>
        <p className="mt-5 text-lg text-muted-foreground">
          The big delivery apps want to be your network. SasaSend wants to power yours.
        </p>
      </Reveal>

      <div className="mx-auto mt-14 grid max-w-4xl gap-4 md:grid-cols-2">
        <Reveal className="h-full">
          <div className="flex h-full flex-col rounded-3xl border border-amber/30 bg-gradient-to-br from-white to-sand p-7 glow-amber">
            <h3 className="font-display text-xl font-bold text-amber">With SasaSend</h3>
            <ul className="mt-5 space-y-3.5">
              {US.map((u) => (
                <li key={u} className="flex items-start gap-3 text-sm">
                  <span className="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-amber text-primary-foreground">
                    <Check className="size-3.5" />
                  </span>
                  <span className="text-foreground/90">{u}</span>
                </li>
              ))}
            </ul>
          </div>
        </Reveal>

        <Reveal delay={0.1} className="h-full">
          <div className="flex h-full flex-col rounded-3xl border border-border bg-white p-7">
            <h3 className="font-display text-xl font-bold text-muted-foreground">
              Handing it to a courier app
            </h3>
            <ul className="mt-5 space-y-3.5">
              {THEM.map((t) => (
                <li key={t} className="flex items-start gap-3 text-sm">
                  <span className="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full border border-border text-muted-foreground">
                    <X className="size-3.5" />
                  </span>
                  <span className="text-muted-foreground">{t}</span>
                </li>
              ))}
            </ul>
          </div>
        </Reveal>
      </div>
    </section>
  );
}
