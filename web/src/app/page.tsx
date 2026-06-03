import { SiteNav } from "@/components/site/site-nav";
import { Hero } from "@/components/site/hero";
import { LogoStrip } from "@/components/site/logo-strip";

export default function Home() {
  return (
    <>
      <SiteNav />
      <main>
        <Hero />
        <LogoStrip />
      </main>
    </>
  );
}
