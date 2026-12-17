import { NextResponse } from "next/server";
import { cookies } from "next/headers";
import { BACKEND_API_URL, COOKIE_ACCESS } from "@/shared/config/env";
import { applyAuthCookies, clearAuthCookies, getActiveTenantSlug, trySilentRefresh } from "@/shared/api/bff";

export async function GET() {
  const store = await cookies();
  const accessToken = store.get(COOKIE_ACCESS)?.value;
  const tenantSlug = await getActiveTenantSlug();

  const currentStoreRes = await fetch(`${BACKEND_API_URL}/api/v1/tenants/current`, {
    headers: { Accept: "application/json", "X-Tenant-Slug": tenantSlug },
    cache: "no-store",
  }).catch(() => null);
  const currentStore = currentStoreRes && currentStoreRes.ok ? (await currentStoreRes.json()).data : null;

  if (!accessToken) {
    const refreshed = await trySilentRefresh(tenantSlug);
    if (!refreshed) {
      return NextResponse.json({ authenticated: false, user: null, tenantSlug, currentStore });
    }
    const res = NextResponse.json({
      authenticated: true,
      user: refreshed.user,
      tenantSlug,
      currentStore,
    });
    applyAuthCookies(res, { accessToken: refreshed.accessToken, refreshToken: refreshed.refreshToken });
    return res;
  }

  const upstream = await fetch(`${BACKEND_API_URL}/api/v1/users/getMe`, {
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${accessToken}`,
      "X-Tenant-Slug": tenantSlug,
    },
    cache: "no-store",
  });

  if (upstream.ok) {
    const json = await upstream.json();
    return NextResponse.json({
      authenticated: true,
      user: json.data,
      tenantSlug,
      currentStore,
    });
  }

  if (upstream.status === 401) {
    const refreshed = await trySilentRefresh(tenantSlug);
    if (refreshed) {
      const res = NextResponse.json({
        authenticated: true,
        user: refreshed.user,
        tenantSlug,
        currentStore,
      });
      applyAuthCookies(res, { accessToken: refreshed.accessToken, refreshToken: refreshed.refreshToken });
      return res;
    }
    const res = NextResponse.json({ authenticated: false, user: null, tenantSlug, currentStore });
    clearAuthCookies(res);
    return res;
  }

  return NextResponse.json({ authenticated: false, user: null, tenantSlug, currentStore });
}
