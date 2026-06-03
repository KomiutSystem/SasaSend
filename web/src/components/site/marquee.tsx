const CITIES = [
  "Nairobi",
  "Mombasa",
  "Kisumu",
  "Nakuru",
  "Eldoret",
  "Kampala",
  "Dar es Salaam",
  "Kigali",
  "Lagos",
  "Accra",
  "Addis Ababa",
  "Lusaka",
];

export function Marquee() {
  return (
    <section className="border-y border-border bg-white/60 py-6">
      <div className="mx-auto max-w-7xl px-5 md:px-8">
        <p className="mb-5 text-center text-xs uppercase tracking-[0.25em] text-muted-foreground">
          Built to move parcels anywhere in Africa — starting in Kenya
        </p>
      </div>
      <div className="marquee-mask flex overflow-hidden">
        <div className="animate-marquee flex shrink-0 items-center gap-10 pr-10">
          {[...CITIES, ...CITIES].map((c, i) => (
            <span
              key={i}
              className="font-display flex items-center gap-10 whitespace-nowrap text-2xl font-semibold text-foreground/25"
            >
              {c}
              <span className="size-1.5 rounded-full bg-amber/60" />
            </span>
          ))}
        </div>
      </div>
    </section>
  );
}
