import { NextResponse, type NextRequest } from "next/server";

/**
 * White-label host routing.
 *
 * One Next.js app serves every tenant. On a tenant-addressed host, the two
 * PUBLIC doors map onto that tenant's pages:
 *
 *   niccomoversparcels.co.ke/        → /niccomoversparcels.co.ke        (landing)
 *   niccomoversparcels.co.ke/login   → /niccomoversparcels.co.ke/login  (staff door)
 *   nicco.sasasend.app/              → /nicco                           (landing)
 *   nicco.sasasend.app/login         → /nicco/login                     (staff door)
 *
 * The bare Railway preview host (…​.up.railway.app) has no custom domain yet,
 * so it falls back to DEFAULT_TENANT — handy for previewing a client before
 * DNS is pointed. Set DEFAULT_TENANT="" to serve the platform there instead.
 *
 * Everything else (/dashboard, /console, assets) is host-agnostic and passes
 * through untouched. The /[tenant] pages resolve branding via
 * /api/tenant/config?tenant=, which accepts a subdomain label or a VERIFIED
 * custom domain. Path addressing (/nicco) keeps working everywhere.
 */

const PLATFORM_DOMAIN = process.env.NEXT_PUBLIC_PLATFORM_DOMAIN || "sasasend.app";
const PLATFORM_HOSTS = new Set(["localhost", "127.0.0.1", PLATFORM_DOMAIN, `www.${PLATFORM_DOMAIN}`]);
const RESERVED_LABELS = new Set(["www", "api", "admin", "console"]);
const DEFAULT_TENANT = process.env.DEFAULT_TENANT?.trim(); // e.g. "nicco"

/**
 * The tenant a host addresses, or null for platform (or a passthrough) hosts.
 */
function tenantForHost(host: string): string | null {
  if (!host || PLATFORM_HOSTS.has(host)) {
    return null; // platform pages
  }

  // Bare Railway preview URL (no custom domain attached) → the default tenant.
  if (DEFAULT_TENANT && host.endsWith(".railway.app")) {
    return DEFAULT_TENANT;
  }

  // "<label>.<platform>" → the label.
  if (host.endsWith(`.${PLATFORM_DOMAIN}`)) {
    const label = host.slice(0, -(PLATFORM_DOMAIN.length + 1));
    if (!label || label.includes(".") || RESERVED_LABELS.has(label)) {
      return null;
    }
    return label;
  }

  // Anything else is a custom domain; the API resolves it by custom_domain.
  return host;
}

export function middleware(req: NextRequest) {
  const host = (req.headers.get("host") ?? "").split(":")[0].toLowerCase();
  const tenant = tenantForHost(host);

  if (!tenant) {
    return NextResponse.next();
  }

  const url = req.nextUrl.clone();

  if (url.pathname === "/") {
    url.pathname = `/${tenant}`;
    return NextResponse.rewrite(url);
  }

  if (url.pathname === "/login") {
    url.pathname = `/${tenant}/login`;
    return NextResponse.rewrite(url);
  }

  return NextResponse.next();
}

export const config = {
  matcher: ["/", "/login"],
};
