import { Radio } from "lucide-react";
import { Reveal } from "./reveal";
import { LiveMap } from "./live-map";

const FEED = [
  { t: "10:42", label: "Out for delivery", who: "Rider assigned · Westlands" },
  { t: "10:31", label: "Ready for dispatch", who: "Arrived · Nairobi hub" },
  { t: "09:58", label: "In transit", who: "Handed to carrier" },
  { t: "09:20", label: "Received at origin", who: "Agent · CBD" },
];

export function LiveTracking() {
  return (
    <section id="tracking" className="relative overflow-hidden border-y border-border bg-white/50">
      <div className="absolute inset-0 bg-mesh opacity-70" />
      <div className="relative mx-auto grid max-w-7xl items-center gap-10 px-5 py-20 md:gap-12 md:px-8 md:py-32 lg:grid-cols-2">
        <Reveal>
          <span className="inline-flex items-center gap-2 rounded-full border border-border bg-white px-3 py-1.5 text-xs font-medium text-leaf">
            <Radio className="size-3.5" />
            Real-time
          </span>
          <h2 className="font-display mt-5 text-4xl font-bold leading-tight tracking-tight sm:text-5xl">
            Watch the parcel
            <br />
            move — live.
          </h2>
          <p className="mt-5 max-w-lg text-base text-muted-foreground sm:text-lg">
            The moment a rider is dispatched, their phone streams GPS to SasaSend. The sender
            and recipient just open their tracking code and follow the dot — no app, no login.
            Streaming stops the instant it&apos;s delivered, and a rider&apos;s identity is
            never exposed.
          </p>

          <ul className="mt-8 space-y-px overflow-hidden rounded-2xl border border-border bg-border">
            {FEED.map((f, i) => (
              <li key={f.t} className="flex items-center gap-4 bg-white px-4 py-3">
                <span className="font-mono text-xs text-muted-foreground">{f.t}</span>
                <span className={`size-2 rounded-full ${i === 0 ? "bg-leaf" : "bg-amber/50"}`} />
                <span className="text-sm font-medium">{f.label}</span>
                <span className="ml-auto hidden text-xs text-muted-foreground sm:block">
                  {f.who}
                </span>
              </li>
            ))}
          </ul>
        </Reveal>

        <Reveal delay={0.12}>
          <div className="rounded-3xl border border-border bg-white p-3 shadow-xl glow-amber">
            <div className="flex items-center justify-between px-3 py-2.5">
              <span className="font-mono text-xs text-muted-foreground">parcel.SS-7QK2M4PD</span>
              <span className="inline-flex items-center gap-1.5 text-xs font-medium text-leaf">
                <span className="relative flex size-2">
                  <span className="pulse-ring absolute inline-flex size-2 rounded-full bg-leaf" />
                  <span className="relative inline-flex size-2 rounded-full bg-leaf" />
                </span>
                streaming
              </span>
            </div>
            <div className="overflow-hidden rounded-2xl border border-border">
              <LiveMap className="aspect-[16/11]" />
            </div>
          </div>
        </Reveal>
      </div>
    </section>
  );
}
