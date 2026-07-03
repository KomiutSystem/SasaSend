"use client";

import { useEffect, useState } from "react";

const BASE = process.env.NEXT_PUBLIC_API_URL || "http://127.0.0.1:8000";

const TOKEN_KEY = "fb_token";
const USER_KEY = "fb_user";
const TENANT_KEY = "fb_tenant";

/** The signed-in tenant's brand — cached so the app knows whose platform it is wearing. */
export type TenantBrand = {
  subdomain: string | null;
  display_name: string;
  logo_url: string | null;
  brand_color: string | null;
  theme?: {
    font?: string;
    radius?: string;
    wordmark?: string;
    colors?: Record<string, string>;
  } | null;
};

export type User = {
  id: number;
  name?: string;
  email: string;
  phone?: string | null;
  provider_id: number | null;
  branch_id?: number | null;
  branch?: { id: number; name: string; code: string } | null;
  status?: string;
  provider?: (TenantBrand & { id: number }) | null;
  roles?: string[];
};

export function hasRole(user: User | null, role: string): boolean {
  return !!user?.roles?.includes(role);
}

export function getTenant(): TenantBrand | null {
  if (typeof window === "undefined") return null;
  const raw = localStorage.getItem(TENANT_KEY);
  return raw ? (JSON.parse(raw) as TenantBrand) : null;
}
export function setTenant(t: TenantBrand) {
  localStorage.setItem(TENANT_KEY, JSON.stringify(t));
}

/** Where this browser's user signs in: their own branded door, or the platform console. */
export function loginPath(): string {
  const sub = getTenant()?.subdomain;
  return sub ? `/${sub}/login` : "/login";
}

export function getToken(): string | null {
  if (typeof window === "undefined") return null;
  return localStorage.getItem(TOKEN_KEY);
}
export function setToken(t: string) {
  localStorage.setItem(TOKEN_KEY, t);
}
export function getUser(): User | null {
  if (typeof window === "undefined") return null;
  const raw = localStorage.getItem(USER_KEY);
  return raw ? (JSON.parse(raw) as User) : null;
}
export function setUser(u: User) {
  localStorage.setItem(USER_KEY, JSON.stringify(u));
}
export function clearAuth() {
  localStorage.removeItem(TOKEN_KEY);
  localStorage.removeItem(USER_KEY);
}

export class ApiError extends Error {
  status: number;
  errors?: Record<string, string[]>;
  constructor(message: string, status: number, errors?: Record<string, string[]>) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

/** Core fetch wrapper. Attaches the bearer token; on an expired session (401 with a
 *  token present) it clears auth and bounces to /login. */
export async function api<T = unknown>(path: string, options: RequestInit = {}): Promise<T> {
  const token = getToken();
  const res = await fetch(`${BASE}${path}`, {
    ...options,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(options.headers || {}),
    },
  });

  const data = await res.json().catch(() => null);

  if (!res.ok) {
    if (res.status === 401 && token) {
      // Expired/revoked session: back to the door this user came in through
      // (the tenant brand cache survives clearAuth for exactly this reason).
      clearAuth();
      if (typeof window !== "undefined") window.location.href = loginPath();
    }
    throw new ApiError(
      (data && data.message) || `Request failed (${res.status})`,
      res.status,
      data && data.errors,
    );
  }
  return data as T;
}

export async function login(email: string, password: string) {
  const data = await api<{ token: string; user: User }>("/api/auth/login", {
    method: "POST",
    body: JSON.stringify({ email, password }),
  });
  setToken(data.token);
  setUser(data.user);
  return data;
}

export async function logout() {
  try {
    await api("/api/auth/logout", { method: "POST" });
  } catch {
    /* ignore */
  }
  clearAuth();
}

/**
 * Revalidate the session against the server and refresh the caches:
 * who is signed in (roles, branch) and whose brand the app should wear.
 * Call on app-shell mount — a revoked token 401s here and bounces the
 * user back to their own login page.
 */
export async function refreshMe(): Promise<User> {
  const d = await api<{ data: User }>("/api/me");
  const u = d.data;
  setUser(u);
  if (u.provider) {
    setTenant({
      subdomain: u.provider.subdomain,
      display_name: u.provider.display_name,
      logo_url: u.provider.logo_url,
      brand_color: u.provider.brand_color,
      theme: u.provider.theme,
    });
  }
  return u;
}

export type Plan = {
  id: number;
  name: string;
  monthly_price: number; // integer minor units
  currency: string;
  parcel_quota: number;
  overage_unit_price: number;
  trial_days: number;
};

/** Public subscription plans (no auth) — used by the console onboarding form. */
export async function getPlans(): Promise<Plan[]> {
  const d = await api<{ data: Plan[] }>("/api/plans");
  return d.data;
}

// ─────────────────────────────────────────────────────── tenant branding ──

export type TenantConfig = {
  display_name: string;
  logo_url: string | null;
  brand_color: string | null;
  theme?: {
    font?: string;
    radius?: string;
    wordmark?: string;
    colors?: Record<string, string>;
  } | null;
  country?: string;
  currency?: string;
  support_phone?: string | null;
  subdomain: string;
};

/**
 * Public tenant branding (no auth). In production the API resolves the tenant
 * from the Host header; the ?tenant= query is a local-dev fallback only.
 */
export async function getTenantConfig(slug: string): Promise<TenantConfig> {
  const d = await api<{ data: TenantConfig }>(
    `/api/tenant/config?tenant=${encodeURIComponent(slug)}`,
  );
  return d.data;
}

// ─────────────────────────────────────────────── branches / tills / staff ──

export type Branch = {
  id: number;
  name: string;
  code: string;
  status: string;
  tills?: Till[];
  tills_count?: number;
  staff_count?: number;
};

export type Till = {
  id: number;
  branch_id: number;
  branch?: { id: number; name: string; code: string };
  name: string;
  till_number: string;
  status: string;
};

export type TillPayment = {
  id: number;
  till_id: number | null;
  branch_id: number | null;
  till?: { id: number; name: string; till_number: string } | null;
  branch?: { id: number; name: string } | null;
  trans_id: string;
  business_short_code?: string;
  amount: number; // integer minor units
  msisdn?: string | null;
  payer_name?: string | null;
  bill_ref?: string | null;
  paid_at?: string | null;
};

export type Staff = User & { created_at?: string };

export type AdminSummary = {
  revenue: {
    total_amount: number;
    today_amount: number;
    payments_count: number;
    payments_today: number;
  };
  parcels: { total: number; today: number; by_state: Record<string, number> };
  branches: Array<{
    id: number;
    name: string;
    code: string;
    status: string;
    tills_count: number;
    staff_count: number;
    revenue_total: number;
    revenue_today: number;
    payments_count: number;
  }>;
  staff: { managers: number; agents: number; riders: number; total: number };
};

/** Format integer minor units as whole KES (e.g. 25000 -> "KES 250"). */
export function fmtKes(minor: number): string {
  return `KES ${Math.round(minor / 100).toLocaleString()}`;
}

export async function createBranch(payload: { name: string; code: string }) {
  return api<{ data: Branch }>("/api/branches", { method: "POST", body: JSON.stringify(payload) });
}

export async function updateBranch(id: number, payload: Partial<Pick<Branch, "name" | "code" | "status">>) {
  return api<{ data: Branch }>(`/api/branches/${id}`, { method: "PATCH", body: JSON.stringify(payload) });
}

export async function createTill(payload: { name: string; till_number: string; branch_id?: number }) {
  return api<{ data: Till }>("/api/tills", { method: "POST", body: JSON.stringify(payload) });
}

export async function updateTill(id: number, payload: Partial<Pick<Till, "name" | "till_number" | "status">>) {
  return api<{ data: Till }>(`/api/tills/${id}`, { method: "PATCH", body: JSON.stringify(payload) });
}

export async function deleteTill(id: number) {
  return api(`/api/tills/${id}`, { method: "DELETE" });
}

export type StaffPayload = {
  name: string;
  email: string;
  phone?: string;
  password: string;
  role: "manager" | "agent" | "rider";
  branch_id?: number | null;
};

export async function createStaff(payload: StaffPayload) {
  return api<{ data: Staff }>("/api/staff", { method: "POST", body: JSON.stringify(payload) });
}

export async function updateStaff(
  id: number,
  payload: Partial<StaffPayload> & { status?: "active" | "suspended" },
) {
  return api<{ data: Staff }>(`/api/staff/${id}`, { method: "PATCH", body: JSON.stringify(payload) });
}

export async function deleteStaff(id: number) {
  return api(`/api/staff/${id}`, { method: "DELETE" });
}

// ─────────────────────────────────────────────────── parcel payments ──

/** Send an M-Pesa STK prompt for the parcel's delivery fee. */
export async function payParcelStk(code: string, payload?: { phone?: string; till_id?: number }) {
  return api<{ message: string; payment_status: string }>(`/api/parcels/${code}/pay/stk`, {
    method: "POST",
    body: JSON.stringify(payload ?? {}),
  });
}

/** Record an out-of-band settlement: a till (Buy Goods) payment or cash. */
export async function recordParcelPayment(
  code: string,
  payload: { method: "till" | "cash"; ref?: string },
) {
  return api<{ message: string; payment_status: string }>(`/api/parcels/${code}/pay/record`, {
    method: "POST",
    body: JSON.stringify(payload),
  });
}

// ───────────────────────────────────────────────────────── pickup points ──

export type PickupPoint = {
  id: number;
  name: string;
  country?: string;
  region?: string | null;
  town?: string | null;
  county?: string | null;
  address?: string | null;
  lat?: number | null;
  lng?: number | null;
  contact_phone?: string | null;
  operating_hours?: string | null;
  status?: string;
};

export type PickupPointInput = {
  name: string;
  country?: string;
  region?: string;
  town: string;
  address: string;
  contact_phone?: string;
  operating_hours?: string;
  status?: string;
};

export async function createPickupPoint(payload: PickupPointInput) {
  return api<{ data: PickupPoint }>("/api/pickup-points", {
    method: "POST",
    body: JSON.stringify(payload),
  });
}

export async function updatePickupPoint(id: number, payload: Partial<PickupPointInput>) {
  return api<{ data: PickupPoint }>(`/api/pickup-points/${id}`, {
    method: "PATCH",
    body: JSON.stringify(payload),
  });
}

export async function deletePickupPoint(id: number) {
  return api(`/api/pickup-points/${id}`, { method: "DELETE" });
}

// ──────────────────────────────────────────── platform console (staff) ──────

export type AdminProvider = {
  id: number;
  name: string;
  slug: string;
  display_name: string | null;
  subdomain: string | null;
  support_phone: string | null;
  country: string;
  currency: string;
  status: string;
  subscription_plan_id: number | null;
  subscription_plan?: Plan | null;
  created_at?: string;
};

export type PlatformOverview = {
  customers: { total: number; by_status: Record<string, number>; new_this_month: number };
  parcels: { total: number; today: number };
  transactions: {
    total_amount: number;
    today_amount: number;
    count: number;
    today_count: number;
    unmatched_count: number;
  };
  sms: { sent_today: number; failed_today: number; total_sent: number };
  alerts: {
    unmatched_payments: number;
    failed_sms_today: number;
  };
};

export type AdminTransaction = TillPayment & {
  provider?: { id: number; name: string } | null;
};

export type CreateCustomerPayload = {
  name: string; // legal name
  display_name?: string; // brand name (shown to their customers, incl. SMS)
  subdomain: string;
  country: string;
  currency: string;
  subscription_plan_id?: number | null;
  support_phone?: string;
  admin_name: string;
  admin_email: string;
  admin_password: string;
};

/** Manual customer onboarding — customers never self-register. */
export async function createCustomer(payload: CreateCustomerPayload) {
  return api<{ data: AdminProvider; meta: { admin_user_id: number } }>(
    "/api/admin/providers",
    { method: "POST", body: JSON.stringify(payload) },
  );
}

export async function updateCustomer(id: number, payload: Partial<{ status: string; display_name: string; support_phone: string }>) {
  return api<{ data: AdminProvider }>(`/api/admin/providers/${id}`, {
    method: "PUT",
    body: JSON.stringify(payload),
  });
}

/** Small data-fetching hook for client dashboard pages. */
export function useApi<T = unknown>(path: string | null) {
  const [data, setData] = useState<T | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [version, setVersion] = useState(0);

  useEffect(() => {
    if (!path) return;
    setLoading(true);
    setError(null);
    api<T>(path)
      .then((d) => setData(d))
      .catch((e) => setError(e.message))
      .finally(() => setLoading(false));
  }, [path, version]);

  const refetch = () => setVersion((v) => v + 1);

  return { data, loading, error, refetch };
}
