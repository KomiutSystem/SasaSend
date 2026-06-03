"use client";

import Link from "next/link";
import { useState } from "react";
import { Menu, X } from "lucide-react";

const links = ["Home", "Tracking", "Shipping", "Locations", "Support"];

function Brand() {
  return (
    <Link href="/" className="flex items-center gap-2.5" aria-label="SasaSend home">
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img src="/figma/logo.svg" alt="SasaSend" className="h-9 w-auto" />
      <span className="font-display text-xl font-extrabold tracking-tight text-[#204945]">
        Sasa<span className="text-[#3CBD96]">Send</span>
      </span>
    </Link>
  );
}

export function SiteNav() {
  const [open, setOpen] = useState(false);

  return (
    <header className="relative z-50 bg-white">
      <div className="mx-auto flex h-20 max-w-[86rem] items-center justify-between gap-6 px-5 sm:px-8 lg:px-14 xl:px-20">
        <Brand />

        <nav className="hidden items-center gap-9 lg:flex">
          {links.map((l, i) => (
            <a
              key={l}
              href="#"
              className={`text-[15px] font-medium transition-colors hover:text-[#204945] ${
                i === 0 ? "text-[#204945]" : "text-[#777E90]"
              }`}
            >
              {l}
            </a>
          ))}
        </nav>

        <div className="hidden items-center gap-5 md:flex">
          <Link href="/login" className="text-[15px] font-medium text-[#204945] hover:opacity-70">
            Signin
          </Link>
          <Link
            href="/register"
            className="rounded-lg bg-[#6FCF97] px-5 py-2.5 text-[15px] font-semibold text-white transition-colors hover:bg-[#5bbf86]"
          >
            Register
          </Link>
        </div>

        <button
          className="grid size-10 place-items-center rounded-lg border border-[#E6E8EC] text-[#204945] md:hidden"
          onClick={() => setOpen((v) => !v)}
          aria-label="Toggle menu"
          aria-expanded={open}
        >
          {open ? <X className="size-5" /> : <Menu className="size-5" />}
        </button>
      </div>

      {open && (
        <div className="border-t border-[#E6E8EC] bg-white md:hidden">
          <div className="mx-auto max-w-7xl px-4 py-3">
            {links.map((l) => (
              <a
                key={l}
                href="#"
                onClick={() => setOpen(false)}
                className="block rounded-lg px-3 py-3 text-[15px] font-medium text-[#204945] hover:bg-[#F3F6F4]"
              >
                {l}
              </a>
            ))}
            <div className="mt-2 grid grid-cols-2 gap-2">
              <Link href="/login" onClick={() => setOpen(false)} className="rounded-lg border border-[#E6E8EC] px-4 py-3 text-center text-[15px] font-semibold text-[#204945]">
                Signin
              </Link>
              <Link href="/register" onClick={() => setOpen(false)} className="rounded-lg bg-[#6FCF97] px-4 py-3 text-center text-[15px] font-semibold text-white">
                Register
              </Link>
            </div>
          </div>
        </div>
      )}
    </header>
  );
}
