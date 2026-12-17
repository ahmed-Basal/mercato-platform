import Link from "next/link";

export default function AuthLayout({ children }: { children: React.ReactNode }) {
  return (
    <div className="min-h-screen bg-canvas flex flex-col">
      <header className="h-16 bg-surface border-b border-line px-4 flex items-center justify-between">
        <div className="max-w-7xl mx-auto w-full flex items-center justify-between">
          <Link href="/home" className="flex items-center gap-2.5">
            <div className="w-8 h-8 rounded-md bg-brand flex items-center justify-center text-white font-display font-extrabold text-xs shadow-brand">
              MC
            </div>
            <span className="font-display font-bold text-lg text-ink">Mercato</span>
          </Link>
          <Link href="/home" className="text-xs font-semibold text-ink-secondary hover:text-brand">
            Back to Storefront →
          </Link>
        </div>
      </header>
      <main className="flex-1 flex items-center justify-center p-4 py-12">{children}</main>
    </div>
  );
}
