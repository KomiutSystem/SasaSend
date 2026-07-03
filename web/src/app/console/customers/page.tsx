"use client";

import { useEffect, useState } from "react";
import { ExternalLink, Plus } from "lucide-react";
import {
  createCustomer,
  getPlans,
  updateCustomer,
  useApi,
  type AdminProvider,
  type ApiError,
  type Plan,
} from "@/lib/api";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { ErrorBox, PageHeader, StatusBadge, TableSkeleton } from "@/components/dashboard/ui";

const selectCls =
  "h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-[#6FCF97]";

const EMPTY_FORM = {
  display_name: "",
  name: "",
  subdomain: "",
  support_phone: "",
  plan_id: "",
  admin_name: "",
  admin_email: "",
  admin_password: "",
};

export default function CustomersPage() {
  const { data, loading, error, refetch } = useApi<{ data: AdminProvider[] }>("/api/admin/providers");
  const customers = data?.data ?? [];

  const [plans, setPlans] = useState<Plan[]>([]);
  useEffect(() => {
    getPlans().then(setPlans).catch(() => {});
  }, []);

  const [showForm, setShowForm] = useState(false);
  const [form, setForm] = useState(EMPTY_FORM);
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [created, setCreated] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);

  const set = (k: keyof typeof EMPTY_FORM) =>
    (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
      setForm((f) => ({ ...f, [k]: e.target.value }));

  function firstError(err: unknown): string {
    const apiErr = err as ApiError;
    const first = apiErr.errors ? Object.values(apiErr.errors)[0]?.[0] : null;
    return first || apiErr.message;
  }

  async function onCreate(e: React.FormEvent) {
    e.preventDefault();
    setFormError(null);
    setSaving(true);
    try {
      await createCustomer({
        name: form.name || form.display_name,
        display_name: form.display_name,
        subdomain: form.subdomain,
        country: "KE",
        currency: "KES",
        subscription_plan_id: form.plan_id ? Number(form.plan_id) : undefined,
        support_phone: form.support_phone || undefined,
        admin_name: form.admin_name,
        admin_email: form.admin_email,
        admin_password: form.admin_password,
      });
      setCreated(
        `${form.display_name} is live. Their admin (${form.admin_email}) signs in at /${form.subdomain}/login — share the credentials securely.`,
      );
      setForm(EMPTY_FORM);
      setShowForm(false);
      refetch();
    } catch (err) {
      setFormError(firstError(err));
    } finally {
      setSaving(false);
    }
  }

  async function onToggleStatus(c: AdminProvider) {
    const suspending = c.status !== "suspended";
    if (
      suspending &&
      !confirm(`Suspend ${c.display_name || c.name}? Their whole team keeps data but the account is marked suspended.`)
    )
      return;
    setBusyId(c.id);
    try {
      await updateCustomer(c.id, { status: suspending ? "suspended" : "active" });
      refetch();
    } catch (err) {
      alert(firstError(err));
    } finally {
      setBusyId(null);
    }
  }

  return (
    <>
      <PageHeader
        title="Customers"
        subtitle="Courier companies on the platform. Customers never self-register — you create them here."
        action={
          <Button onClick={() => setShowForm((v) => !v)} className="bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
            <Plus className="size-4" />
            New customer
          </Button>
        }
      />

      {created && (
        <div className="mb-6 rounded-xl border border-[#bfe8d2] bg-[#E8F7EF] px-4 py-3 text-sm text-[#204945]">
          {created}
        </div>
      )}

      {showForm && (
        <Card className="mb-6 gap-0 py-0 shadow-sm">
          <CardHeader className="border-b p-5">
            <CardTitle className="font-display text-lg font-bold">Onboard a customer</CardTitle>
          </CardHeader>
          <CardContent className="p-5">
            <form onSubmit={onCreate} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <div className="space-y-1.5">
                <Label htmlFor="c-brand">Brand name</Label>
                <Input id="c-brand" required value={form.display_name} onChange={set("display_name")} placeholder="Nicco Movers" />
                <p className="text-xs text-muted-foreground">Shown to their customers — including on SMS.</p>
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="c-legal">Legal name (optional)</Label>
                <Input id="c-legal" value={form.name} onChange={set("name")} placeholder="Nicco Movers Ltd" />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="c-sub">Subdomain</Label>
                <Input
                  id="c-sub"
                  required
                  minLength={3}
                  pattern="[a-z0-9]+(-[a-z0-9]+)*"
                  value={form.subdomain}
                  onChange={set("subdomain")}
                  placeholder="nicco"
                />
                <p className="text-xs text-muted-foreground">
                  Their login: /{form.subdomain || "…"}/login · later {form.subdomain || "…"}.sasasend.app
                </p>
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="c-plan">Plan</Label>
                <select id="c-plan" className={selectCls} value={form.plan_id} onChange={set("plan_id")}>
                  <option value="">— No plan yet —</option>
                  {plans.map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.name} — KES {Math.round(p.monthly_price / 100).toLocaleString()}/mo
                    </option>
                  ))}
                </select>
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="c-phone">Support phone (optional)</Label>
                <Input id="c-phone" value={form.support_phone} onChange={set("support_phone")} placeholder="+254 7XX XXX XXX" />
              </div>
              <div className="hidden lg:block" />

              <div className="space-y-1.5">
                <Label htmlFor="c-aname">Their admin — name</Label>
                <Input id="c-aname" required value={form.admin_name} onChange={set("admin_name")} placeholder="Jane Wanjiru" />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="c-aemail">Their admin — email</Label>
                <Input id="c-aemail" type="email" required value={form.admin_email} onChange={set("admin_email")} placeholder="admin@company.co.ke" />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="c-apass">Their admin — temporary password</Label>
                <Input id="c-apass" type="text" required minLength={8} value={form.admin_password} onChange={set("admin_password")} placeholder="Min 8 characters" />
              </div>

              {formError && (
                <div className="sm:col-span-2 lg:col-span-3">
                  <ErrorBox message={formError} />
                </div>
              )}

              <div className="flex items-end gap-2 sm:col-span-2 lg:col-span-3">
                <Button type="submit" disabled={saving} className="bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
                  {saving ? "Creating…" : "Create customer"}
                </Button>
                <Button type="button" variant="ghost" onClick={() => setShowForm(false)}>
                  Cancel
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>
      )}

      <Card className="gap-0 overflow-hidden py-0 shadow-sm">
        <CardHeader className="border-b p-5">
          <CardTitle className="font-display text-lg font-bold">All customers</CardTitle>
        </CardHeader>
        <CardContent className="p-0">
          {loading ? (
            <TableSkeleton />
          ) : error ? (
            <ErrorBox message={error} />
          ) : !customers.length ? (
            <p className="px-6 py-12 text-center text-sm text-muted-foreground">
              No customers yet — onboard the first one.
            </p>
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="pl-6">Customer</TableHead>
                  <TableHead className="hidden md:table-cell">Login</TableHead>
                  <TableHead className="hidden lg:table-cell">Plan</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead className="pr-6 text-right">Actions</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {customers.map((c) => (
                  <TableRow key={c.id}>
                    <TableCell className="pl-6">
                      <div className="font-medium text-foreground">{c.display_name || c.name}</div>
                      <div className="text-xs text-muted-foreground">{c.name}</div>
                    </TableCell>
                    <TableCell className="hidden md:table-cell">
                      {c.subdomain ? (
                        <a
                          href={`/${c.subdomain}/login`}
                          target="_blank"
                          className="inline-flex items-center gap-1 font-mono text-[13px] text-[#3CBD96] hover:underline"
                        >
                          /{c.subdomain}/login
                          <ExternalLink className="size-3" />
                        </a>
                      ) : (
                        <span className="text-xs text-muted-foreground">—</span>
                      )}
                    </TableCell>
                    <TableCell className="hidden text-sm lg:table-cell">
                      {c.subscription_plan?.name || "—"}
                    </TableCell>
                    <TableCell>
                      <StatusBadge state={c.status} label={c.status.replace("_", " ")} />
                    </TableCell>
                    <TableCell className="pr-6 text-right">
                      <Button
                        size="sm"
                        variant="outline"
                        disabled={busyId === c.id}
                        onClick={() => onToggleStatus(c)}
                        className={c.status === "suspended" ? "" : "text-red-600 hover:bg-red-50 hover:text-red-700"}
                      >
                        {c.status === "suspended" ? "Reactivate" : "Suspend"}
                      </Button>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>
    </>
  );
}
