import type { Metadata } from "next";
import { AuthShell } from "@/components/site/auth-shell";
import { RegisterForm } from "@/components/site/register-form";

export const metadata: Metadata = {
  title: "Create account — SasaSend",
  description: "Create your SasaSend account and start sending parcels.",
};

export default function RegisterPage() {
  return (
    <AuthShell>
      <RegisterForm />
    </AuthShell>
  );
}
