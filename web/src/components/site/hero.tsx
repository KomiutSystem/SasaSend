import { Sparkle } from "lucide-react";

export function Hero() {
  return (
    <section
      id="top"
      className="relative flex items-center overflow-hidden bg-white lg:min-h-[calc(100svh-5rem)]"
    >
      {/* soft mint blob, top-left */}
      <div
        aria-hidden
        className="pointer-events-none absolute -left-24 -top-28 size-72 rounded-full bg-[#E8F7EF]"
      />

      <div className="relative mx-auto grid w-full max-w-[86rem] items-center gap-6 px-5 py-10 sm:px-8 lg:grid-cols-[1.02fr_0.98fr] lg:px-14 lg:py-6 xl:px-20">
        {/* Left — copy */}
        <div className="relative z-10 order-2 lg:order-1">
          <Sparkle className="absolute -top-7 left-0 size-6 fill-[#FFC27A] text-[#FFC27A]" />

          <h1 className="font-display text-[2rem] font-extrabold leading-[1.08] tracking-tight text-[#204945] sm:text-[2.4rem] lg:text-[2.6rem] xl:text-[2.8rem]">
            Largest and reliable
            <br className="hidden sm:inline" /> courier service
          </h1>

          {/* "in your city" — mint box with green corner ticks */}
          <div className="relative mt-5 inline-block">
            <div className="rounded-md border border-[#6FCF97] bg-[#E8F7EF] px-6 py-2.5">
              <span className="font-display text-xl font-extrabold text-[#204945] sm:text-2xl lg:text-[1.7rem]">
                in your city
              </span>
            </div>
            <Corner className="-left-1.5 -top-1.5" />
            <Corner className="-right-1.5 -top-1.5" />
            <Corner className="-bottom-1.5 -left-1.5" />
            <Corner className="-bottom-1.5 -right-1.5" />
          </div>

          <p className="mt-6 max-w-sm text-[15px] leading-relaxed text-[#777E90]">
            From across town to upcountry, we move your parcels quickly and safely — book in
            minutes and track every delivery in real time.
          </p>

          {/* Tracking field */}
          <div className="mt-7 flex max-w-md items-center gap-2 rounded-xl bg-[#EAF6EF] p-2">
            <input
              type="text"
              placeholder="Enter Tracking Number"
              aria-label="Tracking number"
              className="h-11 min-w-0 flex-1 bg-transparent px-4 text-[15px] text-[#204945] outline-none placeholder:text-[#9aa0ad]"
            />
            <button className="h-11 shrink-0 rounded-lg bg-[#6FCF97] px-6 text-[15px] font-semibold text-white transition-colors hover:bg-[#5bbf86] sm:px-7">
              Check
            </button>
          </div>
        </div>

        {/* Right — cyclist over the dotted map */}
        <div className="relative order-1 flex items-center justify-center lg:order-2">
          {/* dotted map: enlarged and stretched left so it reaches across the hero */}
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src="/figma/gps-map.svg"
            alt=""
            aria-hidden
            className="pointer-events-none absolute -top-[22%] left-[-6%] w-[108%] max-w-none select-none lg:-top-[20%] lg:left-[-22%] lg:w-[130%]"
          />
          <Sparkle
            className="absolute bottom-12 left-2 z-10 size-8 text-[#204945]"
            strokeWidth={1.5}
            fill="none"
          />
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src="/figma/hero-cyclist.svg"
            alt="Courier riding a bicycle with a delivery box"
            className="relative z-10 h-auto w-full max-w-[440px] sm:max-w-[520px] lg:w-auto lg:max-h-[72svh] lg:max-w-[640px] xl:max-w-[720px]"
          />
        </div>
      </div>
    </section>
  );
}

function Corner({ className }: { className?: string }) {
  return <span className={`absolute size-3 rounded-[3px] bg-[#6FCF97] ${className}`} />;
}
