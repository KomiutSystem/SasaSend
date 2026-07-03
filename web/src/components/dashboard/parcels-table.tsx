import Link from "next/link";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { StatusBadge } from "./ui";

export type Parcel = {
  id: number;
  tracking_code: string;
  recipient_name: string;
  recipient_phone?: string;
  delivery_type?: string;
  destination_address?: string | null;
  delivery_fee?: number;
  payment_status?: string;
  state?: string;
  state_label?: string;
  created_at?: string;
};

/** Compact paid/unpaid/pending chip for the roster. */
function PaymentChip({ parcel }: { parcel: Parcel }) {
  if (!parcel.delivery_fee) return <span className="text-xs text-muted-foreground">—</span>;

  const status = parcel.payment_status ?? "unpaid";
  const styles =
    status === "paid"
      ? "bg-[#E8F7EF] text-[#1f9d5b]"
      : status === "pending"
        ? "bg-amber-50 text-amber-700"
        : "bg-red-50 text-red-600";

  return (
    <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${styles}`}>
      {status === "paid" ? "Paid" : status === "pending" ? "Pending" : "Unpaid"}
    </span>
  );
}

export function ParcelsTable({ parcels }: { parcels: Parcel[] }) {
  if (!parcels.length) {
    return <p className="px-6 py-12 text-center text-sm text-muted-foreground">No parcels yet.</p>;
  }
  return (
    <Table>
      <TableHeader>
        <TableRow className="hover:bg-transparent">
          <TableHead className="pl-6">Tracking</TableHead>
          <TableHead>Recipient</TableHead>
          <TableHead className="hidden md:table-cell">Destination</TableHead>
          <TableHead>Status</TableHead>
          <TableHead>Payment</TableHead>
          <TableHead className="hidden pr-6 text-right sm:table-cell">Created</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        {parcels.map((p) => (
          <TableRow key={p.id}>
            <TableCell className="pl-6 font-mono text-[13px]">
              <Link href={`/dashboard/parcels/${p.tracking_code}`} className="text-foreground hover:text-[#3CBD96] hover:underline">
                {p.tracking_code}
              </Link>
            </TableCell>
            <TableCell>
              <div className="font-medium text-foreground">{p.recipient_name}</div>
              {p.recipient_phone && (
                <div className="text-xs text-muted-foreground">{p.recipient_phone}</div>
              )}
            </TableCell>
            <TableCell className="hidden text-muted-foreground md:table-cell">
              {p.destination_address || (p.delivery_type === "pickup" ? "Pickup point" : "—")}
            </TableCell>
            <TableCell>
              <StatusBadge state={p.state} label={p.state_label} />
            </TableCell>
            <TableCell>
              <PaymentChip parcel={p} />
            </TableCell>
            <TableCell className="hidden pr-6 text-right text-muted-foreground sm:table-cell">
              {p.created_at ? new Date(p.created_at).toLocaleDateString() : "—"}
            </TableCell>
          </TableRow>
        ))}
      </TableBody>
    </Table>
  );
}
