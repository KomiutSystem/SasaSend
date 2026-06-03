"use client";

import { useState } from "react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { ArrowLeft, Loader2, MessageSquareLock, ShieldCheck } from "lucide-react";
import { ApiError, api, useApi } from "@/lib/api";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { ErrorBox, StatusBadge, TableSkeleton } from "@/components/dashboard/ui";

type Parcel = {
  tracking_code: string;
  sender_name: string;
  sender_phone: string;
  recipient_name: string;
  recipient_phone: string;
  delivery_type?: string;
  destination_address?: string | null;
  declared_value?: number;
  state?: string;
  state_label?: string;
  created_at?: string;
};
type Event = { id: number; type: string; occurred_at?: string };

/** Which state-advancing actions are available from the current state. */
function nextActions(state?: string): { label: string; path: string }[] {
  switch (state) {
    case "created":
      return [{ label: "Mark received at origin", path: "receive" }];
    case "received_at_origin":
      return [{ label: "Hand over for transit", path: "handover" }];
    case "in_transit":
      return [{ label: "Mark arrived at destination", path: "arrive" }];
    case "arrived_at_destination":
      return [
        { label: "Ready for pickup", path: "ready" },
        { label: "Out for delivery", path: "dispatch" },
      ];
    default:
      return [];
  }
}

export default function ParcelDetailPage() {
  const { code } = useParams<{ code: string }>();
  const [reload, setReload] = useState(0);
  const parcel = useApi<{ data: Parcel }>(`/api/parcels/${code}?r=${reload}`);
  const events = useApi<{ data: Event[] }>(`/api/parcels/${code}/events?r=${reload}`);
  const p = parcel.data?.data;

  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const [codeInput, setCodeInput] = useState("");
  const [codeSent, setCodeSent] = useState(false);

  async function act(action: string, body?: Record<string, unknown>) {
    setBusy(true);
    setErr(null);
    try {
      await api(`/api/parcels/${code}/${action}`, {
        method: "POST",
        body: body ? JSON.stringify(body) : undefined,
      });
      if (action === "otp") setCodeSent(true);
      else setReload((r) => r + 1);
    } catch (e) {
      setErr(
        e instanceof ApiError && e.errors
          ? Object.values(e.errors)[0]?.[0] || e.message
          : e instanceof Error
            ? e.message
            : "Action failed"
      );
    } finally {
      setBusy(false);
    }
  }

  const state = p?.state;
  const inDelivery = state === "ready_for_pickup" || state === "out_for_delivery";
  const actions = nextActions(state);

  return (
    <div className="space-y-5">
      <Link
        href="/dashboard/parcels"
        className="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
      >
        <ArrowLeft className="size-4" />
        Parcels
      </Link>

      {parcel.loading ? (
        <Card className="py-0 shadow-sm">
          <CardContent className="p-0">
            <TableSkeleton rows={4} />
          </CardContent>
        </Card>
      ) : parcel.error || !p ? (
        <ErrorBox message={parcel.error || "Parcel not found"} />
      ) : (
        <>
          <div className="flex flex-wrap items-center gap-3">
            <h1 className="font-display text-2xl font-extrabold tracking-tight text-foreground">
              {p.tracking_code}
            </h1>
            <StatusBadge state={p.state} label={p.state_label} />
          </div>

          {err && <ErrorBox message={err} />}

          <div className="grid gap-5 lg:grid-cols-3">
            {/* Details + timeline */}
            <div className="space-y-5 lg:col-span-2">
              <Card className="gap-0 py-0 shadow-sm">
                <CardHeader className="border-b p-5">
                  <CardTitle className="font-display text-base font-bold">Details</CardTitle>
                </CardHeader>
                <CardContent className="grid gap-x-8 gap-y-5 p-5 sm:grid-cols-2">
                  <Detail label="Sender" value={p.sender_name} sub={p.sender_phone} />
                  <Detail label="Recipient" value={p.recipient_name} sub={p.recipient_phone} />
                  <Detail
                    label="Delivery"
                    value={p.delivery_type === "door" ? "Door delivery" : "Pickup point"}
                    sub={p.destination_address || undefined}
                  />
                  <Detail
                    label="Declared value"
                    value={p.declared_value ? `KES ${p.declared_value.toLocaleString()}` : "—"}
                    sub={p.created_at ? `Created ${new Date(p.created_at).toLocaleDateString()}` : undefined}
                  />
                </CardContent>
              </Card>

              <Card className="gap-0 py-0 shadow-sm">
                <CardHeader className="border-b p-5">
                  <CardTitle className="font-display text-base font-bold">Tracking history</CardTitle>
                </CardHeader>
                <CardContent className="p-5">
                  {events.loading ? (
                    <p className="text-sm text-muted-foreground">Loading…</p>
                  ) : (events.data?.data?.length ?? 0) === 0 ? (
                    <p className="text-sm text-muted-foreground">No events yet.</p>
                  ) : (
                    <ol className="relative space-y-4 border-l border-border pl-5">
                      {events.data!.data.map((ev) => (
                        <li key={ev.id} className="relative">
                          <span className="absolute -left-[1.45rem] top-1 size-2.5 rounded-full bg-[#3CBD96]" />
                          <p className="text-sm font-medium capitalize text-foreground">
                            {ev.type.replace(/_/g, " ")}
                          </p>
                          {ev.occurred_at && (
                            <p className="text-xs text-muted-foreground">
                              {new Date(ev.occurred_at).toLocaleString()}
                            </p>
                          )}
                        </li>
                      ))}
                    </ol>
                  )}
                </CardContent>
              </Card>
            </div>

            {/* Actions */}
            <Card className="h-fit gap-0 py-0 shadow-sm">
              <CardHeader className="border-b p-5">
                <CardTitle className="font-display text-base font-bold">Update status</CardTitle>
              </CardHeader>
              <CardContent className="space-y-4 p-5">
                {state === "delivered" ? (
                  <div className="flex items-center gap-2 rounded-lg bg-[#E8F7EF] px-4 py-3 text-sm font-medium text-[#1f9d5b]">
                    <ShieldCheck className="size-4" />
                    Delivered &amp; confirmed by code
                  </div>
                ) : (
                  <>
                    {actions.map((a) => (
                      <Button
                        key={a.path}
                        disabled={busy}
                        onClick={() => act(a.path)}
                        className="w-full bg-[#6FCF97] text-white hover:bg-[#5bbf86]"
                      >
                        {busy && <Loader2 className="size-4 animate-spin" />}
                        {a.label}
                      </Button>
                    ))}

                    {inDelivery && (
                      <div className="space-y-3 rounded-xl border border-border bg-muted/40 p-4">
                        <div className="flex items-start gap-2 text-xs text-muted-foreground">
                          <MessageSquareLock className="mt-0.5 size-4 shrink-0 text-[#3CBD96]" />
                          <span>
                            SasaSend sends a one-time code by SMS to the recipient. The courier
                            never sees it — ask the recipient for the code to confirm delivery.
                          </span>
                        </div>

                        <Button
                          variant="outline"
                          disabled={busy}
                          onClick={() => act("otp")}
                          className="w-full"
                        >
                          {busy && <Loader2 className="size-4 animate-spin" />}
                          {codeSent ? "Resend delivery code" : "Send delivery code to recipient"}
                        </Button>
                        {codeSent && (
                          <p className="text-xs font-medium text-[#1f9d5b]">
                            Code sent to {p.recipient_phone}
                          </p>
                        )}

                        <div className="space-y-2 border-t border-border pt-3">
                          <Input
                            value={codeInput}
                            onChange={(e) => setCodeInput(e.target.value)}
                            inputMode="numeric"
                            placeholder="Enter code from recipient"
                            className="text-center font-mono tracking-[0.3em]"
                          />
                          <Button
                            disabled={busy || codeInput.trim().length === 0}
                            onClick={() => act("confirm", { code: codeInput.trim() })}
                            className="w-full bg-[#204945] text-white hover:bg-[#1a3a36]"
                          >
                            {busy && <Loader2 className="size-4 animate-spin" />}
                            Confirm delivery
                          </Button>
                        </div>
                      </div>
                    )}

                    {actions.length === 0 && !inDelivery && (
                      <p className="text-sm text-muted-foreground">No actions available for this state.</p>
                    )}
                  </>
                )}
              </CardContent>
            </Card>
          </div>
        </>
      )}
    </div>
  );
}

function Detail({ label, value, sub }: { label: string; value: string; sub?: string }) {
  return (
    <div>
      <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{label}</p>
      <p className="mt-1 font-medium text-foreground">{value}</p>
      {sub && <p className="text-sm text-muted-foreground">{sub}</p>}
    </div>
  );
}
