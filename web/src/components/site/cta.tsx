import Image from "next/image";
import Link from "next/link";
import { ArrowRight } from "lucide-react";
import { Reveal } from "./reveal";
import { IMAGES } from "@/lib/images";

export function CTA() {
  return (
    <section id="cta" className="mx-auto max-w-7xl px-5 pb-20 md:px-8 md:pb-32">
      <Reveal>
        <div className="relative overflow-hidden rounded-[2rem] border border-border p-8 text-center sm:p-12 md:p-16">
          {/* image backdrop */}
          <Image
            src={IMAGES.cityRider}
            alt=""
            fill
            sizes="100vw"
            className="object-cover"
          />
          <div className="absolute inset-0 bg-ink/80" />
          <div className="absolute inset-0 bg-gradient-to-tr from-amber/40 via-transparent to-transparent" />
          <div className="absolute -right-16 -top-16 size-64 rounded-full bg-amber/30 blur-3xl" />

          <div className="relative">
            <h2 className="font-display mx-auto max-w-2xl text-balance text-4xl font-bold leading-tight tracking-tight text-cream sm:text-5xl">
              Put your delivery network on rails.
            </h2>
            <p className="mx-auto mt-4 max-w-xl text-base text-cream/80 sm:text-lg">
              Bring your agents, riders and routes. We&apos;ll have you creating tracked,
              SMS-notified deliveries the same day.
            </p>
            <div className="mt-9 flex flex-wrap items-center justify-center gap-3">
              <Link
                href="/register"
                className="group inline-flex items-center gap-2 rounded-full bg-amber px-7 py-3.5 font-semibold text-primary-foreground transition-transform hover:-translate-y-0.5"
              >
                Onboard your network
                <ArrowRight className="size-4 transition-transform group-hover:translate-x-0.5" />
              </Link>
              <Link
                href="/login"
                className="inline-flex items-center gap-2 rounded-full border border-cream/30 bg-white/10 px-7 py-3.5 font-medium text-cream backdrop-blur transition-colors hover:bg-white/20"
              >
                Sign in
              </Link>
            </div>
            <p className="mt-6 font-mono text-xs text-cream/60">
              No card required · Free 14-day trial · Set up in an afternoon
            </p>
          </div>
        </div>
      </Reveal>
    </section>
  );
}
