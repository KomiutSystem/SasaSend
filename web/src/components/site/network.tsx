import Image from "next/image";
import { Reveal } from "./reveal";
import { IMAGES } from "@/lib/images";
import { cn } from "@/lib/utils";

const CARDS = [
  { src: IMAGES.bodaRider, label: "Boda crews", sub: "Last-mile riders", span: "sm:row-span-2" },
  { src: IMAGES.nairobiStreet, label: "Matatu SACCOs", sub: "Inter-town haulage" },
  { src: IMAGES.marketSeller, label: "Neighbourhood agents", sub: "Pickup points" },
  { src: IMAGES.courier, label: "Couriers", sub: "Door delivery", span: "sm:col-span-2" },
];

export function Network() {
  return (
    <section className="mx-auto max-w-7xl px-5 py-20 md:px-8 md:py-28">
      <div className="grid gap-10 lg:grid-cols-[0.9fr_1.1fr] lg:items-center lg:gap-14">
        <Reveal>
          <p className="font-mono text-xs uppercase tracking-[0.25em] text-amber">The network</p>
          <h2 className="font-display mt-4 text-4xl font-bold leading-tight tracking-tight sm:text-5xl">
            Built for the people who already move Africa.
          </h2>
          <p className="mt-5 max-w-md text-base text-muted-foreground sm:text-lg">
            You don&apos;t need a fleet — you need software. SasaSend turns the riders, matatus
            and corner shops already in your network into a coordinated, trackable delivery
            operation.
          </p>
          <dl className="mt-8 grid grid-cols-3 gap-4 max-w-md">
            {[
              ["100%", "your brand"],
              ["0", "cut of deliveries"],
              ["1 day", "to onboard"],
            ].map(([n, l]) => (
              <div key={l} className="rounded-2xl border border-border bg-white p-4">
                <dt className="font-display text-2xl font-bold text-amber">{n}</dt>
                <dd className="mt-1 text-xs text-muted-foreground">{l}</dd>
              </div>
            ))}
          </dl>
        </Reveal>

        <Reveal delay={0.1}>
          <div className="grid auto-rows-[150px] grid-cols-2 gap-3 sm:auto-rows-[180px]">
            {CARDS.map((c) => (
              <div
                key={c.label}
                className={cn(
                  "group relative overflow-hidden rounded-2xl border border-border",
                  c.span
                )}
              >
                <Image
                  src={c.src}
                  alt={c.label}
                  fill
                  sizes="(max-width: 640px) 50vw, 30vw"
                  className="object-cover transition-transform duration-700 group-hover:scale-105"
                />
                <div className="absolute inset-0 bg-gradient-to-t from-ink/80 via-ink/10 to-transparent" />
                <div className="absolute bottom-0 left-0 p-4">
                  <p className="font-display text-lg font-semibold text-cream">{c.label}</p>
                  <p className="text-xs text-cream/70">{c.sub}</p>
                </div>
              </div>
            ))}
          </div>
        </Reveal>
      </div>
    </section>
  );
}
