"use client";

import { Calendar, MessageSquareText, Package, Wallet } from "lucide-react";
import { useApi } from "@/lib/api";
import { Card, CardContent } from "@/components/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { ErrorBox, StatCard, StatusBadge, TableSkeleton } from "@/components/dashboard/ui";

type Usage = {
  period?: string;
  parcels_count?: number;
  sms_count?: number;
  parcel_quota?: number;
};
type Invoice = {
  id?: number;
  period?: string;
  subscription_amount?: number;
  overage_amount?: number;
  total?: number;
  currency?: string;
  status?: string;
};

function money(v?: number, currency = "KES") {
  if (v == null) return "—";
  return `${currency} ${(v / 100).toLocaleString()}`;
}

export default function BillingPage() {
  const usage = useApi<Usage | { data: Usage }>("/api/billing/usage");
  const invoices = useApi<{ data: Invoice[] }>("/api/billing/invoices");

  const u: Usage = (usage.data && "data" in usage.data ? usage.data.data : usage.data) || {};
  const list = invoices.data?.data ?? [];

  const cards = [
    { icon: Calendar, label: "Period", value: u.period ?? "Current" },
    { icon: Package, label: "Parcels", value: u.parcels_count ?? "—" },
    { icon: MessageSquareText, label: "SMS sent", value: u.sms_count ?? "—" },
    { icon: Wallet, label: "Parcel quota", value: u.parcel_quota ?? "—" },
  ];

  return (
    <>
      {usage.error ? (
        <ErrorBox message={usage.error} />
      ) : (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {cards.map((c) => (
            <StatCard
              key={c.label}
              icon={c.icon}
              label={c.label}
              value={String(c.value)}
              loading={usage.loading}
            />
          ))}
        </div>
      )}

      <Card className="mt-6 gap-0 overflow-hidden py-0 shadow-sm">
        <div className="border-b p-5">
          <h2 className="font-display text-lg font-bold text-foreground">Invoices</h2>
        </div>
        <CardContent className="p-0">
          {invoices.loading ? (
            <TableSkeleton />
          ) : invoices.error ? (
            <ErrorBox message={invoices.error} />
          ) : list.length === 0 ? (
            <p className="px-6 py-12 text-center text-sm text-muted-foreground">No invoices yet.</p>
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="pl-6">Period</TableHead>
                  <TableHead>Subscription</TableHead>
                  <TableHead>Overage</TableHead>
                  <TableHead>Total</TableHead>
                  <TableHead className="pr-6">Status</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {list.map((inv, i) => (
                  <TableRow key={inv.id ?? i}>
                    <TableCell className="pl-6 text-foreground">{inv.period ?? "—"}</TableCell>
                    <TableCell className="text-muted-foreground">{money(inv.subscription_amount, inv.currency)}</TableCell>
                    <TableCell className="text-muted-foreground">{money(inv.overage_amount, inv.currency)}</TableCell>
                    <TableCell className="font-medium text-foreground">{money(inv.total, inv.currency)}</TableCell>
                    <TableCell className="pr-6">
                      <StatusBadge state={inv.status} label={inv.status} />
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
