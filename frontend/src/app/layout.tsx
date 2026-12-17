import type { Metadata } from "next";
import { Bricolage_Grotesque, Cairo, Manrope } from "next/font/google";
import "./globals.css";
import { AppProviders } from "@/shared/providers/AppProviders";

const manrope = Manrope({
  variable: "--font-manrope",
  subsets: ["latin"],
  weight: ["400", "500", "600", "700", "800"],
});

const bricolage = Bricolage_Grotesque({
  variable: "--font-bricolage",
  subsets: ["latin"],
  weight: ["600", "700", "800"],
});

const cairo = Cairo({
  variable: "--font-cairo",
  subsets: ["arabic", "latin"],
  weight: ["400", "600", "700", "800"],
});

export const metadata: Metadata = {
  title: "Mercato — Multi-Tenant Commerce SaaS & B2B Platform",
  description:
    "Curated hardware, editorial commerce, multi-tenant merchant storefronts, and B2B corporate workspaces powered by Laravel 12 Modular Monolith + PostgreSQL RLS + Next.js App Router.",
};

export default function RootLayout({
  children,
}: Readonly<{ children: React.ReactNode }>) {
  return (
    <html
      lang="en"
      dir="ltr"
      suppressHydrationWarning
      className={`${manrope.variable} ${bricolage.variable} ${cairo.variable} h-full antialiased`}
    >
      <body className="min-h-full bg-canvas text-ink flex flex-col">
        <AppProviders>{children}</AppProviders>
      </body>
    </html>
  );
}
