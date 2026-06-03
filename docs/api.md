# SasaSend V1 — REST API Reference

**Base URL:** `https://<host>/api`
**Format:** All requests and responses are JSON.
**Authentication:** Sanctum token (`Authorization: Bearer <token>`).
**Errors:** All error responses follow the Laravel JSON envelope:
  `{ "message": "...", "errors": { "field": ["reason"] } }` (422) or
  `{ "message": "..." }` (401 / 403 / 404 / 500).

---

## Authentication

### Login

```
POST /auth/login
```

**Auth:** None

**Request body:**
```json
{
  "email": "admin@example.com",
  "password": "secret"
}
```

**Response 200:**
```json
{
  "token": "<sanctum-token>",
  "user": {
    "id": 1,
    "name": "Alice",
    "email": "alice@example.com",
    "provider_id": 42,
    "roles": ["provider-admin"]
  }
}
```

---

### Logout

```
POST /auth/logout
```

**Auth:** `Bearer <token>` (auth:sanctum)

**Response 200:**
```json
{ "message": "Logged out." }
```

---

### Current user

```
GET /me
```

**Auth:** `Bearer <token>` (auth:sanctum)

**Response 200:**
```json
{
  "id": 1,
  "name": "Alice",
  "email": "alice@example.com",
  "provider_id": 42,
  "roles": ["provider-admin"]
}
```

---

## Super-admin — Providers

All `/admin/*` routes require role `super-admin`.

### List providers

```
GET /admin/providers
```

**Auth:** Bearer + role:super-admin

**Response 200:**
```json
{
  "data": [
    {
      "id": 1,
      "name": "Swift Courier",
      "slug": "swift-courier",
      "country": "KE",
      "currency": "KES",
      "status": "active",
      "subscription_plan_id": 2,
      "created_at": "2026-06-01T00:00:00+00:00"
    }
  ],
  "links": {},
  "meta": {}
}
```

---

### Create provider

```
POST /admin/providers
```

**Auth:** Bearer + role:super-admin

**Request body:**
```json
{
  "name": "Swift Courier",
  "slug": "swift-courier",
  "country": "KE",
  "currency": "KES",
  "status": "active",
  "subscription_plan_id": 2,
  "sms_shortcode": "22123",
  "sms_partner_id": "101",
  "sms_apikey": "key-xyz",
  "sms_sender": "SWIFT"
}
```

**Response 201:** Provider resource.

---

### Show provider

```
GET /admin/providers/{id}
```

**Auth:** Bearer + role:super-admin

**Response 200:** Provider resource.

---

### Update provider

```
PUT /admin/providers/{id}
PATCH /admin/providers/{id}
```

**Auth:** Bearer + role:super-admin

**Request body:** Any subset of provider fields.

**Response 200:** Updated provider resource.

---

### Delete provider

```
DELETE /admin/providers/{id}
```

**Auth:** Bearer + role:super-admin

**Response 204:** No content.

---

## Super-admin — Subscription Plans

### List plans

```
GET /admin/plans
```

**Auth:** Bearer + role:super-admin

**Response 200:**
```json
{
  "data": [
    {
      "id": 1,
      "name": "Starter",
      "monthly_price": 500000,
      "currency": "KES",
      "parcel_quota": 1000,
      "overage_unit_price": 5000
    }
  ]
}
```

Note: `monthly_price` and `overage_unit_price` are **integer minor units** (e.g. 500000 = KES 5,000.00).

---

### Create plan

```
POST /admin/plans
```

**Auth:** Bearer + role:super-admin

**Request body:**
```json
{
  "name": "Starter",
  "monthly_price": 500000,
  "currency": "KES",
  "parcel_quota": 1000,
  "overage_unit_price": 5000
}
```

**Response 201:** Plan resource.

---

### Show / Update / Delete plan

```
GET    /admin/plans/{id}
PUT    /admin/plans/{id}
PATCH  /admin/plans/{id}
DELETE /admin/plans/{id}
```

**Auth:** Bearer + role:super-admin

---

## Super-admin — Subscriptions

### List subscriptions

```
GET /admin/subscriptions
```

**Auth:** Bearer + role:super-admin

**Response 200:**
```json
{
  "data": [
    {
      "id": 1,
      "provider_id": 42,
      "plan_id": 2,
      "period_start": "2026-06-01",
      "period_end": "2026-06-30",
      "status": "active"
    }
  ]
}
```

---

### Create / Show / Update / Delete subscription

```
POST   /admin/subscriptions
GET    /admin/subscriptions/{id}
PUT    /admin/subscriptions/{id}
PATCH  /admin/subscriptions/{id}
DELETE /admin/subscriptions/{id}
```

**Auth:** Bearer + role:super-admin

---

## Pickup Points

Tenant-scoped. All requests must be authenticated and belong to the provider.

### List pickup points

```
GET /pickup-points
```

**Auth:** Bearer + tenant (auth:sanctum + tenant middleware)
**Roles:** provider-admin, agent

**Response 200:**
```json
{
  "data": [
    {
      "id": 1,
      "provider_id": 42,
      "name": "CBD Branch",
      "country": "KE",
      "county": "Nairobi",
      "town": "Nairobi",
      "address": "Moi Avenue, Shop 5",
      "lat": -1.286389,
      "lng": 36.817223,
      "contact_phone": "+254712345678",
      "operating_hours": "Mon-Fri 08:00-18:00",
      "status": "active"
    }
  ]
}
```

---

### Create pickup point

```
POST /pickup-points
```

**Auth:** Bearer + tenant
**Roles:** provider-admin

**Request body:**
```json
{
  "name": "CBD Branch",
  "country": "KE",
  "county": "Nairobi",
  "town": "Nairobi",
  "address": "Moi Avenue, Shop 5",
  "lat": -1.286389,
  "lng": 36.817223,
  "contact_phone": "+254712345678",
  "operating_hours": "Mon-Fri 08:00-18:00",
  "status": "active"
}
```

**Response 201:** PickupPoint resource.

---

### Show / Update / Delete pickup point

```
GET    /pickup-points/{id}
PUT    /pickup-points/{id}
PATCH  /pickup-points/{id}
DELETE /pickup-points/{id}
```

**Auth:** Bearer + tenant
**Roles:** Show: provider-admin, agent. Update/Delete: provider-admin.

---

## Riders

Tenant-scoped.

### List riders

```
GET /riders
```

**Auth:** Bearer + tenant
**Roles:** provider-admin, agent

**Response 200:**
```json
{
  "data": [
    {
      "id": 1,
      "provider_id": 42,
      "name": "James Mwangi",
      "phone": "+254722334455",
      "status": "active"
    }
  ]
}
```

---

### Create rider

```
POST /riders
```

**Auth:** Bearer + tenant
**Roles:** provider-admin

**Request body:**
```json
{
  "name": "James Mwangi",
  "phone": "+254722334455",
  "status": "active"
}
```

**Response 201:** Rider resource.

---

### Show / Update / Delete rider

```
GET    /riders/{id}
PUT    /riders/{id}
PATCH  /riders/{id}
DELETE /riders/{id}
```

**Auth:** Bearer + tenant
**Roles:** Show: provider-admin, agent. Update/Delete: provider-admin.

---

## Parcels

Tenant-scoped. Parcels are keyed by their `tracking_code` (e.g. `SS-ABCD1234`) in action endpoints.

### List parcels

```
GET /parcels
```

**Auth:** Bearer + tenant
**Roles:** provider-admin, agent

**Query parameters:**

| Param   | Type   | Description                      |
|---------|--------|----------------------------------|
| `state` | string | Filter by parcel state (optional)|

**Response 200:**
```json
{
  "data": [
    {
      "id": 1,
      "tracking_code": "SS-ABCD1234",
      "sender_name": "Alice Njeri",
      "sender_phone": "+254711000001",
      "recipient_name": "Bob Otieno",
      "recipient_phone": "+254722000002",
      "origin_pickup_point_id": 1,
      "delivery_type": "pickup",
      "destination_pickup_point_id": 2,
      "destination_address": null,
      "declared_value": 5000,
      "state": "created",
      "state_label": "Created",
      "current_holder_type": null,
      "current_holder_id": null,
      "provider_id": 42,
      "created_at": "2026-06-04T08:00:00+00:00",
      "updated_at": "2026-06-04T08:00:00+00:00"
    }
  ]
}
```

---

### Create parcel

```
POST /parcels
```

**Auth:** Bearer + tenant
**Roles:** provider-admin, agent

**Request body:**
```json
{
  "sender_name": "Alice Njeri",
  "sender_phone": "+254711000001",
  "recipient_name": "Bob Otieno",
  "recipient_phone": "+254722000002",
  "origin_pickup_point_id": 1,
  "delivery_type": "pickup",
  "destination_pickup_point_id": 2,
  "destination_address": null,
  "declared_value": 5000
}
```

`delivery_type` is `"pickup"` or `"door"`. For `"door"` deliveries, `destination_address` is required; for `"pickup"`, `destination_pickup_point_id` is required.

**Response 201:** Parcel resource with generated `tracking_code`.

---

### Show parcel

```
GET /parcels/{code}
```

**Auth:** Bearer + tenant
**Roles:** provider-admin, agent, rider

**Response 200:** Parcel resource.

---

### Update parcel

```
PUT   /parcels/{code}
PATCH /parcels/{code}
```

**Auth:** Bearer + tenant
**Roles:** provider-admin

**Response 200:** Updated parcel resource.

---

### Delete parcel

```
DELETE /parcels/{code}
```

**Auth:** Bearer + tenant
**Roles:** provider-admin

**Response 204:** No content.

---

## Parcel State Transitions

Each action below triggers a state machine transition and appends a tracking event. Illegal transitions return **422**.

### Parcel lifecycle states

| State                   | Label                  | Terminal? |
|-------------------------|------------------------|-----------|
| `created`               | Created                | No        |
| `received_at_origin`    | Received at Origin     | No        |
| `in_transit`            | In Transit             | No        |
| `arrived_at_destination`| Arrived at Destination | No        |
| `ready_for_pickup`      | Ready for Pickup       | No        |
| `out_for_delivery`      | Out for Delivery       | No        |
| `delivered`             | Delivered              | Yes       |
| `returned`              | Returned               | Yes       |
| `lost`                  | Lost                   | Yes       |
| `cancelled`             | Cancelled              | Yes       |

### Receive at origin

```
POST /parcels/{code}/receive
```

**Auth:** Bearer + tenant
**Roles:** agent, provider-admin
**Transition:** `created` → `received_at_origin`

**Response 200:** Updated parcel resource.

---

### Handover to transit

```
POST /parcels/{code}/handover
```

**Auth:** Bearer + tenant
**Roles:** agent, provider-admin
**Transition:** `received_at_origin` → `in_transit`

**Response 200:** Updated parcel resource.

---

### Arrive at destination

```
POST /parcels/{code}/arrive
```

**Auth:** Bearer + tenant
**Roles:** agent, provider-admin
**Transition:** `in_transit` → `arrived_at_destination`

**Response 200:** Updated parcel resource.

---

### Mark ready for pickup

```
POST /parcels/{code}/ready
```

**Auth:** Bearer + tenant
**Roles:** agent, provider-admin
**Transition:** `arrived_at_destination` → `ready_for_pickup`
**Side effect:** Issues an OTP SMS to the recipient.

**Response 200:** Updated parcel resource.

---

### Dispatch for door delivery

```
POST /parcels/{code}/dispatch
```

**Auth:** Bearer + tenant
**Roles:** agent, provider-admin
**Transition:** `arrived_at_destination` → `out_for_delivery`
**Side effect:** Issues an OTP SMS to the recipient.

**Response 200:** Updated parcel resource.

---

## OTP — Issue and Confirm Delivery

### Issue OTP

```
POST /parcels/{code}/otp
```

**Auth:** Bearer + tenant
**Roles:** agent, provider-admin

Generates a numeric OTP, stores the hash, and sends an SMS to the recipient's phone. The parcel must be in `ready_for_pickup` or `out_for_delivery` state.

**Response 200:**
```json
{ "message": "OTP sent to recipient." }
```

---

### Confirm delivery (OTP verification)

```
POST /parcels/{code}/confirm
```

**Auth:** Bearer + tenant
**Roles:** agent, rider

Verifies the OTP provided by the recipient. On success, transitions the parcel to `delivered`.

**Request body:**
```json
{ "code": "482910" }
```

**Response 200:** Updated parcel resource with `state: "delivered"`.

**Error responses:**
- `422` — wrong code, expired OTP, or attempt limit exceeded.
- `422` — parcel not in a confirmable state.

---

## Tracking Event Timeline (authenticated)

```
GET /parcels/{code}/events
```

**Auth:** Bearer + tenant
**Roles:** provider-admin, agent, rider

Returns the full chain-of-custody timeline including internal actor identities.

**Response 200:**
```json
{
  "data": [
    {
      "id": 1,
      "parcel_id": 10,
      "type": "parcel_created",
      "actor_type": "App\\Models\\User",
      "actor_id": 5,
      "location": null,
      "note": null,
      "occurred_at": "2026-06-04T08:00:00+00:00",
      "created_at": "2026-06-04T08:00:00+00:00"
    }
  ]
}
```

---

## Parcel Legs

Tenant-scoped. Represents each physical leg of a parcel's journey (rider, matatu, bus).

### List legs for a parcel

```
GET /parcels/{code}/legs
```

**Auth:** Bearer + tenant
**Roles:** provider-admin, agent

---

### Create leg

```
POST /parcels/{code}/legs
```

**Auth:** Bearer + tenant
**Roles:** provider-admin, agent

**Request body:**
```json
{
  "sequence": 1,
  "leg_type": "rider",
  "from_location": "Nairobi CBD",
  "to_location": "Westlands",
  "carrier_reference": "RIDER-007",
  "status": "pending"
}
```

`leg_type` is one of `"rider"`, `"matatu"`, `"bus"`.

**Response 201:** ParcelLeg resource.

---

### Show / Update / Delete leg

```
GET    /parcel-legs/{id}
PUT    /parcel-legs/{id}
PATCH  /parcel-legs/{id}
DELETE /parcel-legs/{id}
```

**Auth:** Bearer + tenant
**Roles:** provider-admin, agent, rider (show); provider-admin (update/delete).

---

## SMS

### List SMS messages

```
GET /sms
```

**Auth:** Bearer + tenant
**Roles:** provider-admin

Returns SMS log for the current provider.

**Response 200:**
```json
{
  "data": [
    {
      "id": 1,
      "provider_id": 42,
      "to": "+254722000002",
      "body": "Your OTP is 482910. Valid for 10 minutes.",
      "gateway_message_id": "MSG-XYZ",
      "status": "sent",
      "dlr_status": "DeliveredToTerminal",
      "cost": 200,
      "sent_at": "2026-06-04T08:05:00+00:00"
    }
  ]
}
```

---

## Billing

### Current usage meter

```
GET /billing/usage
```

**Auth:** Bearer + tenant
**Roles:** provider-admin

Returns parcel and SMS counts for the current billing period.

**Response 200:**
```json
{
  "data": {
    "provider_id": 42,
    "period": "2026-06",
    "parcels_count": 243,
    "sms_count": 490,
    "parcel_quota": 1000,
    "overage_parcels": 0,
    "overage_unit_price": 5000
  }
}
```

---

### List invoices

```
GET /billing/invoices
```

**Auth:** Bearer + tenant
**Roles:** provider-admin

**Response 200:**
```json
{
  "data": [
    {
      "id": 1,
      "provider_id": 42,
      "period": "2026-05",
      "subscription_amount": 500000,
      "overage_amount": 0,
      "total": 500000,
      "currency": "KES",
      "status": "paid"
    }
  ]
}
```

Note: all monetary amounts are integer **minor units** (e.g. 500000 = KES 5,000.00).

---

## Public Tracking

### Track a parcel

```
GET /track/{code}
```

**Auth:** None (public, no token required)

Looks up a parcel by its tracking code and returns a **PII-safe** summary:
- Sender and recipient names are **masked** (first character + asterisks, e.g. `"John Doe"` → `"J*** D**"`).
- Sender and recipient phone numbers are **never included**.
- Internal actor identities are **never included** in event records.

**Path parameter:**

| Param  | Type   | Description                  |
|--------|--------|------------------------------|
| `code` | string | Parcel tracking code (e.g. `SS-ABCD1234`) |

**Response 200:**
```json
{
  "data": {
    "tracking_code": "SS-ABCD1234",
    "state": "in_transit",
    "state_label": "In Transit",
    "delivery_type": "pickup",
    "sender_name": "A**** N****",
    "recipient_name": "B** O*****",
    "created_at": "2026-06-04T08:00:00+00:00",
    "updated_at": "2026-06-04T10:30:00+00:00",
    "events": [
      {
        "type": "parcel_created",
        "location": null,
        "note": null,
        "occurred_at": "2026-06-04T08:00:00+00:00"
      },
      {
        "type": "state_changed",
        "location": "Nairobi Hub",
        "note": "Parcel handed to transit carrier",
        "occurred_at": "2026-06-04T10:30:00+00:00"
      }
    ]
  }
}
```

**Response 404:**
```json
{ "message": "No query results for model [App\\Models\\Parcel]." }
```

---

## Error Reference

| HTTP Status | Meaning                                                                 |
|-------------|-------------------------------------------------------------------------|
| 200         | OK                                                                      |
| 201         | Created                                                                 |
| 204         | No Content (successful delete)                                          |
| 401         | Unauthenticated — missing or invalid token                              |
| 403         | Forbidden — authenticated but not authorized (wrong role / wrong tenant)|
| 404         | Not Found — resource does not exist (or scoped out by tenancy)          |
| 422         | Unprocessable Entity — validation failure or illegal state transition   |
| 500         | Server Error                                                            |

All `4xx`/`5xx` responses follow the envelope:
```json
{
  "message": "Human-readable description.",
  "errors": {
    "field_name": ["Validation rule that failed."]
  }
}
```
The `errors` key is present only on **422** responses from FormRequest validation.

---

## Notes

- **Money** is always stored and returned as **integer minor units** (no floats, no decimals). The currency field on the provider/plan determines the ISO-4217 code to display.
- **Phone numbers** are stored and returned in E.164 format (e.g. `+254712345678`). Submit phone numbers in E.164 or national format; the API normalizes to E.164.
- **Tracking codes** are auto-generated on parcel creation in the format `SS-XXXXXXXX` (8 uppercase alphanumeric characters). They are globally unique across all tenants.
- **Tenant isolation** is enforced at three layers: global query scope, policies, and request validation. Provider A can never read or write Provider B's data via the authenticated API.
- **Public tracking** (`GET /track/{code}`) deliberately crosses tenant boundaries because tracking codes are unique — a recipient does not need to know which provider they belong to.
- **SMS notifications** are sent to **both** the sender and recipient (via the provider's own Advanta credentials, queued) on these events: parcel **created**, marked **ready for pickup** (`/ready`), and **out for delivery** (`/dispatch`); plus the **OTP** to the recipient at confirmation time. Notifications are best-effort — a gateway failure is logged and never fails the underlying operation — and only fire on a real state change (idempotent re-calls send nothing). A queue worker (`php artisan queue:work`) must be running for delivery.

---

## Real-time rider tracking (V1.1)

Live GPS tracking of the rider while a parcel is **out for delivery**. Position is
exposed/broadcast **only** while `state = out_for_delivery`, and the broadcast payload never
carries the rider's identity or phone.

Transport: **Pusher** (set `PUSHER_APP_*` + `BROADCAST_CONNECTION=pusher`). Broadcasts are
queued, so run a queue worker (`php artisan queue:work`) for live updates. The frontend
subscribes with Laravel Echo to the public channel **`parcel.{trackingCode}`**, event
**`location.updated`**, payload `{ lat, lng, recorded_at }`.

### Assign a rider (provider staff)
`POST /api/parcels/{code}/assign-rider` — auth: `auth:sanctum` + `tenant`; role: provider-admin / agent.

Request: `{ "rider_id": 12 }`

Response `201`:
```json
{
  "data": {
    "tracking_code": "SS-AB12CD34",
    "assigned_rider_id": 12,
    "delivery_token": "<48-char opaque token>",
    "rider_link": "https://your-host/rider/<delivery_token>"
  },
  "message": "Rider assigned. Share the rider_link so the rider can stream their location."
}
```
Share `rider_link` with the rider (e.g. by SMS). Opening it loads the minimal rider PWA
(`GET /rider/{token}`) which streams GPS using the browser Geolocation API.

### Rider posts a GPS ping (no login — token is the capability)
`POST /api/rider/{token}/location` — public, rate-limited (`throttle:120,1`).

Request: `{ "lat": -1.2921, "lng": 36.8219, "accuracy": 5.0 }`
- `201 { "status": "ok" }` on success (ping stored + `RiderLocationUpdated` broadcast).
- `422` if the parcel is not currently out for delivery.
- `404` for an unknown token.

### Public latest position (poll fallback / initial map center)
`GET /api/track/{code}/location` — public, no auth.

While out for delivery:
```json
{ "tracking": true, "state": "out_for_delivery", "channel": "parcel.SS-AB12CD34",
  "location": { "lat": -1.30, "lng": 36.82, "recorded_at": "2026-06-05T10:15:00+00:00" } }
```
Otherwise: `{ "tracking": false, "state": "delivered", "location": null }`.
