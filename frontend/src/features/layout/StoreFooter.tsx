import Link from "next/link";
import { Clock, Mail, Phone } from "lucide-react";

export function StoreFooter() {
  return (
    <footer className="bg-surface border-t border-line text-ink-secondary no-print mt-auto">
      <div className="max-w-7xl mx-auto px-4 py-12">
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-8">
          <div>
            <h4 className="font-display font-bold text-sm text-ink mb-3 uppercase tracking-wider">
              Quick Links
            </h4>
            <ul className="space-y-2 text-sm">
              <li>
                <Link href="/home" className="hover:text-brand transition-colors">
                  Home
                </Link>
              </li>
              <li>
                <Link href="/products" className="hover:text-brand transition-colors">
                  Products
                </Link>
              </li>
              <li>
                <Link href="/categories" className="hover:text-brand transition-colors">
                  Categories
                </Link>
              </li>
              <li>
                <Link href="/brands" className="hover:text-brand transition-colors">
                  Brands
                </Link>
              </li>
              <li>
                <Link href="/saas" className="hover:text-brand transition-colors">
                  SaaS Storefronts
                </Link>
              </li>
            </ul>
          </div>

          <div>
            <h4 className="font-display font-bold text-sm text-ink mb-3 uppercase tracking-wider">
              Support
            </h4>
            <ul className="space-y-2 text-sm">
              <li>
                <Link href="/faq" className="hover:text-brand transition-colors">
                  FAQ
                </Link>
              </li>
              <li>
                <Link href="/shipping" className="hover:text-brand transition-colors">
                  Shipping Info
                </Link>
              </li>
              <li>
                <Link href="/returns" className="hover:text-brand transition-colors">
                  Returns Policy
                </Link>
              </li>
              <li>
                <Link href="/privacy" className="hover:text-brand transition-colors">
                  Privacy Policy
                </Link>
              </li>
            </ul>
          </div>

          <div>
            <h4 className="font-display font-bold text-sm text-ink mb-3 uppercase tracking-wider">
              Get in Touch
            </h4>
            <ul className="space-y-2 text-sm">
              <li className="flex items-center gap-2">
                <Mail className="w-4 h-4 text-brand" />
                <span>support@mercato.io</span>
              </li>
              <li className="flex items-center gap-2">
                <Phone className="w-4 h-4 text-brand" />
                <span>+1 (800) 555-0148</span>
              </li>
              <li className="flex items-center gap-2">
                <Clock className="w-4 h-4 text-brand" />
                <span>Mon – Sat · 9:00 AM – 8:00 PM UTC</span>
              </li>
            </ul>
          </div>
        </div>

        <div className="mt-10 pt-6 border-t border-line flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-ink-muted">
          <p>&copy; {new Date().getFullYear()} Mercato Commerce SaaS. All rights reserved.</p>
          <p>Free shipping on orders over $100 · PostgreSQL RLS Isolated · Dual-Layer Stripe &amp; B2B PO</p>
        </div>
      </div>
    </footer>
  );
}
