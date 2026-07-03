"use client";

import Link from "next/link";
import { Banknote, Package, TrendingUp, Users } from "lucide-react";
import { fmtKes, useApi, type AdminSummary } from "@/lib/api";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { ErrorBox, PageHeader, StatCard, StatusBadge, TableSkeleton } from "@/components/dashboard/ui";

const STATE_LABELS: Record<string, string> = {
  created: "Created",
  received_at_origin: "Received at origin",
  in_transit: "In transit",
  arrived_at_destination: "Arrived at destination",
  ready_for_pickup: "Ready for pickup",
  out_for_delivery: "Out for delivery",
  delivered: "Delivered",
  cancelled: "Cancelled",
  returned: "Returned",
  lost: "Lost",
};

export default function AdminOverviewPage() {
  const { data, loading, error } = useApi<{ data: AdminSummary }>("/api/dashboard/admin");
  const s = data?.data;

  const stats = [
    {
      label: "Takings today",
      value: s ? fmtKes(s.revenue.today_amount) : "—",
      hint: s ? `${s.revenue.payments_today} payments` : undefined,
      icon: Banknote,
    },
    {
      label: "Total takings",
      value: s ? fmtKes(s.revenue.total_amount) : "—",
      hint: s ? `${s.revenue.payments_count} payments, all branches` : undefined,
      icon: TrendingUp,
    },
    {
      label: "Parcels",
      value: s ? s.parcels.total : "—",
      hint: s ? `${s.parcels.today} booked today` : undefined,
      icon: Package,
    },
    {
      label: "Staff",
      value: s ? s.staff.total : "—",
      hint: s ? `${s.staff.managers} managers · ${s.staff.agents} agents · ${s.staff.riders} riders` : undefined,
      icon: Users,
    },
  ];

  return (
    <>
      <PageHeader
        title="Admin overview"
        subtitle="Every branch, every till, every shilling — the whole operation at a glance."
      />

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {stats.map((st) => (
          <StatCard key={st.label} icon={st.icon} label={st.label} value={st.value} hint={st.hint} loading={loading} />
        ))}
      </div>

      <div className="mt-4 grid gap-4 lg:grid-cols-3">
        {/* Per-branch breakdown */}
        <Card className="gap-0 overflow-hidden py-0 shadow-sm lg:col-span-2">
          <CardHeader className="flex flex-row items-center justify-between border-b p-5">
            <CardTitle className="font-display text-lg font-bold">Branches</CardTitle>
            <Link href="/dashboard/admin/branches" className="text-sm font-semibold text-[#3CBD96] hover:underline">
              Manage
            </Link>
          </CardHeader>
          <CardContent className="p-0">
            {loading ? (
              <TableSkeleton />
            ) : error ? (
              <ErrorBox message={error} />
            ) : !s?.branches.length ? (
              <p className="px-6 py-12 text-center text-sm text-muted-foreground">
                No branches yet. Create your first branch to start assigning managers and tills.
              </p>
            ) : (
              <Table>
                <TableHeader>
                  <TableRow className="hover:bg-transparent">
                    <TableHead className="pl-6">Branch</TableHead>
                    <TableHead className="text-right">Tills</TableHead>
                    <TableHead className="text-right">Staff</TableHead>
                    <TableHead className="text-right">Today</TableHead>
                    <TableHead className="pr-6 text-right">Total takings</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {s.branches.map((b) => (
                    <TableRow key={b.id}>
                      <TableCell className="pl-6">
                        <div className="font-medium text-foreground">{b.name}</div>
                        <div className="text-xs text-muted-foreground">{b.code}</div>
                      </TableCell>
                      <TableCell className="text-right tabular-nums">{b.tills_count}</TableCell>
                      <TableCell className="text-right tabular-nums">{b.staff_count}</TableCell>
                      <TableCell className="text-right font-medium tabular-nums text-foreground">
                        {fmtKes(b.revenue_today)}
                      </TableCell>
                      <TableCell className="pr-6 text-right font-semibold tabular-nums text-foreground">
                        {fmtKes(b.revenue_total)}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            )}
          </CardContent>
        </Card>

        {/* Parcels by state */}
        <Card className="gap-0 py-0 shadow-sm">
          <CardHeader className="border-b p-5">
            <CardTitle className="font-display text-lg font-bold">Parcels by status</CardTitle>
          </CardHeader>
          <CardContent className="p-5">
            {loading ? (
              <TableSkeleton rows={4} />
            ) : !s || !Object.keys(s.parcels.by_state).length ? (
              <p className="py-8 text-center text-sm text-muted-foreground">No parcels yet.</p>
            ) : (
              <ul className="space-y-3">
                {Object.entries(s.parcels.by_state)
                  .sort(([, a], [, b]) => b - a)
                  .map(([state, count]) => (
                    <li key={state} className="flex items-center justify-between">
                      <StatusBadge state={state} label={STATE_LABELS[state] || state} />
                      <span className="font-semibold tabular-nums text-foreground">{count}</span>
                    </li>
                  ))}
              </ul>
            )}
          </CardContent>
        </Card>
      </div>
    </>
  );
}
