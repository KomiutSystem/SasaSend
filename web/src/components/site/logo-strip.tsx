// Customer wordmarks. "Nicco Movers" is a live SasaSend client; the rest are
// placeholder local African brands — swap for real client logos as they sign on.
const PARTNERS = ["Nicco Movers", "M-PESA", "Jumia", "Twiga", "Copia", "Kilimall"];

export function LogoStrip() {
  return (
    <section className="bg-[#E3F9E7]">
      <div className="mx-auto flex max-w-[86rem] flex-wrap items-center justify-center gap-x-10 gap-y-4 px-5 py-7 sm:px-8 lg:flex-nowrap lg:justify-between lg:px-14 xl:px-20">
        {PARTNERS.map((name) => (
          <span
            key={name}
            className="font-display text-lg font-extrabold tracking-tight text-[#204945]/75 transition-colors hover:text-[#204945] sm:text-xl"
          >
            {name}
          </span>
        ))}
      </div>
    </section>
  );
}
