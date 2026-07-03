# Nicco Movers — Brand Theme

White-label theme for **Nicco Movers Ltd**, SasaSend's first tenant — a Nairobi
matatu SACCO on the Githurai 45 / Thika Road corridor (Ruiru, Juja, Thika).

## The reimagining

Their fleet livery is unmistakable: **vivid red cabs, royal-blue bumpers, crisp
white lettering**. That palette already signals what the SACCO is known for —
energy and movement (red), trust and reliability (blue), clarity and safety
(white). The digital theme keeps that exact identity and gives each colour a job:

- **Nicco Red** — the brand and every primary action (Track, Confirm delivery, Pay).
- **Royal Blue** — links, accents, secondary actions, and the "in-progress" state
  in tracking timelines (movement underway).
- **White / mist** — surfaces and breathing room, so the bold reds and blues lead.

## Tokens

Colours sampled directly from the fleet photo with an image colour picker
(`#D71632` red cab, `#4E6EA1` steel-blue bumper, `#ECF5FC` pale sky). Because
`#4E6EA1` is a touch low-contrast as text on white, blue *text/links/headers* use
the deeper `#34507E`, while `#4E6EA1` carries fills, accents and the "in-transit"
state.

| Token | Hex | Use |
|---|---|---|
| `primary` | `#D71632` | Brand, primary buttons, active highlights |
| `primaryDark` | `#B01228` | Primary hover / pressed |
| `secondary` | `#4E6EA1` | Accents, fills, "in transit" |
| `secondaryDark` | `#34507E` | Blue text/links, headers, footers |
| `ink` | `#0B1220` | Primary text |
| `muted` | `#64748B` | Secondary text |
| `surface` | `#FFFFFF` | Cards, sheets |
| `surfaceMuted` | `#ECF5FC` | Page background (pale sky tint) |
| `line` | `#E2E8F0` | Borders, dividers |
| `success` | `#16A34A` | Delivered / paid |
| `warning` | `#F59E0B` | Pending / attention |
| `danger` | `#DC2626` | Errors, destructive actions |

Radius `14px` · Type `Inter, system-ui, sans-serif` · Wordmark `NICCO MOVERS`.

## Where it lives

These tokens are stored on the Nicco Movers provider row (`brand_color` + the
`theme` JSON) by `database/seeders/NiccoMoversSeeder.php`, and served — unauth —
by `GET /api/tenant/config` resolved from `nicco.sasasend.app`. The Next.js
frontend boots from that endpoint and applies these as CSS variables, so the same
shared dashboard renders in Nicco's brand.

## Preview

Open `docs/brand/nicco-movers.html` in a browser — a self-contained mockup of the
branded login, public tracking page and dashboard shell using these exact tokens.
It's a design artifact (no build step), not the production app.
