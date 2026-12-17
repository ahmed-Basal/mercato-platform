import { NextResponse } from "next/server";
import { cookies } from "next/headers";
import { BACKEND_API_URL, COOKIE_ACCESS, COOKIE_REFRESH } from "@/shared/config/env";
import { clearAuthCookies, getActiveTenantSlug } from "@/shared/api/bff";

export async function POST() {
  const store = await cookies();
  const refreshToken = store.get(COOKIE_REFRESH)?.value;
  const accessToken = store.get(COOKIE_ACCESS)?.value;
  const tenantSlug = await getActiveTenantSlug();

  try {
    await fetch(`${BACKEND_API_URL}/api/v1/auth/logout`, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-Tenant-Slug": tenantSlug,
        ...(accessToken ? { Authorization: `Bearer ${accessToken}` } : {}),
      },
      body: JSON.stringify({ refreshToken }),
      cache: "no-store",
    });
  } catch {
    // Clear cookies even if backend is unreachable
  }

  const res = NextResponse.json({ status: "success" });
  clearAuthCookies(res);
  return res;
}
