import { cn } from "@/lib/utils";

export function Logo({ className, light = false }: { className?: string; light?: boolean }) {
  return (
    <span className={cn("inline-flex items-center gap-2.5", className)}>
      <span className="relative grid size-8 place-items-center rounded-[10px] bg-amber text-primary-foreground shadow-[0_6px_20px_-6px_rgba(255,106,43,0.8)]">
        <svg viewBox="0 0 24 24" className="size-5" fill="none" aria-hidden>
          {/* a parcel + a route dart */}
          <path
            d="M4 14.5 12 18l8-3.5"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
            opacity="0.55"
          />
          <path
            d="M3.5 9.5 12 13l8.5-3.5L12 6 3.5 9.5Z"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinejoin="round"
          />
          <path
            d="M12 13v5"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
          />
        </svg>
      </span>
      <span
        className={cn(
          "font-display text-[1.35rem] font-bold leading-none tracking-tight",
          light ? "text-cream" : "text-foreground"
        )}
      >
        sasa<span className="text-amber">send</span>
      </span>
    </span>
  );
}
