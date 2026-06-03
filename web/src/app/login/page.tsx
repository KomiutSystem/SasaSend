import type { Metadata } from "next";
import { AuthShell } from "@/components/site/auth-shell";
import { LoginForm } from "@/components/site/login-form";

export const metadata: Metadata = {
  title: "Sign in — SasaSend",
  description: "Sign in to your SasaSend account.",
};

export default function LoginPage() {
  return (
    <AuthShell>
      <LoginForm />
    </AuthShell>
  );
}
