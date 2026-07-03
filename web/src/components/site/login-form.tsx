"use client";

import { useState, type FormEvent } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Loader2, ShieldCheck } from "lucide-react";
import { Field, buttonClass, inputClass } from "./auth-shell";
import { clearAuth, login } from "@/lib/api";

/**
 * PLATFORM console sign-in — SasaSend staff only.
 *
 * Courier staff (tenant admins, branch managers, agents) sign in on their
 * company's own branded page (/<tenant>/login — e.g. /nicco/login), never
 * here. A tenant account that authenticates successfully is signed straight
 * back out and pointed to its own door.
 */
export function LoginForm() {
  const router = useRouter();
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    setLoading(true);
    setError(null);
    try {
      const data = await login(email, password);

      // Tenant accounts don't belong on the platform console.
      if (data.user.provider_id !== null) {
        clearAuth();
        setError(
          "This console is for SasaSend platform staff. Please sign in on your company's own login page.",
        );
        setLoading(false);
        return;
      }

      router.push("/console");
    } catch (err) {
      setError(err instanceof Error ? err.message : "Sign in failed");
      setLoading(false);
    }
  }

  return (
    <div>
      <span className="inline-flex items-center gap-2 rounded-full bg-[#E8F7EF] px-3 py-1 text-xs font-semibold text-[#204945]">
        <ShieldCheck className="size-3.5 text-[#3CBD96]" />
        Platform console
      </span>
      <h1 className="font-display mt-4 text-3xl font-extrabold tracking-tight text-[#204945] sm:text-[2.25rem]">
        Staff sign in
      </h1>
      <p className="mt-2 text-[15px] text-[#777E90]">
        For SasaSend platform staff only. Courier teams sign in on their own
        company page.
      </p>

      {error && (
        <div className="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
          {error}
        </div>
      )}

      <form onSubmit={onSubmit} className="mt-6 space-y-4">
        <Field label="Email">
          <input
            type="email"
            required
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="you@sasasend.app"
            autoComplete="email"
            className={inputClass}
          />
        </Field>

        <Field label="Password">
          <input
            type="password"
            required
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            placeholder="Your password"
            autoComplete="current-password"
            className={inputClass}
          />
        </Field>

        <div className="flex justify-end">
          <Link href="/forgot-password" className="text-sm font-medium text-[#3CBD96] hover:underline">
            Forgot password?
          </Link>
        </div>

        <button type="submit" disabled={loading} className={buttonClass}>
          {loading && <Loader2 className="size-4 animate-spin" />}
          {loading ? "Signing in…" : "Sign in"}
        </button>
      </form>
    </div>
  );
}
