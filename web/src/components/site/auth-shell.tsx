import Link from "next/link";
import { ArrowLeft } from "lucide-react";

function Brand() {
  return (
    <span className="flex items-center gap-2.5">
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img src="/figma/logo.svg" alt="SasaSend" className="h-9 w-auto" />
      <span className="font-display text-xl font-extrabold tracking-tight text-[#204945]">
        Sasa<span className="text-[#3CBD96]">Send</span>
      </span>
    </span>
  );
}

export function AuthShell({ children }: { children: React.ReactNode }) {
  return (
    <div className="grid min-h-screen bg-white lg:h-screen lg:grid-cols-2 lg:overflow-hidden">
      {/* Brand panel */}
      <div className="relative hidden overflow-hidden bg-[#E8F7EF] lg:block">
        <div aria-hidden className="absolute -right-24 -top-28 size-80 rounded-full bg-[#D4F2DF]" />
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img
          src="/figma/gps-map.svg"
          alt=""
          aria-hidden
          className="pointer-events-none absolute bottom-0 right-[-10%] w-[90%] select-none opacity-70"
        />
        <div className="relative flex h-full flex-col p-10">
          <Link href="/" className="w-fit">
            <Brand />
          </Link>
          <div className="mt-auto">
            <h2 className="font-display max-w-md text-3xl font-extrabold leading-[1.1] tracking-tight text-[#204945] xl:text-[2.25rem]">
              Largest and reliable courier service in your city.
            </h2>
            <p className="mt-3 max-w-sm text-[15px] leading-relaxed text-[#4f6b62]">
              Book, track and deliver parcels across town and upcountry — all in one place.
            </p>
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img
              src="/figma/hero-cyclist.svg"
              alt="Courier riding a bicycle"
              className="relative mt-5 h-auto w-full max-w-[420px] object-contain lg:max-h-[40vh]"
            />
          </div>
        </div>
      </div>

      {/* Form panel */}
      <div className="flex flex-col lg:h-screen">
        <div className="flex items-center justify-between p-6">
          <Link
            href="/"
            className="inline-flex items-center gap-2 text-sm font-medium text-[#777E90] transition-colors hover:text-[#204945]"
          >
            <ArrowLeft className="size-4" />
            Back home
          </Link>
          <span className="lg:hidden">
            <Brand />
          </span>
        </div>
        <div className="flex flex-1 items-center justify-center px-6 pb-10 lg:px-10">
          <div className="w-full max-w-md">{children}</div>
        </div>
      </div>
    </div>
  );
}

// Shared field styles for the SasaSend auth forms.
export const inputClass =
  "h-12 w-full rounded-lg border border-[#E6E8EC] bg-white px-4 text-[15px] text-[#204945] outline-none transition-colors placeholder:text-[#9aa0ad] focus:border-[#6FCF97]";

export const buttonClass =
  "inline-flex h-12 w-full items-center justify-center gap-2 rounded-lg bg-[#6FCF97] text-[15px] font-semibold text-white transition-colors hover:bg-[#5bbf86] disabled:opacity-70";

export function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <label className="block">
      <span className="mb-1.5 block text-sm font-medium text-[#204945]">{label}</span>
      {children}
    </label>
  );
}
