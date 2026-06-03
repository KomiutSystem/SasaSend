"use client";

import { useApi } from "@/lib/api";
import { Card, CardContent } from "@/components/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { ErrorBox, StatusBadge, TableSkeleton } from "@/components/dashboard/ui";

type Rider = { id: number; name: string; phone: string; status?: string };
type Paginated = { data: Rider[] };

export default function RidersPage() {
  const { data, loading, error } = useApi<Paginated>("/api/riders");
  const riders = data?.data ?? [];

  return (
    <Card className="gap-0 overflow-hidden py-0 shadow-sm">
        <CardContent className="p-0">
          {loading ? (
            <TableSkeleton />
          ) : error ? (
            <ErrorBox message={error} />
          ) : riders.length === 0 ? (
            <p className="px-6 py-12 text-center text-sm text-muted-foreground">No riders yet.</p>
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="pl-6">Name</TableHead>
                  <TableHead>Phone</TableHead>
                  <TableHead className="pr-6">Status</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {riders.map((r) => (
                  <TableRow key={r.id}>
                    <TableCell className="pl-6 font-medium text-foreground">{r.name}</TableCell>
                    <TableCell className="font-mono text-[13px] text-muted-foreground">{r.phone}</TableCell>
                    <TableCell className="pr-6">
                      <StatusBadge state={r.status} label={r.status} />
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
