import Link from "next/link";

export default function NotFound() {
  return (
    <div className="min-h-screen bg-canvas flex items-center justify-center p-4">
      <div className="max-w-md w-full p-10 rounded-2xl bg-surface border border-line text-center shadow-card space-y-4">
        <p className="font-display text-6xl font-extrabold text-brand">404</p>
        <h1 className="font-display text-2xl font-bold text-ink">Page Not Found</h1>
        <p className="text-sm text-ink-secondary">
          The page you are looking for does not exist or belongs to another storefront workspace.
        </p>
        <Link
          href="/home"
          className="inline-block px-6 py-2.5 rounded-xl bg-brand text-white text-xs font-bold hover:bg-brand-hover"
        >
          Return to Mercato
        </Link>
      </div>
    </div>
  );
}
