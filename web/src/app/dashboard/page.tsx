"use client";

import Link from "next/link";
import { CheckCircle2, Navigation, Package, Truck } from "lucide-react";
import { useApi } from "@/lib/api";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { ErrorBox, StatCard, TableSkeleton } from "@/components/dashboard/ui";
import { ParcelsTable, type Parcel } from "@/components/dashboard/parcels-table";

type Paginated = { data: Parcel[]; meta?: { total: number } };

const BREAKDOWN = [
  { key: "out_for_delivery", label: "Out for delivery", color: "#f59e0b" },
  { key: "in_transit", label: "In transit", color: "#3b82f6" },
  { key: "ready_for_pickup", label: "Ready for pickup", color: "#3CBD96" },
  { key: "delivered", label: "Delivered", color: "#1f9d5b" },
  { key: "created", label: "Created", color: "#94a3b8" },
];

export default function OverviewPage() {
  const { data, loading, error } = useApi<Paginated>("/api/parcels");
  const parcels = data?.data ?? [];
  const total = data?.meta?.total ?? parcels.length;
  const countOf = (s: string) => parcels.filter((p) => p.state === s).length;

  const stats = [
    { label: "Total parcels", value: total, icon: Package },
    { label: "In transit", value: countOf("in_transit"), icon: Navigation },
    { label: "Out for delivery", value: countOf("out_for_delivery"), icon: Truck },
    { label: "Delivered", value: countOf("delivered"), icon: CheckCircle2 },
  ];
  const recent = parcels.slice(0, 6);
  const denom = parcels.length || 1;

  return (
    <>
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {stats.map((s) => (
          <StatCard key={s.label} icon={s.icon} label={s.label} value={s.value} loading={loading} />
        ))}
      </div>

      <div className="mt-4 grid gap-4 lg:grid-cols-3">
        <Card className="gap-0 overflow-hidden py-0 shadow-sm lg:col-span-2">
          <CardHeader className="flex flex-row items-center justify-between border-b p-5">
            <CardTitle className="font-display text-lg font-bold">Recent parcels</CardTitle>
            <Link href="/dashboard/parcels" className="text-sm font-semibold text-[#3CBD96] hover:underline">
              View all
            </Link>
          </CardHeader>
          <CardContent className="p-0">
            {loading ? (
              <TableSkeleton />
            ) : error ? (
              <ErrorBox message={error} />
            ) : (
              <ParcelsTable parcels={recent} />
            )}
          </CardContent>
        </Card>

        <Card className="gap-0 py-0 shadow-sm">
          <CardHeader className="border-b p-5">
            <CardTitle className="font-display text-lg font-bold">Deliveries by status</CardTitle>
          </CardHeader>
          <CardContent className="space-y-5 p-5">
            {BREAKDOWN.map((b) => {
              const n = countOf(b.key);
              const pct = Math.round((n / denom) * 100);
              return (
                <div key={b.key}>
                  <div className="mb-1.5 flex items-center justify-between text-sm">
                    <span className="flex items-center gap-2 text-foreground">
                      <span className="size-2.5 rounded-full" style={{ background: b.color }} />
                      {b.label}
                    </span>
                    <span className="font-semibold tabular-nums text-foreground">{loading ? "—" : n}</span>
                  </div>
                  <div className="h-2 overflow-hidden rounded-full bg-muted">
                    <div
                      className="h-full rounded-full transition-all"
                      style={{ width: `${loading ? 0 : pct}%`, background: b.color }}
                    />
                  </div>
                </div>
              );
            })}
          </CardContent>
        </Card>
      </div>
    </>
  );
}
