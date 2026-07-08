"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { ArrowLeft, Banknote, Loader2, MessageSquareLock, ShieldCheck, Smartphone } from "lucide-react";
import { ApiError, api, payParcelStk, recordParcelPayment, useApi } from "@/lib/api";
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
  delivery_fee?: number;
  payment_status?: string;
  payment_method?: string | null;
  payment_ref?: string | null;
  paid_at?: string | null;
  state?: string;
  state_label?: string;
  created_at?: string;
};
type Event = { id: number; type: string; occurred_at?: string };

/**
 * Which state-advancing action is available from the current state. The flow is
 * collapsed to a single mid-journey step — "Ready for pickup" — reachable from
 * any pre-delivery state (so legacy parcels in an old intermediate state are
 * never left without a way forward). ready_for_pickup / out_for_delivery show
 * the delivery-confirmation UI instead; delivered is terminal.
 */
function nextActions(state?: string): { label: string; path: string }[] {
  switch (state) {
    case "created":
    case "received_at_origin":
    case "in_transit":
    case "arrived_at_destination":
      return [{ label: "Ready for pickup", path: "ready" }];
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
  // Marking a parcel "ready for pickup" texts the recipient (and references
  // their delivery code), so it must wait until the fee is settled — a fee-free
  // parcel has nothing to pay, a fee-bearing one must be marked paid first.
  const feeSettled = (p?.delivery_fee ?? 0) < 100 || p?.payment_status === "paid";
  const rawActions = nextActions(state);
  const actions = feeSettled ? rawActions : [];
  const needsPayment = !feeSettled && rawActions.length > 0;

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
              {state === "out_for_delivery" && <LiveLocation code={p.tracking_code} />}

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
            <div className="space-y-5">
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
                            The recipient was texted a one-time delivery code with their booking
                            confirmation. Ask them for it to confirm — the courier never sees it.
                          </span>
                        </div>

                        {/* Primary action: enter the code the recipient reads out. */}
                        <div className="space-y-2">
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

                        {/* Secondary: only if the recipient lost the booking code. */}
                        <div className="border-t border-border pt-3 text-center">
                          {codeSent ? (
                            <p className="text-xs font-medium text-[#1f9d5b]">
                              New code sent to {p.recipient_phone}
                            </p>
                          ) : (
                            <button
                              type="button"
                              disabled={busy}
                              onClick={() => act("otp")}
                              className="text-xs font-medium text-muted-foreground underline underline-offset-2 hover:text-foreground disabled:opacity-50"
                            >
                              Recipient lost the code? Resend it
                            </button>
                          )}
                        </div>
                      </div>
                    )}

                    {needsPayment && (
                      <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                        <Banknote className="mt-0.5 size-4 shrink-0" />
                        <span>Take the delivery fee first — mark it paid in the payment box below, then you can set it ready for pickup.</span>
                      </div>
                    )}

                    {actions.length === 0 && !inDelivery && !needsPayment && (
                      <p className="text-sm text-muted-foreground">No actions available for this state.</p>
                    )}
                  </>
                )}
              </CardContent>
            </Card>

            <PaymentCard parcel={p} onChanged={() => setReload((r) => r + 1)} />
            </div>
          </div>
        </>
      )}
    </div>
  );
}

/**
 * Delivery-fee payment: shows the fee + status and settles it one of three
 * ways — an M-Pesa STK prompt (app-initiated), a till payment the customer
 * already made (recorded with its M-Pesa code), or cash.
 */
function PaymentCard({ parcel, onChanged }: { parcel: Parcel; onChanged: () => void }) {
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const [phone, setPhone] = useState(parcel.sender_phone || "");
  const [tillRef, setTillRef] = useState("");
  const [mode, setMode] = useState<"stk" | "till" | "cash" | null>(null);

  const fee = parcel.delivery_fee ?? 0;
  const status = parcel.payment_status ?? "unpaid";
  const pending = status === "pending";

  // While an STK prompt is out, poll for the callback result.
  useEffect(() => {
    if (!pending) return;
    const id = setInterval(onChanged, 4000);
    return () => clearInterval(id);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [pending]);

  function fail(e: unknown) {
    setErr(
      e instanceof ApiError && e.errors
        ? Object.values(e.errors)[0]?.[0] || e.message
        : e instanceof Error
          ? e.message
          : "Payment action failed"
    );
  }

  async function sendStk() {
    setBusy(true);
    setErr(null);
    try {
      await payParcelStk(parcel.tracking_code, { phone });
      setMode(null);
      onChanged();
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  }

  async function record(method: "till" | "cash") {
    setBusy(true);
    setErr(null);
    try {
      await recordParcelPayment(parcel.tracking_code, {
        method,
        ref: method === "till" ? tillRef.trim() : undefined,
      });
      setMode(null);
      onChanged();
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Card className="h-fit gap-0 py-0 shadow-sm">
      <CardHeader className="flex-row items-center justify-between border-b p-5">
        <CardTitle className="font-display text-base font-bold">Payment</CardTitle>
        <span className="text-sm font-semibold text-foreground">
          {fee > 0 ? `KES ${(fee / 100).toLocaleString()}` : "No fee"}
        </span>
      </CardHeader>
      <CardContent className="space-y-3 p-5">
        {status === "paid" ? (
          <div className="rounded-lg bg-[#E8F7EF] px-4 py-3 text-sm font-medium text-[#1f9d5b]">
            <span className="flex items-center gap-2">
              <ShieldCheck className="size-4" />
              Paid via {parcel.payment_method === "stk" ? "M-Pesa (STK)" : parcel.payment_method === "till" ? "M-Pesa till" : "cash"}
            </span>
            {parcel.payment_ref && (
              <span className="mt-1 block font-mono text-xs">{parcel.payment_ref}</span>
            )}
          </div>
        ) : pending ? (
          <div className="flex items-center gap-2 rounded-lg bg-amber-50 px-4 py-3 text-sm font-medium text-amber-700">
            <Loader2 className="size-4 animate-spin" />
            M-Pesa prompt sent — waiting for the payer to enter their PIN…
          </div>
        ) : fee <= 0 ? (
          <p className="text-sm text-muted-foreground">
            No delivery fee set for this parcel.
          </p>
        ) : (
          <>
            {err && <ErrorBox message={err} />}

            {mode === "stk" ? (
              <div className="space-y-2 rounded-xl border border-border bg-muted/40 p-4">
                <p className="text-xs text-muted-foreground">
                  An M-Pesa prompt will pop on this phone for KES {(fee / 100).toLocaleString()}.
                </p>
                <Input value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="07XXXXXXXX" />
                <div className="flex gap-2">
                  <Button size="sm" disabled={busy || !phone.trim()} onClick={sendStk} className="flex-1 bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
                    {busy && <Loader2 className="size-4 animate-spin" />}
                    Send prompt
                  </Button>
                  <Button size="sm" variant="ghost" onClick={() => setMode(null)}>Cancel</Button>
                </div>
              </div>
            ) : mode === "till" ? (
              <div className="space-y-2 rounded-xl border border-border bg-muted/40 p-4">
                <p className="text-xs text-muted-foreground">
                  Customer already paid the branch till? Enter the M-Pesa code from their confirmation SMS.
                </p>
                <Input value={tillRef} onChange={(e) => setTillRef(e.target.value.toUpperCase())} placeholder="e.g. TGH7SK61SV" className="font-mono" />
                <div className="flex gap-2">
                  <Button size="sm" disabled={busy || tillRef.trim().length < 8} onClick={() => record("till")} className="flex-1 bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
                    {busy && <Loader2 className="size-4 animate-spin" />}
                    Record till payment
                  </Button>
                  <Button size="sm" variant="ghost" onClick={() => setMode(null)}>Cancel</Button>
                </div>
              </div>
            ) : mode === "cash" ? (
              <div className="space-y-2 rounded-xl border border-border bg-muted/40 p-4">
                <p className="text-xs text-muted-foreground">
                  Confirm KES {(fee / 100).toLocaleString()} received in cash.
                </p>
                <div className="flex gap-2">
                  <Button size="sm" disabled={busy} onClick={() => record("cash")} className="flex-1 bg-[#204945] text-white hover:bg-[#1a3a36]">
                    {busy && <Loader2 className="size-4 animate-spin" />}
                    Confirm cash received
                  </Button>
                  <Button size="sm" variant="ghost" onClick={() => setMode(null)}>Cancel</Button>
                </div>
              </div>
            ) : (
              <>
                <Button onClick={() => { setErr(null); setMode("stk"); }} className="w-full bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
                  <Smartphone className="size-4" />
                  Send M-Pesa prompt
                </Button>
                <Button variant="outline" onClick={() => { setErr(null); setMode("till"); }} className="w-full">
                  Record till payment
                </Button>
                <Button variant="outline" onClick={() => { setErr(null); setMode("cash"); }} className="w-full">
                  <Banknote className="size-4" />
                  Record cash
                </Button>
              </>
            )}
          </>
        )}
      </CardContent>
    </Card>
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

function timeAgo(iso: string): string {
  const secs = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 1000));
  if (secs < 60) return `${secs}s ago`;
  const mins = Math.round(secs / 60);
  if (mins < 60) return `${mins}m ago`;
  return `${Math.round(mins / 60)}h ago`;
}

type Loc = { lat: number; lng: number; recorded_at: string };

/** Live rider location for an out-for-delivery parcel — polls the public
 *  tracking endpoint every few seconds and renders the latest GPS fix on a map. */
function LiveLocation({ code }: { code: string }) {
  const [loc, setLoc] = useState<Loc | null>(null);
  const [tracking, setTracking] = useState<boolean | null>(null);

  useEffect(() => {
    let active = true;
    async function poll() {
      try {
        const d = await api<{ tracking: boolean; location: Loc | null }>(
          `/api/track/${code}/location`,
        );
        if (!active) return;
        setTracking(d.tracking);
        setLoc(d.location);
      } catch {
        /* transient — keep last fix */
      }
    }
    poll();
    const id = setInterval(poll, 5000);
    return () => {
      active = false;
      clearInterval(id);
    };
  }, [code]);

  if (tracking === false) return null;

  const bbox = loc
    ? `${loc.lng - 0.012},${loc.lat - 0.009},${loc.lng + 0.012},${loc.lat + 0.009}`
    : "";
  const mapSrc = loc
    ? `https://www.openstreetmap.org/export/embed.html?bbox=${bbox}&layer=mapnik&marker=${loc.lat},${loc.lng}`
    : "";

  return (
    <Card className="gap-0 overflow-hidden py-0 shadow-sm">
      <CardHeader className="flex-row items-center justify-between border-b p-5">
        <CardTitle className="flex items-center gap-2 font-display text-base font-bold">
          <span className="relative flex size-2.5">
            <span className="absolute inline-flex size-full animate-ping rounded-full bg-[#6FCF97] opacity-75" />
            <span className="relative inline-flex size-2.5 rounded-full bg-[#3CBD96]" />
          </span>
          Live location
        </CardTitle>
        {loc && (
          <span className="text-xs text-muted-foreground">updated {timeAgo(loc.recorded_at)}</span>
        )}
      </CardHeader>
      <CardContent className="p-0">
        {loc ? (
          <>
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <iframe title="Live rider location" src={mapSrc} className="h-72 w-full border-0" />
            <div className="flex items-center justify-between p-4 text-xs text-muted-foreground">
              <span>
                Rider GPS · {loc.lat.toFixed(5)}, {loc.lng.toFixed(5)}
              </span>
              <a
                className="font-medium text-[#3CBD96] hover:underline"
                href={`https://www.openstreetmap.org/?mlat=${loc.lat}&mlon=${loc.lng}#map=15/${loc.lat}/${loc.lng}`}
                target="_blank"
                rel="noreferrer"
              >
                Open full map
              </a>
            </div>
          </>
        ) : (
          <p className="p-5 text-sm text-muted-foreground">
            Waiting for the rider&apos;s first GPS ping…
          </p>
        )}
      </CardContent>
    </Card>
  );
}
