"use client";

import { useEffect, useState } from "react";
import { Banknote, ReceiptText } from "lucide-react";
import {
  fmtKes,
  getUser,
  hasRole,
  useApi,
  type Branch,
  type TillPayment,
  type User,
} from "@/lib/api";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { ErrorBox, PageHeader, StatCard, TableSkeleton } from "@/components/dashboard/ui";

type Paginated = {
  data: TillPayment[];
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

export default function PaymentsPage() {
  const [user, setUser] = useState<User | null>(null);
  const [branchId, setBranchId] = useState("");

  useEffect(() => setUser(getUser()), []);
  const isAdmin = hasRole(user, "provider-admin");

  const query = branchId ? `?branch_id=${branchId}` : "";
  const { data, loading, error } = useApi<Paginated>(`/api/till-payments${query}`);
  const branchQuery = useApi<{ data: Branch[] }>(isAdmin ? "/api/branches" : null);

  const payments = data?.data ?? [];
  const totalAmount = data?.meta?.total_amount ?? 0;
  const branches = branchQuery.data?.data ?? [];

  return (
    <>
      <PageHeader
        title="Payments"
        subtitle={
          isAdmin
            ? "Money received across every branch till, via M-Pesa."
            : `Money received on your branch till${user?.branch?.name ? ` — ${user.branch.name}` : ""}.`
        }
        action={
          isAdmin && branches.length > 0 ? (
            <select className={selectCls} value={branchId} onChange={(e) => setBranchId(e.target.value)}>
              <option value="">All branches</option>
              {branches.map((b) => (
                <option key={b.id} value={b.id}>{b.name}</option>
              ))}
            </select>
          ) : undefined
        }
      />

      <div className="grid gap-4 sm:grid-cols-2">
        <StatCard
          icon={Banknote}
          label={branchId ? "Branch takings" : "Total takings"}
          value={loading ? "—" : fmtKes(totalAmount)}
          loading={loading}
        />
        <StatCard
          icon={ReceiptText}
          label="Payments received"
          value={loading ? "—" : payments.length}
          hint="latest page"
          loading={loading}
        />
      </div>

      <Card className="mt-4 gap-0 overflow-hidden py-0 shadow-sm">
        <CardHeader className="border-b p-5">
          <CardTitle className="font-display text-lg font-bold">Transactions</CardTitle>
        </CardHeader>
        <CardContent className="p-0">
          {loading ? (
            <TableSkeleton />
          ) : error ? (
            <ErrorBox message={error} />
          ) : !payments.length ? (
            <p className="px-6 py-12 text-center text-sm text-muted-foreground">
              No payments yet. Once customers pay the till, transactions appear here automatically.
            </p>
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="pl-6">Receipt</TableHead>
                  <TableHead>Payer</TableHead>
                  {isAdmin && <TableHead className="hidden sm:table-cell">Branch</TableHead>}
                  <TableHead className="hidden md:table-cell">Till</TableHead>
                  <TableHead className="hidden lg:table-cell">Paid at</TableHead>
                  <TableHead className="pr-6 text-right">Amount</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {payments.map((p) => (
                  <TableRow key={p.id}>
                    <TableCell className="pl-6 font-mono text-[13px]">
                      <div>{p.trans_id}</div>
                      {p.bill_ref && (
                        <a
                          href={`/dashboard/parcels/${p.bill_ref}`}
                          className="text-xs font-medium text-[#3CBD96] hover:underline"
                        >
                          {p.bill_ref}
                        </a>
                      )}
                    </TableCell>
                    <TableCell>
                      <div className="font-medium text-foreground">{p.payer_name || "—"}</div>
                      {p.msisdn && <div className="text-xs text-muted-foreground">{p.msisdn}</div>}
                    </TableCell>
                    {isAdmin && (
                      <TableCell className="hidden sm:table-cell">{p.branch?.name || "Unmatched"}</TableCell>
                    )}
                    <TableCell className="hidden md:table-cell">
                      {p.till ? (
                        <>
                          <div className="text-sm">{p.till.name}</div>
                          <div className="font-mono text-xs text-muted-foreground">{p.till.till_number}</div>
                        </>
                      ) : (
                        <span className="text-xs text-muted-foreground">—</span>
                      )}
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
