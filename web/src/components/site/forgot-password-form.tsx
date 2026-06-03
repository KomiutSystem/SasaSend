"use client";

import { useState, type FormEvent } from "react";
import Link from "next/link";
import { ArrowLeft, Loader2, MailCheck } from "lucide-react";
import { Field, buttonClass, inputClass } from "./auth-shell";

export function ForgotPasswordForm() {
  const [status, setStatus] = useState<"idle" | "loading" | "sent">("idle");

  function onSubmit(e: FormEvent) {
    e.preventDefault();
    setStatus("loading");
    setTimeout(() => setStatus("sent"), 1100);
  }

  if (status === "sent") {
    return (
      <div className="text-center">
        <div className="mx-auto grid size-14 place-items-center rounded-2xl bg-[#E8F7EF] text-[#3CBD96]">
          <MailCheck className="size-7" />
        </div>
        <h1 className="font-display mt-6 text-3xl font-extrabold tracking-tight text-[#204945]">
          Check your email
        </h1>
        <p className="mt-3 text-[15px] text-[#777E90]">
          If an account exists for that address, we&apos;ve sent a link to reset your password.
        </p>
        <Link
          href="/login"
          className="mt-7 inline-flex items-center gap-2 text-sm font-semibold text-[#3CBD96] hover:underline"
        >
          <ArrowLeft className="size-4" />
          Back to sign in
        </Link>
      </div>
    );
  }

  return (
    <div>
      <h1 className="font-display text-3xl font-extrabold tracking-tight text-[#204945] sm:text-[2.25rem]">
        Forgot password?
      </h1>
      <p className="mt-2 text-[15px] text-[#777E90]">
        Enter your email and we&apos;ll send you a link to reset it.
      </p>

      <form onSubmit={onSubmit} className="mt-8 space-y-4">
        <Field label="Email">
          <input type="email" required placeholder="you@company.co.ke" autoComplete="email" className={inputClass} />
        </Field>

        <button type="submit" disabled={status === "loading"} className={buttonClass}>
          {status === "loading" && <Loader2 className="size-4 animate-spin" />}
          {status === "loading" ? "Sending link…" : "Send reset link"}
        </button>
      </form>

      <p className="mt-8 text-center text-sm text-[#777E90]">
        Remember it?{" "}
        <Link href="/login" className="font-semibold text-[#3CBD96] hover:underline">
          Back to sign in
        </Link>
      </p>
    </div>
  );
}
