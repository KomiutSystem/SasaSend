# Custom domains

SasaSend serves every tenant on `<subdomain>.sasasend.app` out of the box. A
tenant may additionally bring their own domain (e.g. `track.acme.co.ke`) and
serve their branded frontend from it. This document covers both the tenant-side
DNS steps and the platform-side infrastructure those steps depend on.

## Tenant flow

All endpoints require a `provider-admin` token and act only on that admin's own
provider.

1. **Claim the domain** — `POST /api/tenant/domain` with
   `{ "custom_domain": "track.acme.co.ke" }`. The response contains the two DNS
   records to publish:

   - **CNAME** — point the custom domain at the tenant's platform subdomain:

     ```
     track.acme.co.ke.   CNAME   acme.sasasend.app.
     ```

   - **TXT** — the ownership-proof record. The name is the domain prefixed with
     `_sasasend-verify`, and the value is the per-provider verification token:

     ```
     _sasasend-verify.track.acme.co.ke.   TXT   "<token>"
     ```

   Claiming (or re-claiming) a domain mints a **fresh** token and resets the
   verification state, so the TXT record must always match the latest claim.

2. **Publish both records** at the tenant's DNS provider and wait for
   propagation.

3. **Verify ownership** — `POST /api/tenant/domain/verify`. The platform reads
   the TXT records for `_sasasend-verify.<domain>` and, if the token is present,
   marks the domain verified (`custom_domain_verified_at` is set). The call is
   idempotent: an already-verified domain returns `verified: true`. If the
   record is missing or wrong it returns **422** with the records to publish and
   the domain stays unverified.

4. **Inspect status** — `GET /api/tenant/domain` returns the current domain, the
   `verified` flag, and the records to publish.

5. **Remove** — `DELETE /api/tenant/domain` clears the domain, token and
   verification state.

A custom domain only routes traffic to the tenant **after** it is verified: the
`ResolveTenantFromHost` middleware matches a `custom_domain` host only when
`custom_domain_verified_at` is set. Until then the host resolves to no tenant
(404), which prevents a tenant from pointing a domain they do not control at a
rival's brand.

## Platform infrastructure (not application code)

The application layer only records the claim and verifies ownership. Actually
serving the verified domains is an operations concern:

- **Wildcard DNS** — `*.sasasend.app` must resolve to the platform ingress so
  every tenant subdomain (and the CNAME targets above) reaches the app.

- **TLS for custom domains** — each verified `custom_domain` needs a certificate.
  Because tenants bring arbitrary domains, issue certificates **on demand**
  rather than pre-provisioning them. Two common approaches:

  - **Caddy on-demand TLS**, with the `ask` endpoint gated on a verified
    `custom_domain` row so certificates are only issued for domains we have
    confirmed the tenant owns. This is the recommended default.
  - A **cert manager** (e.g. cert-manager / ACME automation) driven off the set
    of verified `custom_domain` rows, issuing/renewing a certificate per domain.

  In both cases the issuance allow-list MUST be keyed off
  `custom_domain_verified_at IS NOT NULL` to avoid minting certificates for
  unproven claims.

- **Apex (root) domains** — a CNAME cannot sit on a bare apex (`acme.co.ke`).
  Tenants who want their apex must use a CNAME-flattening / ALIAS record at their
  DNS provider, or point an A/AAAA record at the platform ingress IPs. Prefer a
  `track.` / `www.` subdomain where possible.
