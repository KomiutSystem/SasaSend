import type { Metadata } from "next";
import { Anybody, Hanken_Grotesk, JetBrains_Mono } from "next/font/google";
import "./globals.css";

const display = Anybody({
  variable: "--font-display",
  subsets: ["latin"],
  weight: ["400", "700", "800"],
});

const body = Hanken_Grotesk({
  variable: "--font-body",
  subsets: ["latin"],
});

const mono = JetBrains_Mono({
  variable: "--font-mono-code",
  subsets: ["latin"],
  weight: ["400", "500", "700"],
});

export const metadata: Metadata = {
  title: "SasaSend — The delivery OS for Africa",
  description:
    "SasaSend is the platform delivery networks run on. Onboard your matatu SACCO, boda crew or courier — manage parcels, notify both parties by SMS, and track riders live. We're not a courier; we're the rails.",
  metadataBase: new URL("https://sasasend.co"),
  openGraph: {
    title: "SasaSend — The delivery OS for Africa",
    description:
      "Run your delivery network on rails. Parcels, SMS notifications, live GPS tracking and OTP-confirmed handovers — for any operator, anywhere in Africa.",
    type: "website",
  },
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html
      lang="en"
      suppressHydrationWarning
      className={`${display.variable} ${body.variable} ${mono.variable} h-full antialiased`}
    >
      <body suppressHydrationWarning className="min-h-full bg-background font-sans text-foreground">
        <div className="grain-overlay" aria-hidden />
        {children}
      </body>
    </html>
  );
}
