export const BACKEND_API_URL =
  process.env.BACKEND_API_URL ||
  process.env.NEXT_PUBLIC_API_BASE_URL ||
  "http://127.0.0.1:8000";

export const DEFAULT_TENANT_SLUG = "mercato";

export const COOKIE_ACCESS = "mercato_access";
export const COOKIE_REFRESH = "mercato_refresh";
export const COOKIE_TENANT = "mercato_tenant";

export function resolveMediaUrl(path?: string | null): string {
  if (!path) return "/uploads/products/mc-macbook-air-m2.jpg";
  if (path.startsWith("http://") || path.startsWith("https://") || path.startsWith("/")) {
    return path;
  }
  return `/uploads/${path}`;
}

export function formatMoney(amount: number, currency = "USD"): string {
  return new Intl.NumberFormat("en-US", {
    style: "currency",
    currency,
    maximumFractionDigits: amount % 1 === 0 ? 0 : 2,
  }).format(amount);
}

export function formatCents(cents: number, currency = "USD"): string {
  return formatMoney(cents / 100, currency);
}
