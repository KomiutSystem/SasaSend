import { cn } from "@/lib/utils";

const ROUTE = "M58 232 C 120 210, 120 150, 188 150 S 280 120, 300 70";

/**
 * Stylised "live tracking" city map: a rider marker animates along a route
 * from origin to destination. Pure SVG/SMIL + CSS — no JS required.
 */
export function LiveMap({ className }: { className?: string }) {
  return (
    <div className={cn("relative bg-[#f4eede]", className)}>
      <svg viewBox="0 0 360 300" className="h-full w-full">
        <defs>
          <pattern id="map-grid" width="30" height="30" patternUnits="userSpaceOnUse">
            <path d="M30 0H0V30" fill="none" stroke="rgba(24,20,16,0.06)" strokeWidth="1" />
          </pattern>
          <linearGradient id="routeGrad" x1="0" y1="1" x2="1" y2="0">
            <stop offset="0" stopColor="#ef5a1e" />
            <stop offset="1" stopColor="#2fa84f" />
          </linearGradient>
        </defs>
        <rect width="360" height="300" fill="url(#map-grid)" />

        {/* faux roads / blocks for texture */}
        <g stroke="rgba(24,20,16,0.08)" strokeWidth="6" fill="none">
          <path d="M-10 90 H370" />
          <path d="M120 -10 V310" />
          <path d="M250 -10 V310" />
          <path d="M-10 200 H370" />
        </g>
        <g fill="rgba(24,20,16,0.04)">
          <rect x="135" y="105" width="100" height="80" rx="4" />
          <rect x="20" y="105" width="85" height="80" rx="4" />
          <rect x="265" y="105" width="80" height="80" rx="4" />
        </g>

        {/* route base + animated dashes */}
        <path d={ROUTE} fill="none" stroke="rgba(239,90,30,0.25)" strokeWidth="4" strokeLinecap="round" />
        <path
          id="route"
          d={ROUTE}
          fill="none"
          stroke="url(#routeGrad)"
          strokeWidth="3"
          strokeLinecap="round"
          className="route-dash"
        />

        {/* origin pin */}
        <circle cx="58" cy="232" r="7" fill="#ffffff" stroke="#ef5a1e" strokeWidth="3" />
        {/* destination flag */}
        <g>
          <circle cx="300" cy="70" r="11" fill="#2fa84f" />
          <path d="M300 70 v-13 h9 l-3 4 3 4 h-9" fill="#ffffff" />
        </g>

        {/* moving rider */}
        <g>
          <circle r="9" fill="#ef5a1e" opacity="0.3">
            <animateMotion dur="16s" repeatCount="indefinite" rotate="auto">
              <mpath href="#route" />
            </animateMotion>
          </circle>
          <circle r="5" fill="#ef5a1e" stroke="#ffffff" strokeWidth="2">
            <animateMotion dur="16s" repeatCount="indefinite" rotate="auto">
              <mpath href="#route" />
            </animateMotion>
          </circle>
        </g>
      </svg>

      {/* overlay chips */}
      <div className="absolute left-3 top-3 flex items-center gap-2 rounded-full border border-border bg-white/85 px-2.5 py-1 backdrop-blur">
        <span className="relative flex size-2">
          <span className="pulse-ring absolute inline-flex size-2 rounded-full bg-leaf" />
          <span className="relative inline-flex size-2 rounded-full bg-leaf" />
        </span>
        <span className="font-mono text-[11px] uppercase tracking-widest text-leaf">Live</span>
      </div>

      <div className="absolute bottom-3 left-3 rounded-lg border border-border bg-white/85 px-2.5 py-1.5 backdrop-blur">
        <p className="text-[10px] uppercase tracking-wide text-muted-foreground">Origin</p>
        <p className="text-xs font-medium">Nairobi CBD</p>
      </div>
      <div className="absolute bottom-3 right-3 rounded-lg border border-border bg-white/85 px-2.5 py-1.5 text-right backdrop-blur">
        <p className="text-[10px] uppercase tracking-wide text-muted-foreground">Destination</p>
        <p className="text-xs font-medium">Westlands</p>
      </div>
    </div>
  );
}
