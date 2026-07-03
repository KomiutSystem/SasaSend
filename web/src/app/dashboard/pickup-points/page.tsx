"use client";

import { useState } from "react";
import { Plus } from "lucide-react";
import {
  createPickupPoint,
  deletePickupPoint,
  updatePickupPoint,
  useApi,
  type ApiError,
  type PickupPoint,
} from "@/lib/api";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { ErrorBox, PageHeader, StatusBadge, TableSkeleton } from "@/components/dashboard/ui";

const EMPTY = {
  name: "",
  town: "",
  region: "",
  address: "",
  contact_phone: "",
  operating_hours: "",
};

export default function PickupPointsPage() {
  const { data, loading, error, refetch } = useApi<{ data: PickupPoint[] }>("/api/pickup-points");
  const points = data?.data ?? [];

  const [showForm, setShowForm] = useState(false);
  const [form, setForm] = useState({ ...EMPTY });
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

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
      await createPickupPoint({
        name: form.name,
        town: form.town,
        region: form.region || undefined,
        address: form.address,
        contact_phone: form.contact_phone || undefined,
        operating_hours: form.operating_hours || undefined,
        country: "KE",
        status: "active",
      });
      setForm({ ...EMPTY });
      setShowForm(false);
      refetch();
    } catch (err) {
      setFormError(firstError(err));
    } finally {
      setSaving(false);
    }
  }

  async function onToggle(p: PickupPoint) {
    try {
      await updatePickupPoint(p.id, { status: p.status === "active" ? "inactive" : "active" });
      refetch();
    } catch (err) {
      alert(firstError(err));
    }
  }

  async function onDelete(p: PickupPoint) {
    if (!confirm(`Delete pickup point "${p.name}"?`)) return;
    try {
      await deletePickupPoint(p.id);
      refetch();
    } catch (err) {
      alert(firstError(err));
    }
  }

  return (
    <>
      <PageHeader
        title="Pickup points"
        subtitle="Stages, offices and terminals where customers drop off and collect parcels."
        action={
          <Button onClick={() => setShowForm((v) => !v)} className="bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
            <Plus className="size-4" />
            Add pickup point
          </Button>
        }
      />

      {showForm && (
        <Card className="mb-6 gap-0 py-0 shadow-sm">
          <CardHeader className="border-b p-5">
            <CardTitle className="font-display text-lg font-bold">New pickup point</CardTitle>
          </CardHeader>
          <CardContent className="p-5">
            <form onSubmit={onCreate} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <div className="space-y-1.5">
                <Label htmlFor="pp-name">Name</Label>
                <Input id="pp-name" required value={form.name} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} placeholder="e.g. Githurai 45 Terminus" />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="pp-town">Town</Label>
                <Input id="pp-town" required value={form.town} onChange={(e) => setForm((f) => ({ ...f, town: e.target.value }))} placeholder="e.g. Githurai" />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="pp-region">Region / county (optional)</Label>
                <Input id="pp-region" value={form.region} onChange={(e) => setForm((f) => ({ ...f, region: e.target.value }))} placeholder="e.g. Nairobi" />
              </div>
              <div className="space-y-1.5 sm:col-span-2">
                <Label htmlFor="pp-address">Address</Label>
                <Input id="pp-address" required value={form.address} onChange={(e) => setForm((f) => ({ ...f, address: e.target.value }))} placeholder="e.g. Githurai 45 Stage, Thika Road" />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="pp-phone">Contact phone (optional)</Label>
                <Input id="pp-phone" value={form.contact_phone} onChange={(e) => setForm((f) => ({ ...f, contact_phone: e.target.value }))} placeholder="e.g. 0712345678" />
              </div>
              <div className="space-y-1.5 sm:col-span-2">
                <Label htmlFor="pp-hours">Operating hours (optional)</Label>
                <Input id="pp-hours" value={form.operating_hours} onChange={(e) => setForm((f) => ({ ...f, operating_hours: e.target.value }))} placeholder="e.g. Mon-Sun 05:00-22:00" />
              </div>
              {formError && (
                <div className="sm:col-span-2 lg:col-span-3">
                  <ErrorBox message={formError} />
                </div>
              )}
              <div className="flex items-end gap-2">
                <Button type="submit" disabled={saving} className="bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
                  {saving ? "Saving…" : "Create pickup point"}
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
        <CardContent className="p-0">
          {loading ? (
            <TableSkeleton />
          ) : error ? (
            <ErrorBox message={error} />
          ) : points.length === 0 ? (
            <p className="px-6 py-12 text-center text-sm text-muted-foreground">
              No pickup points yet. Add the stages and offices where customers drop off and collect parcels.
            </p>
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="pl-6">Name</TableHead>
                  <TableHead>Location</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead className="pr-6 text-right">Actions</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {points.map((p) => (
                  <TableRow key={p.id}>
                    <TableCell className="pl-6 font-medium text-foreground">{p.name}</TableCell>
                    <TableCell className="text-muted-foreground">
                      {[p.town, p.region || p.county].filter(Boolean).join(", ") || p.address || "—"}
                    </TableCell>
                    <TableCell>
                      <StatusBadge state={p.status} label={p.status} />
                    </TableCell>
                    <TableCell className="pr-6">
                      <div className="flex items-center justify-end gap-1">
                        <Button size="sm" variant="ghost" onClick={() => onToggle(p)}>
                          {p.status === "active" ? "Deactivate" : "Activate"}
                        </Button>
                        <Button
                          size="sm"
                          variant="ghost"
                          className="text-red-600 hover:bg-red-50 hover:text-red-700"
                          onClick={() => onDelete(p)}
                        >
                          Delete
                        </Button>
                      </div>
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
