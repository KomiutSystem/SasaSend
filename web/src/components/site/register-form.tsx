"use client";

import { useState, type FormEvent } from "react";
import Link from "next/link";
import { CheckCircle2, Loader2 } from "lucide-react";
import { Field, buttonClass, inputClass } from "./auth-shell";

export function RegisterForm() {
  const [status, setStatus] = useState<"idle" | "loading" | "done">("idle");

  function onSubmit(e: FormEvent) {
    e.preventDefault();
    setStatus("loading");
    setTimeout(() => setStatus("done"), 1100);
  }

  if (status === "done") {
    return (
      <div className="text-center">
        <div className="mx-auto grid size-14 place-items-center rounded-2xl bg-[#E8F7EF] text-[#3CBD96]">
          <CheckCircle2 className="size-7" />
        </div>
        <h1 className="font-display mt-6 text-3xl font-extrabold tracking-tight text-[#204945]">
          You&apos;re all set
        </h1>
        <p className="mt-3 text-[15px] text-[#777E90]">
          Your account has been created. Sign in to start booking and tracking deliveries.
        </p>
        <Link
          href="/login"
          className="mt-7 inline-flex h-12 items-center justify-center rounded-lg bg-[#6FCF97] px-7 text-[15px] font-semibold text-white transition-colors hover:bg-[#5bbf86]"
        >
          Continue to sign in
        </Link>
      </div>
    );
  }

  return (
    <div>
      <h1 className="font-display text-3xl font-extrabold tracking-tight text-[#204945] sm:text-[2.25rem]">
        Create your account
      </h1>
      <p className="mt-2 text-[15px] text-[#777E90]">
        Start sending and tracking parcels in minutes.
      </p>

      <form onSubmit={onSubmit} className="mt-8 space-y-4">
        <Field label="Full name">
          <input required placeholder="Jane Wanjiru" autoComplete="name" className={inputClass} />
        </Field>

        <Field label="Email">
          <input type="email" required placeholder="you@company.co.ke" autoComplete="email" className={inputClass} />
        </Field>

        <Field label="Phone">
          <input type="tel" required placeholder="+254 7xx xxx xxx" autoComplete="tel" className={inputClass} />
        </Field>

        <Field label="Password">
          <input
            type="password"
            required
            minLength={8}
            placeholder="At least 8 characters"
            autoComplete="new-password"
            className={inputClass}
          />
        </Field>

        <button type="submit" disabled={status === "loading"} className={buttonClass}>
          {status === "loading" && <Loader2 className="size-4 animate-spin" />}
          {status === "loading" ? "Creating account…" : "Create account"}
        </button>

        <p className="text-center text-xs text-[#9aa0ad]">
          By continuing you agree to our Terms and Privacy Policy.
        </p>
      </form>

      <p className="mt-6 text-center text-sm text-[#777E90]">
        Already have an account?{" "}
        <Link href="/login" className="font-semibold text-[#3CBD96] hover:underline">
          Sign in
        </Link>
      </p>
    </div>
  );
}
