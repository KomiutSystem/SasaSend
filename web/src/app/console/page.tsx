"use client";

import Link from "next/link";
import {
  AlertTriangle,
  Banknote,
  Building2,
  MessageSquareText,
  Package,
} from "lucide-react";
import { fmtKes, useApi, type PlatformOverview } from "@/lib/api";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { ErrorBox, PageHeader, StatCard, StatusBadge, TableSkeleton } from "@/components/dashboard/ui";

export default function ConsoleOverviewPage() {
  const { data, loading, error } = useApi<{ data: PlatformOverview }>("/api/admin/overview");
  const o = data?.data;

  const stats = [
    {
      label: "Customers",
      value: o ? o.customers.total : "—",
      hint: o ? `${o.customers.new_this_month} new this month` : undefined,
      icon: Building2,
    },
    {
      label: "Money moved today",
      value: o ? fmtKes(o.transactions.today_amount) : "—",
      hint: o ? `${o.transactions.today_count} till payments` : undefined,
      icon: Banknote,
    },
    {
      label: "Parcels today",
      value: o ? o.parcels.today : "—",
      hint: o ? `${o.parcels.total} all-time` : undefined,
      icon: Package,
    },
    {
      label: "SMS today",
      value: o ? o.sms.sent_today : "—",
      hint: o ? `${o.sms.failed_today} failed` : undefined,
      icon: MessageSquareText,
    },
  ];

  const alerts = o
    ? [
        ...(o.alerts.unmatched_payments > 0
          ? [{
              key: "unmatched",
              icon: AlertTriangle,
              text: `${o.alerts.unmatched_payments} payment${o.alerts.unmatched_payments === 1 ? "" : "s"} to unregistered tills — needs reconciliation`,
              href: "/console/transactions?unmatched=1",
            }]
          : []),
        ...(o.alerts.failed_sms_today > 0
          ? [{
              key: "sms",
              icon: MessageSquareText,
              text: `${o.alerts.failed_sms_today} SMS failed today — check gateway credentials`,
              href: null,
            }]
          : []),
      ]
    : [];

  return (
    <>
      <PageHeader
        title="Platform overview"
        subtitle="Everything moving through SasaSend — customers, money, deliveries, messaging."
      />

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {stats.map((s) => (
          <StatCard key={s.label} icon={s.icon} label={s.label} value={s.value} hint={s.hint} loading={loading} />
        ))}
      </div>

      <div className="mt-4 grid gap-4 lg:grid-cols-2">
        {/* Customers by status */}
        <Card className="gap-0 py-0 shadow-sm">
          <CardHeader className="flex flex-row items-center justify-between border-b p-5">
            <CardTitle className="font-display text-lg font-bold">Customers</CardTitle>
            <Link href="/console/customers" className="text-sm font-semibold text-[#3CBD96] hover:underline">
              Manage
            </Link>
          </CardHeader>
          <CardContent className="p-5">
            {loading ? (
              <TableSkeleton rows={3} />
            ) : error ? (
              <ErrorBox message={error} />
            ) : !o || !Object.keys(o.customers.by_status).length ? (
              <p className="py-6 text-center text-sm text-muted-foreground">No customers yet.</p>
            ) : (
              <ul className="space-y-3">
                {Object.entries(o.customers.by_status).map(([status, count]) => (
                  <li key={status} className="flex items-center justify-between">
                    <StatusBadge state={status} label={status.replace("_", " ")} />
                    <span className="font-semibold tabular-nums text-foreground">{count}</span>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>

        {/* Needs attention */}
        <Card className="gap-0 py-0 shadow-sm">
          <CardHeader className="border-b p-5">
            <CardTitle className="font-display flex items-center gap-2 text-lg font-bold">
              <AlertTriangle className="size-4 text-red-500" />
              Needs attention
            </CardTitle>
          </CardHeader>
          <CardContent className="p-5">
            {loading ? (
              <TableSkeleton rows={2} />
            ) : !alerts.length ? (
              <p className="py-6 text-center text-sm text-muted-foreground">All clear. 🎉</p>
            ) : (
              <ul className="space-y-3">
                {alerts.map((a) => (
                  <li key={a.key} className="flex items-start gap-2.5 rounded-xl bg-red-50 px-3.5 py-3">
                    <a.icon className="mt-0.5 size-4 shrink-0 text-red-500" />
                    {a.href ? (
                      <Link href={a.href} className="text-sm text-red-800 hover:underline">
                        {a.text}
                      </Link>
                    ) : (
                      <span className="text-sm text-red-800">{a.text}</span>
                    )}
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
