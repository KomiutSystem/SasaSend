import { Reveal } from "./reveal";

const STEPS = [
  {
    n: "01",
    title: "Create the parcel",
    body: "An operator logs the sender, recipient and destination. SasaSend mints a unique tracking code.",
  },
  {
    n: "02",
    title: "Both parties get an SMS",
    body: "The code is texted to the sender and the recipient instantly — over your own SMS sender ID.",
  },
  {
    n: "03",
    title: "Move it through your network",
    body: "Hand off between agents, boda riders and matatus. Every scan is logged as chain-of-custody.",
  },
  {
    n: "04",
    title: "Out for delivery, live",
    body: "The assigned rider streams GPS. Anyone holding the code watches the parcel move on a map.",
  },
  {
    n: "05",
    title: "Confirmed with an OTP",
    body: "The recipient reads a one-time code to the rider. Delivery closes — proof on both sides.",
  },
];

export function HowItWorks() {
  return (
    <section id="how" className="mx-auto max-w-7xl px-5 py-24 md:px-8 md:py-32">
      <Reveal className="max-w-2xl">
        <p className="font-mono text-xs uppercase tracking-[0.25em] text-amber">The journey</p>
        <h2 className="font-display mt-4 text-4xl font-bold leading-tight tracking-tight sm:text-5xl">
          One parcel, end to end.
        </h2>
        <p className="mt-4 text-lg text-muted-foreground">
          The same flow whether it&apos;s an estate drop in Nairobi or an upcountry haul on a
          matatu. You orchestrate; we keep everyone in the loop.
        </p>
      </Reveal>

      <div className="mt-14 grid gap-px overflow-hidden rounded-3xl border border-border bg-border md:grid-cols-2 lg:grid-cols-5">
        {STEPS.map((s, i) => (
          <Reveal
            key={s.n}
            delay={i * 0.07}
            className="group h-full bg-white p-6 transition-colors hover:bg-sand"
          >
            <div className="flex h-full flex-col">
              <span className="font-mono text-sm text-amber">{s.n}</span>
              <h3 className="font-display mt-4 text-xl font-semibold">{s.title}</h3>
              <p className="mt-2.5 text-sm leading-relaxed text-muted-foreground">{s.body}</p>
              <div className="mt-6 h-1 w-8 origin-left scale-x-100 rounded-full bg-amber/30 transition-all duration-300 group-hover:w-14 group-hover:bg-amber" />
            </div>
          </Reveal>
        ))}
      </div>
    </section>
  );
}
