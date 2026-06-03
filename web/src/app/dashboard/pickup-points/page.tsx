"use client";

import { useApi } from "@/lib/api";
import { Card, CardContent } from "@/components/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { ErrorBox, StatusBadge, TableSkeleton } from "@/components/dashboard/ui";

type PickupPoint = {
  id: number;
  name: string;
  town?: string;
  region?: string;
  county?: string;
  address?: string;
  status?: string;
};
type Paginated = { data: PickupPoint[] };

export default function PickupPointsPage() {
  const { data, loading, error } = useApi<Paginated>("/api/pickup-points");
  const points = data?.data ?? [];

  return (
    <Card className="gap-0 overflow-hidden py-0 shadow-sm">
        <CardContent className="p-0">
          {loading ? (
            <TableSkeleton />
          ) : error ? (
            <ErrorBox message={error} />
          ) : points.length === 0 ? (
            <p className="px-6 py-12 text-center text-sm text-muted-foreground">No pickup points yet.</p>
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="pl-6">Name</TableHead>
                  <TableHead>Location</TableHead>
                  <TableHead className="pr-6">Status</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {points.map((p) => (
                  <TableRow key={p.id}>
                    <TableCell className="pl-6 font-medium text-foreground">{p.name}</TableCell>
                    <TableCell className="text-muted-foreground">
                      {[p.town, p.region || p.county].filter(Boolean).join(", ") || p.address || "—"}
                    </TableCell>
                    <TableCell className="pr-6">
                      <StatusBadge state={p.status} label={p.status} />
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>
  );
}
