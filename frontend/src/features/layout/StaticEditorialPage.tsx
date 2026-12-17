import Link from "next/link";

const PAGES: Record<string, { title: string; subtitle: string; sections: { heading: string; body: string }[] }> = {
  faq: {
    title: "Frequently Asked Questions",
    subtitle: "Everything you need to know about Mercato storefronts, B2B purchasing, and multi-tenant isolation.",
    sections: [
      { heading: "How does multi-tenant isolation work?", body: "Every merchant storefront runs inside an isolated tenant boundary enforced by PostgreSQL FORCE Row-Level Security (RLS) and fail-closed application tenant context." },
      { heading: "Do you support corporate B2B purchase orders?", body: "Yes. Growth Pro and Enterprise storefronts support B2B Organizations with monthly budgets, per-member spending limits, PO numbers, and multi-role approval workflows." },
      { heading: "Which payment methods are supported?", body: "Storefronts support Stripe Checkout (cards with atomic inventory reservations), Cash on Delivery (COD), and B2B Corporate PO Invoicing." },
    ],
  },
  shipping: {
    title: "Shipping Information",
    subtitle: "Fast, tracked delivery across all supported regions.",
    sections: [
      { heading: "Free Shipping Threshold", body: "Orders over $100 qualify automatically for complimentary express shipping. Standard orders ship for a flat $10 fee." },
      { heading: "Real-Time Carrier Tracking", body: "Once fulfilled by the merchant, carrier and tracking numbers appear live inside your Order Receipt page." },
    ],
  },
  returns: {
    title: "Returns & Refund Policy",
    subtitle: "Transparent 30-day returns with idempotent Stripe refund processing.",
    sections: [
      { heading: "30-Day Guarantee", body: "Unopened and gently inspected hardware may be returned within 30 days of delivery for a full refund." },
      { heading: "Instant Stock & Budget Restoration", body: "Approved refunds and rejected B2B purchase orders atomically restore product inventory and corporate monthly budgets." },
    ],
  },
  privacy: {
    title: "Privacy & Security Policy",
    subtitle: "Zero-trust HttpOnly session cookies, hashed credentials, and redacted audit logs.",
    sections: [
      { heading: "Session & Token Hygiene", body: "Access and Refresh JWTs are stored exclusively in HttpOnly cookies via our Next.js BFF proxy with refresh-token reuse detection." },
      { heading: "Audit Redaction", body: "All administrative actions are logged per tenant with automatic redaction of passwords, tokens, and secrets." },
    ],
  },
};

export function StaticEditorialPage({ pageKey }: { pageKey: keyof typeof PAGES }) {
  const page = PAGES[pageKey] || PAGES.faq;
  return (
    <div className="max-w-3xl mx-auto px-4 py-12 space-y-8">
      <div className="pb-6 border-b border-line">
        <span className="text-xs font-bold uppercase tracking-wider text-brand">Mercato Help Center</span>
        <h1 className="font-display text-3xl font-extrabold text-ink mt-1">{page.title}</h1>
        <p className="text-sm text-ink-secondary mt-2">{page.subtitle}</p>
      </div>
      <div className="space-y-5">
        {page.sections.map((s) => (
          <div key={s.heading} className="p-6 rounded-2xl bg-surface border border-line space-y-2 shadow-card">
            <h2 className="font-display text-lg font-bold text-ink">{s.heading}</h2>
            <p className="text-sm text-ink-secondary leading-relaxed">{s.body}</p>
          </div>
        ))}
      </div>
      <Link href="/home" className="inline-block text-xs font-bold text-brand hover:underline">
        ← Back to Storefront
      </Link>
    </div>
  );
}
