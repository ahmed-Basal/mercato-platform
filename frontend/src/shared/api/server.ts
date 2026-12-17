import { cookies } from "next/headers";
import { BACKEND_API_URL, COOKIE_TENANT, DEFAULT_TENANT_SLUG } from "@/shared/config/env";

export async function serverGet<T = Record<string, unknown>>(
  path: string,
  tenantOverride?: string
): Promise<T | null> {
  try {
    const store = await cookies();
    const tenantSlug = tenantOverride || store.get(COOKIE_TENANT)?.value || DEFAULT_TENANT_SLUG;
    const res = await fetch(`${BACKEND_API_URL}/api/v1/${path.replace(/^\/+/, "")}`, {
      headers: {
        Accept: "application/json",
        "X-Tenant-Slug": tenantSlug,
      },
      cache: "no-store",
    });
    if (!res.ok) return null;
    return (await res.json()) as T;
  } catch {
    return null;
  }
}
