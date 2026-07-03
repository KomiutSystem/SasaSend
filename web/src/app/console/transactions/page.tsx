"use client";

import { Suspense, useState } from "react";
import { useSearchParams } from "next/navigation";
import { Banknote, ReceiptText } from "lucide-react";
import { fmtKes, useApi, type AdminProvider, type AdminTransaction } from "@/lib/api";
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

type Paginated = {
  data: AdminTransaction[];
  meta?: { total?: number; total_amount?: number };
};

const selectCls =
  "h-9 rounded-md border border-input bg-white px-3 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-[#6FCF97]";

function fmtTime(iso?: string | null): string {
  if (!iso) return "—";
  return new Date(iso).toLocaleString("en-KE", {
    day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit",
  });
}

function TransactionsInner() {
  const params = useSearchParams();
  const [providerId, setProviderId] = useState("");
  const [unmatchedOnly, setUnmatchedOnly] = useState(params.get("unmatched") === "1");

  const query = new URLSearchParams();
  if (providerId) query.set("provider_id", providerId);
  if (unmatchedOnly) query.set("unmatched", "1");
  const qs = query.toString();

  const { data, loading, error } = useApi<Paginated>(`/api/admin/transactions${qs ? `?${qs}` : ""}`);
  const customersQuery = useApi<{ data: AdminProvider[] }>("/api/admin/providers");

  const payments = data?.data ?? [];
  const totalAmount = data?.meta?.total_amount ?? 0;
  const customers = customersQuery.data?.data ?? [];

  return (
    <>
      <PageHeader
        title="Transactions"
        subtitle="Every M-Pesa till payment moving through the platform, across all customers."
        action={
          <div className="flex items-center gap-3">
            <label className="flex items-center gap-2 text-sm text-muted-foreground">
              <input
                type="checkbox"
                checked={unmatchedOnly}
                onChange={(e) => setUnmatchedOnly(e.target.checked)}
                className="size-4 accent-[#3CBD96]"
              />
              Unmatched only
            </label>
            <select className={selectCls} value={providerId} onChange={(e) => setProviderId(e.target.value)}>
              <option value="">All customers</option>
              {customers.map((c) => (
                <option key={c.id} value={c.id}>{c.display_name || c.name}</option>
              ))}
            </select>
          </div>
        }
      />

      <div className="grid gap-4 sm:grid-cols-2">
        <StatCard
          icon={Banknote}
          label={unmatchedOnly ? "Unmatched money" : "Total in view"}
          value={loading ? "—" : fmtKes(totalAmount)}
          loading={loading}
        />
        <StatCard
          icon={ReceiptText}
          label="Transactions"
          value={loading ? "—" : payments.length}
          hint="latest page"
          loading={loading}
        />
      </div>

      <Card className="mt-4 gap-0 overflow-hidden py-0 shadow-sm">
        <CardHeader className="border-b p-5">
          <CardTitle className="font-display text-lg font-bold">
            {unmatchedOnly ? "Unmatched payments — money with no registered till" : "All transactions"}
          </CardTitle>
        </CardHeader>
        <CardContent className="p-0">
          {loading ? (
            <TableSkeleton />
          ) : error ? (
            <ErrorBox message={error} />
          ) : !payments.length ? (
            <p className="px-6 py-12 text-center text-sm text-muted-foreground">
              {unmatchedOnly ? "No unmatched payments — everything is reconciled." : "No transactions yet."}
            </p>
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="pl-6">Receipt</TableHead>
                  <TableHead>Customer</TableHead>
                  <TableHead className="hidden md:table-cell">Branch / till</TableHead>
                  <TableHead className="hidden sm:table-cell">Payer</TableHead>
                  <TableHead className="hidden lg:table-cell">Paid at</TableHead>
                  <TableHead className="pr-6 text-right">Amount</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {payments.map((p) => (
                  <TableRow key={p.id}>
                    <TableCell className="pl-6 font-mono text-[13px]">{p.trans_id}</TableCell>
                    <TableCell>
                      {p.provider ? (
                        <span className="font-medium text-foreground">{p.provider.name}</span>
                      ) : (
                        <StatusBadge state="cancelled" label="Unmatched" />
                      )}
                    </TableCell>
                    <TableCell className="hidden md:table-cell">
                      {p.branch || p.till ? (
                        <>
                          <div className="text-sm">{p.branch?.name || "—"}</div>
                          <div className="font-mono text-xs text-muted-foreground">
                            {p.till?.till_number || p.business_short_code}
                          </div>
                        </>
                      ) : (
                        <span className="font-mono text-xs text-muted-foreground">
                          till {p.business_short_code}
                        </span>
                      )}
                    </TableCell>
                    <TableCell className="hidden sm:table-cell">
                      <div className="text-sm">{p.payer_name || "—"}</div>
                      {p.msisdn && <div className="text-xs text-muted-foreground">{p.msisdn}</div>}
                    </TableCell>
                    <TableCell className="hidden text-sm text-muted-foreground lg:table-cell">
                      {fmtTime(p.paid_at)}
                    </TableCell>
                    <TableCell className="pr-6 text-right font-semibold tabular-nums text-foreground">
                      {fmtKes(p.amount)}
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

export default function TransactionsPage() {
  return (
    <Suspense fallback={<div className="py-12 text-center text-sm text-muted-foreground">Loading…</div>}>
      <TransactionsInner />
    </Suspense>
  );
}
