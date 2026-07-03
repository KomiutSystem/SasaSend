import type { LucideIcon } from "lucide-react";
import { Card, CardContent } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Skeleton } from "@/components/ui/skeleton";
import { cn } from "@/lib/utils";

export function PageHeader({
  title,
  subtitle,
  action,
}: {
  title: string;
  subtitle?: string;
  action?: React.ReactNode;
}) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 className="font-display text-2xl font-extrabold tracking-tight text-foreground sm:text-3xl">
          {title}
        </h1>
        {subtitle && <p className="mt-1 text-sm text-muted-foreground">{subtitle}</p>}
      </div>
      {action}
    </div>
  );
}

export function StatCard({
  icon: Icon,
  label,
  value,
  loading,
  hint,
}: {
  icon: LucideIcon;
  label: string;
  value: React.ReactNode;
  loading?: boolean;
  hint?: string;
}) {
  return (
    <Card className="gap-0 py-0 shadow-sm">
      <CardContent className="p-5">
        <span className="grid size-10 place-items-center rounded-xl bg-[#E8F7EF] text-[#3CBD96]">
          <Icon className="size-5" />
        </span>
        {loading ? (
          <Skeleton className="mt-4 h-9 w-16" />
        ) : (
          <p className="font-display mt-4 text-3xl font-extrabold tracking-tight text-foreground">
            {value}
          </p>
        )}
        <p className="mt-1 text-sm text-muted-foreground">{label}</p>
        {hint && <p className="mt-0.5 text-xs text-[#9aa7a0]">{hint}</p>}
      </CardContent>
    </Card>
  );
}

const TONES: Record<string, string> = {
  delivered: "bg-[#E8F7EF] text-[#1f9d5b]",
  ready_for_pickup: "bg-[#E8F7EF] text-[#3CBD96]",
  out_for_delivery: "bg-amber-100 text-amber-700",
  in_transit: "bg-blue-100 text-blue-700",
  arrived_at_destination: "bg-sky-100 text-sky-700",
  received_at_origin: "bg-slate-100 text-slate-600",
  created: "bg-slate-100 text-slate-600",
  active: "bg-[#E8F7EF] text-[#1f9d5b]",
  inactive: "bg-slate-100 text-slate-500",
  past_due: "bg-orange-100 text-orange-700",
  suspended: "bg-red-100 text-red-600",
  cancelled: "bg-red-100 text-red-600",
  lost: "bg-red-100 text-red-600",
  returned: "bg-orange-100 text-orange-700",
  paid: "bg-[#E8F7EF] text-[#1f9d5b]",
};

export function StatusBadge({ state, label }: { state?: string; label?: string }) {
  const tone = (state && TONES[state]) || "bg-slate-100 text-slate-600";
  return (
    <Badge className={cn("rounded-full border-transparent px-2.5 py-1 font-medium", tone)}>
      {label || state || "—"}
    </Badge>
  );
}

export function TableSkeleton({ rows = 5 }: { rows?: number }) {
  return (
    <div className="space-y-3 p-5">
      {Array.from({ length: rows }).map((_, i) => (
        <div key={i} className="flex items-center gap-4">
          <Skeleton className="h-4 w-28" />
          <Skeleton className="h-4 w-32" />
          <Skeleton className="ml-auto h-6 w-24 rounded-full" />
        </div>
      ))}
    </div>
  );
}

export function ErrorBox({ message }: { message: string }) {
  return (
    <div className="m-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
      {message}
    </div>
  );
}
