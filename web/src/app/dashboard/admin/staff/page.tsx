"use client";

import { useState } from "react";
import { Plus, UserX } from "lucide-react";
import {
  createStaff,
  deleteStaff,
  updateStaff,
  useApi,
  type ApiError,
  type Branch,
  type Staff,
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

const ROLES = [
  { value: "manager", label: "Branch manager" },
  { value: "agent", label: "Agent" },
  { value: "rider", label: "Rider" },
] as const;

const selectCls =
  "h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-[#6FCF97]";

export default function StaffPage() {
  const staffQuery = useApi<{ data: Staff[] }>("/api/staff");
  const branchQuery = useApi<{ data: Branch[] }>("/api/branches");

  const staff = staffQuery.data?.data ?? [];
  const branches = branchQuery.data?.data ?? [];

  const [showForm, setShowForm] = useState(false);
  const [form, setForm] = useState({
    name: "", email: "", phone: "", password: "", role: "manager", branch_id: "",
  });
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [busyId, setBusyId] = useState<number | null>(null);

  const set = (k: string) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
    setForm((f) => ({ ...f, [k]: e.target.value }));

  async function onHire(e: React.FormEvent) {
    e.preventDefault();
    setFormError(null);
    setSaving(true);
    try {
      await createStaff({
        name: form.name,
        email: form.email,
        phone: form.phone || undefined,
        password: form.password,
        role: form.role as "manager" | "agent" | "rider",
        branch_id: form.branch_id ? Number(form.branch_id) : undefined,
      });
      setForm({ name: "", email: "", phone: "", password: "", role: "manager", branch_id: "" });
      setShowForm(false);
      staffQuery.refetch();
    } catch (err) {
      const apiErr = err as ApiError;
      const first = apiErr.errors ? Object.values(apiErr.errors)[0]?.[0] : null;
      setFormError(first || apiErr.message);
    } finally {
      setSaving(false);
    }
  }

  async function onToggleSuspend(member: Staff) {
    const suspending = member.status !== "suspended";
    if (suspending && !confirm(`Suspend ${member.name}? They will be locked out immediately.`)) return;
    setBusyId(member.id);
    try {
      await updateStaff(member.id, { status: suspending ? "suspended" : "active" });
      staffQuery.refetch();
    } catch (err) {
      alert((err as Error).message);
    } finally {
      setBusyId(null);
    }
  }

  async function onDelete(member: Staff) {
    if (!confirm(`Remove ${member.name} permanently? This cannot be undone.`)) return;
    setBusyId(member.id);
    try {
      await deleteStaff(member.id);
      staffQuery.refetch();
    } catch (err) {
      alert((err as Error).message);
    } finally {
      setBusyId(null);
    }
  }

  return (
    <>
      <PageHeader
        title="Staff"
        subtitle="Hire, reassign and off-board branch managers, agents and riders."
        action={
          <Button onClick={() => setShowForm((v) => !v)} className="bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
            <Plus className="size-4" />
            Add staff
          </Button>
        }
      />

      {showForm && (
        <Card className="mb-6 gap-0 py-0 shadow-sm">
          <CardHeader className="border-b p-5">
            <CardTitle className="font-display text-lg font-bold">New staff member</CardTitle>
          </CardHeader>
          <CardContent className="p-5">
            <form onSubmit={onHire} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <div className="space-y-1.5">
                <Label htmlFor="st-name">Full name</Label>
                <Input id="st-name" required value={form.name} onChange={set("name")} placeholder="Wairungu Wairimu" />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="st-email">Email</Label>
                <Input id="st-email" type="email" required value={form.email} onChange={set("email")} placeholder="name@company.co.ke" />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="st-phone">Phone</Label>
                <Input id="st-phone" value={form.phone} onChange={set("phone")} placeholder="07XX XXX XXX" />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="st-role">Role</Label>
                <select id="st-role" className={selectCls} value={form.role} onChange={set("role")}>
                  {ROLES.map((r) => (
                    <option key={r.value} value={r.value}>{r.label}</option>
                  ))}
                </select>
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="st-branch">Branch {form.role === "manager" ? "(required)" : "(optional)"}</Label>
                <select
                  id="st-branch"
                  className={selectCls}
                  value={form.branch_id}
                  onChange={set("branch_id")}
                  required={form.role === "manager"}
                >
                  <option value="">— No branch —</option>
                  {branches.map((b) => (
                    <option key={b.id} value={b.id}>{b.name}</option>
                  ))}
                </select>
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="st-pass">Temporary password</Label>
                <Input id="st-pass" type="text" required minLength={8} value={form.password} onChange={set("password")} placeholder="Min 8 characters" />
              </div>

              {formError && (
                <div className="sm:col-span-2 lg:col-span-3">
                  <ErrorBox message={formError} />
                </div>
              )}

              <div className="flex items-end gap-2 sm:col-span-2 lg:col-span-3">
                <Button type="submit" disabled={saving} className="bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
                  {saving ? "Saving…" : "Hire"}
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
          <CardTitle className="font-display text-lg font-bold">Roster</CardTitle>
        </CardHeader>
        <CardContent className="p-0">
          {staffQuery.loading ? (
            <TableSkeleton />
          ) : staffQuery.error ? (
            <ErrorBox message={staffQuery.error} />
          ) : !staff.length ? (
            <p className="px-6 py-12 text-center text-sm text-muted-foreground">
              No staff yet. Add your first branch manager to get going.
            </p>
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="pl-6">Name</TableHead>
                  <TableHead className="hidden md:table-cell">Contact</TableHead>
                  <TableHead>Role</TableHead>
                  <TableHead className="hidden sm:table-cell">Branch</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead className="pr-6 text-right">Actions</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {staff.map((m) => {
                  const isAdmin = m.roles?.includes("provider-admin");
                  return (
                    <TableRow key={m.id}>
                      <TableCell className="pl-6">
                        <div className="font-medium text-foreground">{m.name}</div>
                        <div className="text-xs text-muted-foreground md:hidden">{m.email}</div>
                      </TableCell>
                      <TableCell className="hidden md:table-cell">
                        <div className="text-sm">{m.email}</div>
                        {m.phone && <div className="text-xs text-muted-foreground">{m.phone}</div>}
                      </TableCell>
                      <TableCell className="capitalize">{m.roles?.[0]?.replace("provider-admin", "admin") || "—"}</TableCell>
                      <TableCell className="hidden sm:table-cell">{m.branch?.name || "—"}</TableCell>
                      <TableCell>
                        <StatusBadge
                          state={m.status === "active" ? "active" : "cancelled"}
                          label={m.status === "suspended" ? "Suspended" : "Active"}
                        />
                      </TableCell>
                      <TableCell className="pr-6 text-right">
                        {isAdmin ? (
                          <span className="text-xs text-muted-foreground">—</span>
                        ) : (
                          <div className="flex justify-end gap-2">
                            <Button
                              size="sm"
                              variant="outline"
                              disabled={busyId === m.id}
                              onClick={() => onToggleSuspend(m)}
                            >
                              {m.status === "suspended" ? "Reactivate" : "Suspend"}
                            </Button>
                            <Button
                              size="sm"
                              variant="ghost"
                              disabled={busyId === m.id}
                              onClick={() => onDelete(m)}
                              className="text-red-600 hover:bg-red-50 hover:text-red-700"
                            >
                              <UserX className="size-4" />
                            </Button>
                          </div>
                        )}
                      </TableCell>
                    </TableRow>
                  );
                })}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>
    </>
  );
}
