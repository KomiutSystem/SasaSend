"use client";

import { useState, type FormEvent } from "react";
import Link from "next/link";
import { ArrowLeft, CheckCircle2, Loader2, MessageSquareText } from "lucide-react";
import { ApiError, api, useApi } from "@/lib/api";
import { Button, buttonVariants } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { PageHeader } from "@/components/dashboard/ui";
import { cn } from "@/lib/utils";

type PickupPoint = { id: number; name: string; town?: string };

export default function NewParcelPage() {
  const points = useApi<{ data: PickupPoint[] }>("/api/pickup-points");
  const pickupPoints = points.data?.data ?? [];

  const [deliveryType, setDeliveryType] = useState<"pickup" | "door">("pickup");
  const [originId, setOriginId] = useState<string>("");
  const [destId, setDestId] = useState<string>("");
  const [form, setForm] = useState({
    sender_name: "",
    sender_phone: "",
    recipient_name: "",
    recipient_phone: "",
    destination_address: "",
    declared_value: "",
    delivery_fee: "",
  });

  const [status, setStatus] = useState<"idle" | "saving" | "done">("idle");
  const [error, setError] = useState<string | null>(null);
  const [tracking, setTracking] = useState<string>("");
  const [recipientPhone, setRecipientPhone] = useState<string>("");
  // A fee-bearing parcel is announced to the customers only once the delivery
  // fee is paid, so the "SMS sent" confirmation must not claim otherwise.
  const [awaitingPayment, setAwaitingPayment] = useState(false);

  const set = (k: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement>) =>
    setForm((f) => ({ ...f, [k]: e.target.value }));

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    setError(null);
    setStatus("saving");
    try {
      // Backend stores money in minor units (KES ×100). A fee of at least
      // KES 1 is collectable — that's what defers the SMS until payment.
      const feeMinor = form.delivery_fee ? Math.round(Number(form.delivery_fee) * 100) : 0;
      const payload: Record<string, unknown> = {
        sender_name: form.sender_name,
        sender_phone: form.sender_phone,
        recipient_name: form.recipient_name,
        recipient_phone: form.recipient_phone,
        delivery_type: deliveryType,
        origin_pickup_point_id: originId ? Number(originId) : null,
        destination_pickup_point_id: deliveryType === "pickup" && destId ? Number(destId) : null,
        destination_address: deliveryType === "door" ? form.destination_address : null,
        declared_value: form.declared_value ? Number(form.declared_value) : 0,
        delivery_fee: feeMinor,
      };
      const res = await api<{ data: { tracking_code: string } }>("/api/parcels", {
        method: "POST",
        body: JSON.stringify(payload),
      });
      setTracking(res.data.tracking_code);
      setRecipientPhone(form.recipient_phone);
      setAwaitingPayment(feeMinor >= 100);
      setStatus("done");
    } catch (err) {
      const msg =
        err instanceof ApiError && err.errors
          ? Object.values(err.errors)[0]?.[0] || err.message
          : err instanceof Error
            ? err.message
            : "Could not book the delivery";
      setError(msg);
      setStatus("idle");
    }
  }

  if (status === "done") {
    return (
      <div className="mx-auto max-w-lg">
        <Card className="py-0 shadow-sm">
          <CardContent className="p-8 text-center">
            <div className="mx-auto grid size-14 place-items-center rounded-2xl bg-[#E8F7EF] text-[#3CBD96]">
              <CheckCircle2 className="size-7" />
            </div>
            <h1 className="font-display mt-5 text-2xl font-extrabold text-foreground">Delivery booked</h1>
            <p className="mt-2 text-sm text-muted-foreground">Tracking code</p>
            <p className="font-display mt-1 text-3xl font-extrabold tracking-tight text-[#204945]">
              {tracking}
            </p>
            {awaitingPayment ? (
              <div className="mt-5 inline-flex items-center gap-2 rounded-full bg-amber-50 px-4 py-2 text-sm font-medium text-amber-700">
                <MessageSquareText className="size-4" />
                Sender &amp; recipient are texted the tracking code once the delivery fee is paid
              </div>
            ) : (
              <div className="mt-5 inline-flex items-center gap-2 rounded-full bg-[#E8F7EF] px-4 py-2 text-sm font-medium text-[#1f9d5b]">
                <MessageSquareText className="size-4" />
                Tracking code SMS sent to both sender &amp; {recipientPhone}
              </div>
            )}
            <div className="mt-7 flex justify-center gap-3">
              <Button
                variant="outline"
                onClick={() => {
                  setForm({ sender_name: "", sender_phone: "", recipient_name: "", recipient_phone: "", destination_address: "", declared_value: "", delivery_fee: "" });
                  setOriginId("");
                  setDestId("");
                  setAwaitingPayment(false);
                  setStatus("idle");
                }}
              >
                Book another
              </Button>
              <Link
                href={`/dashboard/parcels/${tracking}`}
                className={cn(buttonVariants(), "bg-[#6FCF97] text-white hover:bg-[#5bbf86]")}
              >
                Open parcel &amp; take payment
              </Link>
            </div>
          </CardContent>
        </Card>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-2xl">
      <Link
        href="/dashboard/parcels"
        className="mb-4 inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
      >
        <ArrowLeft className="size-4" />
        Parcels
      </Link>
      <PageHeader title="Book a delivery" subtitle="Create the parcel, then take the delivery fee — the tracking code is texted to both parties once it's paid." />

      {error && (
        <div className="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
          {error}
        </div>
      )}

      <Card className="py-0 shadow-sm">
        <CardContent className="p-6">
          <form onSubmit={onSubmit} className="space-y-8">
            <Section title="Sender">
              <FieldRow>
                <FieldCol label="Full name">
                  <Input required value={form.sender_name} onChange={set("sender_name")} placeholder="Acme Online Shop" />
                </FieldCol>
                <FieldCol label="Phone">
                  <Input required value={form.sender_phone} onChange={set("sender_phone")} placeholder="+254 7xx xxx xxx" />
                </FieldCol>
              </FieldRow>
            </Section>

            <Section title="Recipient">
              <FieldRow>
                <FieldCol label="Full name">
                  <Input required value={form.recipient_name} onChange={set("recipient_name")} placeholder="Jane Wanjiru" />
                </FieldCol>
                <FieldCol label="Phone">
                  <Input required value={form.recipient_phone} onChange={set("recipient_phone")} placeholder="+254 7xx xxx xxx" />
                </FieldCol>
              </FieldRow>
            </Section>

            <Section title="Delivery">
              <div className="grid gap-1.5">
                <Label>Delivery type</Label>
                <div className="grid grid-cols-2 gap-2">
                  {(["pickup", "door"] as const).map((t) => (
                    <button
                      key={t}
                      type="button"
                      onClick={() => setDeliveryType(t)}
                      className={cn(
                        "rounded-lg border px-4 py-2.5 text-sm font-medium capitalize transition-colors",
                        deliveryType === t
                          ? "border-[#6FCF97] bg-[#E8F7EF] text-[#204945]"
                          : "border-input text-muted-foreground hover:bg-muted"
                      )}
                    >
                      {t === "pickup" ? "Pickup point" : "Door delivery"}
                    </button>
                  ))}
                </div>
              </div>

              <FieldRow>
                <FieldCol label="Origin pickup point">
                  <PointSelect value={originId} onChange={setOriginId} points={pickupPoints} placeholder="Select origin" />
                </FieldCol>
                {deliveryType === "pickup" ? (
                  <FieldCol label="Destination pickup point">
                    <PointSelect value={destId} onChange={setDestId} points={pickupPoints} placeholder="Select destination" />
                  </FieldCol>
                ) : (
                  <FieldCol label="Destination address">
                    <Input
                      required
                      value={form.destination_address}
                      onChange={set("destination_address")}
                      placeholder="Westlands, Nairobi"
                    />
                  </FieldCol>
                )}
              </FieldRow>

              <FieldRow>
                <FieldCol label="Delivery fee (KES)">
                  <Input
                    type="number"
                    min={0}
                    value={form.delivery_fee}
                    onChange={set("delivery_fee")}
                    placeholder="e.g. 150"
                  />
                </FieldCol>
                <FieldCol label="Declared value (KES) — optional">
                  <Input
                    type="number"
                    min={0}
                    value={form.declared_value}
                    onChange={set("declared_value")}
                    placeholder="0"
                  />
                </FieldCol>
              </FieldRow>
            </Section>

            <div className="flex items-center justify-end gap-3 border-t pt-6">
              <Link href="/dashboard/parcels" className={buttonVariants({ variant: "outline" })}>
                Cancel
              </Link>
              <Button type="submit" disabled={status === "saving"} className="bg-[#6FCF97] text-white hover:bg-[#5bbf86]">
                {status === "saving" && <Loader2 className="size-4 animate-spin" />}
                {status === "saving" ? "Booking…" : "Book delivery"}
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>
    </div>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div className="space-y-4">
      <h3 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">{title}</h3>
      {children}
    </div>
  );
}
function FieldRow({ children }: { children: React.ReactNode }) {
  return <div className="grid gap-4 sm:grid-cols-2">{children}</div>;
}
function FieldCol({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="grid gap-1.5">
      <Label>{label}</Label>
      {children}
    </div>
  );
}
function PointSelect({
  value,
  onChange,
  points,
  placeholder,
}: {
  value: string;
  onChange: (v: string) => void;
  points: PickupPoint[];
  placeholder: string;
}) {
  return (
    <Select value={value} onValueChange={(v) => onChange(v ?? "")}>
      <SelectTrigger className="w-full">
        <SelectValue placeholder={placeholder} />
      </SelectTrigger>
      <SelectContent>
        {points.map((p) => (
          <SelectItem key={p.id} value={String(p.id)}>
            {p.name}
            {p.town ? ` · ${p.town}` : ""}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
}
