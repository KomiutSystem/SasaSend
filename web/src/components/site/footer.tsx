import { Logo } from "./logo";

const COLUMNS = [
  {
    title: "Product",
    links: ["How it works", "Features", "Live tracking", "Pricing", "API docs"],
  },
  {
    title: "Operators",
    links: ["Matatu SACCOs", "Boda networks", "Couriers", "Onboarding"],
  },
  {
    title: "Company",
    links: ["About", "Careers", "Contact", "Status"],
  },
];

export function Footer() {
  return (
    <footer className="border-t border-border bg-sand/50">
      <div className="mx-auto max-w-7xl px-5 py-16 md:px-8">
        <div className="grid gap-12 lg:grid-cols-[1.4fr_1fr_1fr_1fr]">
          <div className="max-w-xs">
            <Logo />
            <p className="mt-4 text-sm leading-relaxed text-muted-foreground">
              The delivery operating system for Africa. Built in Nairobi, made to travel.
            </p>
          </div>

          {COLUMNS.map((c) => (
            <div key={c.title}>
              <h4 className="font-mono text-xs uppercase tracking-widest text-muted-foreground">
                {c.title}
              </h4>
              <ul className="mt-4 space-y-3">
                {c.links.map((l) => (
                  <li key={l}>
                    <a
                      href="#"
                      className="text-sm text-foreground/80 transition-colors hover:text-amber"
                    >
                      {l}
                    </a>
                  </li>
                ))}
              </ul>
            </div>
          ))}
        </div>

        <div className="mt-14 flex flex-col items-start justify-between gap-4 border-t border-border pt-6 text-sm text-muted-foreground sm:flex-row sm:items-center">
          <p>© {new Date().getFullYear()} SasaSend. All rights reserved.</p>
          <div className="flex items-center gap-6">
            <a href="#" className="hover:text-foreground">Privacy</a>
            <a href="#" className="hover:text-foreground">Terms</a>
            <span className="inline-flex items-center gap-2 font-mono text-xs">
              <span className="size-2 rounded-full bg-leaf" />
              All systems operational
            </span>
          </div>
        </div>
      </div>
    </footer>
  );
}
