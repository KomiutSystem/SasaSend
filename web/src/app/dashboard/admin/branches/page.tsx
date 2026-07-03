"use client";

import { useState } from "react";
import { Landmark, Plus } from "lucide-react";
import {
  createBranch,
  createTill,
  deleteTill,
  updateBranch,
  useApi,
  type ApiError,
  type Branch,
} from "@/lib/api";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { ErrorBox, PageHeader, StatusBadge, TableSkeleton } from "@/components/dashboard/ui";

export default function BranchesPage() {
  const { data, loading, error, refetch } = useApi<{ data: Branch[] }>("/api/branches");
  const branches = data?.data ?? [];

  const [showForm, setShowForm] = useState(false);
  const [form, setForm] = useState({ name: "", code: "" });
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  // Per-branch "add till" mini-forms.
  const [tillFormFor, setTillFormFor] = useState<number | null>(null);
  const [tillForm, setTillForm] = useState({ name: "", till_number: "" });
  const [tillError, setTillError] = useState<string | null>(null);

  function firstError(err: unknown): string {
    const apiErr = err as ApiError;
    const first = apiErr.errors ? Object.values(apiErr.errors)[0]?.[0] : null;
    return first || apiErr.message;
  }

  async function onCreateBranch(e: React.FormEvent) {
    e.preventDefault();
    setFormError(null);
    setSaving(true);
    try {
      await createBranch({
        name: form.name,
        // Default the code from the name: "Githurai 45" -> "GITHURAI45".
        code: form.code || form.name.replace(/[^a-zA-Z0-9]/g, "").toUpperCase().slice(0, 20),
      });
      setForm({ name: "", code: "" });
      setShowForm(false);
      refetch();
    } catch (err) {
      setFormError(firstError(err));
    } finally {
      setSaving(false);
    }
  }

  async function onToggleBranch(branch: Branch) {
    try {
      await updateBranch(branch.id, {
        status: branch.status === "active" ? "inactive" : "active",
      });
      refetch();
    } catch (err) {
      alert(firstError(err));
    }
  }

  async function onAddTill(e: React.FormEvent, branchId: number) {
    e.preventDefault();
    setTillError(null);
    try {
      await createTill({
        name: tillForm.name,
        till_number: tillForm.till_number,
        branch_id: branchId,
      });
      setTillForm({ name: "", till_number: "" });
      setTillFormFor(null);
      refetch();
    } catch (err) {
      setTillError(firstError(err));
    }
  }

  async function onDeleteTill(tillId: number, tillName: string) {
    if (!confirm(`Delete till "${tillName}"? Its past payments remain on record.`)) return;
    try {
      await deleteTill(tillId);
      refetch();
    } catch (err) {
      alert(firstError(err));
    }
  }

  return (
    <>
      <PageHeader
        title="Branches"
        subtitle="Your routes and stations — each with its own manager and M-Pesa till."
        action={
          <Button onClick={() => setShowForm((v) => !v)} className="bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
            <Plus className="size-4" />
            Add branch
          </Button>
        }
      />

      {showForm && (
        <Card className="mb-6 gap-0 py-0 shadow-sm">
          <CardHeader className="border-b p-5">
            <CardTitle className="font-display text-lg font-bold">New branch</CardTitle>
          </CardHeader>
          <CardContent className="p-5">
            <form onSubmit={onCreateBranch} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <div className="space-y-1.5">
                <Label htmlFor="br-name">Branch name</Label>
                <Input id="br-name" required value={form.name} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} placeholder="e.g. Githurai 45, Juja, Ruiru" />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="br-code">Short code (optional)</Label>
                <Input id="br-code" value={form.code} onChange={(e) => setForm((f) => ({ ...f, code: e.target.value }))} placeholder="Auto from name" />
              </div>
              {formError && (
                <div className="sm:col-span-2 lg:col-span-3">
                  <ErrorBox message={formError} />
                </div>
              )}
              <div className="flex items-end gap-2">
                <Button type="submit" disabled={saving} className="bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
                  {saving ? "Saving…" : "Create branch"}
                </Button>
                <Button type="button" variant="ghost" onClick={() => setShowForm(false)}>
                  Cancel
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>
      )}

      {loading ? (
        <Card className="gap-0 py-0 shadow-sm">
          <CardContent className="p-0">
            <TableSkeleton />
          </CardContent>
        </Card>
      ) : error ? (
        <ErrorBox message={error} />
      ) : !branches.length ? (
        <Card className="gap-0 py-0 shadow-sm">
          <CardContent className="px-6 py-12 text-center text-sm text-muted-foreground">
            No branches yet. A branch is a route or station — &quot;Githurai 45&quot;, &quot;Juja&quot; — with its own manager and till.
          </CardContent>
        </Card>
      ) : (
        <div className="grid gap-4 lg:grid-cols-2">
          {branches.map((b) => (
            <Card key={b.id} className="gap-0 py-0 shadow-sm">
              <CardHeader className="flex flex-row items-center justify-between border-b p-5">
                <div>
                  <CardTitle className="font-display text-lg font-bold">{b.name}</CardTitle>
                  <p className="mt-0.5 text-xs text-muted-foreground">
                    {b.code} · {b.staff_count ?? 0} staff
                  </p>
                </div>
                <div className="flex items-center gap-2">
                  <StatusBadge state={b.status} label={b.status === "active" ? "Active" : "Inactive"} />
                  <Button size="sm" variant="ghost" onClick={() => onToggleBranch(b)}>
                    {b.status === "active" ? "Deactivate" : "Activate"}
                  </Button>
                </div>
              </CardHeader>
              <CardContent className="p-5">
                <div className="mb-3 flex items-center justify-between">
                  <p className="flex items-center gap-2 text-sm font-semibold text-foreground">
                    <Landmark className="size-4 text-[#3CBD96]" />
                    M-Pesa tills
                  </p>
                  <Button
                    size="sm"
                    variant="outline"
                    onClick={() => {
                      setTillError(null);
                      setTillFormFor(tillFormFor === b.id ? null : b.id);
                    }}
                  >
                    <Plus className="size-3.5" />
                    Add till
                  </Button>
                </div>

                {!b.tills?.length ? (
                  <p className="rounded-xl bg-[#F6FBF8] px-4 py-3 text-sm text-muted-foreground">
                    No till yet — payments to this branch can&apos;t be tracked until one is added.
                  </p>
                ) : (
                  <ul className="space-y-2">
                    {b.tills.map((t) => (
                      <li key={t.id} className="flex items-center justify-between rounded-xl bg-[#F6FBF8] px-4 py-2.5">
                        <div>
                          <p className="text-sm font-medium text-foreground">{t.name}</p>
                          <p className="font-mono text-xs text-muted-foreground">Till {t.till_number}</p>
                        </div>
                        <Button
                          size="sm"
                          variant="ghost"
                          className="text-red-600 hover:bg-red-50 hover:text-red-700"
                          onClick={() => onDeleteTill(t.id, t.name)}
                        >
                          Remove
                        </Button>
                      </li>
                    ))}
                  </ul>
                )}

                {tillFormFor === b.id && (
                  <form onSubmit={(e) => onAddTill(e, b.id)} className="mt-3 space-y-3 rounded-xl border border-[#E6EFE9] p-4">
                    <div className="grid gap-3 sm:grid-cols-2">
                      <div className="space-y-1.5">
                        <Label htmlFor={`till-name-${b.id}`}>Till label</Label>
                        <Input
                          id={`till-name-${b.id}`}
                          required
                          value={tillForm.name}
                          onChange={(e) => setTillForm((f) => ({ ...f, name: e.target.value }))}
                          placeholder={`${b.name} stage till`}
                        />
                      </div>
                      <div className="space-y-1.5">
                        <Label htmlFor={`till-no-${b.id}`}>Till number</Label>
                        <Input
                          id={`till-no-${b.id}`}
                          required
                          pattern="\d{4,10}"
                          value={tillForm.till_number}
                          onChange={(e) => setTillForm((f) => ({ ...f, till_number: e.target.value }))}
                          placeholder="e.g. 3020897"
                        />
                      </div>
                    </div>
                    {tillError && <ErrorBox message={tillError} />}
                    <div className="flex gap-2">
                      <Button type="submit" size="sm" className="bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
                        Save till
                      </Button>
                      <Button type="button" size="sm" variant="ghost" onClick={() => setTillFormFor(null)}>
                        Cancel
                      </Button>
                    </div>
                  </form>
                )}
              </CardContent>
            </Card>
          ))}
        </div>
      )}
    </>
  );
}
