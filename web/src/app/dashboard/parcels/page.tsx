"use client";

import { useState } from "react";
import { useApi } from "@/lib/api";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { ErrorBox, TableSkeleton } from "@/components/dashboard/ui";
import { ParcelsTable, type Parcel } from "@/components/dashboard/parcels-table";

type Paginated = { data: Parcel[]; meta?: { current_page: number; last_page: number; total: number } };

export default function ParcelsPage() {
  const [page, setPage] = useState(1);
  const { data, loading, error } = useApi<Paginated>(`/api/parcels?page=${page}`);
  const meta = data?.meta;

  return (
    <Card className="gap-0 overflow-hidden py-0 shadow-sm">
      <CardContent className="p-0">
        {loading ? (
          <TableSkeleton rows={8} />
        ) : error ? (
          <ErrorBox message={error} />
        ) : (
          <>
            <ParcelsTable parcels={data?.data ?? []} />
            {meta && meta.last_page > 1 && (
              <div className="flex items-center justify-between border-t px-5 py-3 text-sm">
                <span className="text-muted-foreground">
                  Page {meta.current_page} of {meta.last_page}
                </span>
                <div className="flex gap-2">
                  <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
                    Prev
                  </Button>
                  <Button variant="outline" size="sm" disabled={page >= meta.last_page} onClick={() => setPage((p) => p + 1)}>
                    Next
                  </Button>
                </div>
              </div>
            )}
          </>
        )}
      </CardContent>
    </Card>
  );
}
