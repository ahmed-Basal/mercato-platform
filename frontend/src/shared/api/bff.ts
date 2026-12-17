import { NextResponse } from "next/server";
import {
  BACKEND_API_URL,
  COOKIE_ACCESS,
  COOKIE_REFRESH,
  COOKIE_TENANT,
  DEFAULT_TENANT_SLUG,
} from "@/shared/config/env";
import { cookies } from "next/headers";

export async function getActiveTenantSlug(): Promise<string> {
  const store = await cookies();
  return store.get(COOKIE_TENANT)?.value || DEFAULT_TENANT_SLUG;
}

export function applyAuthCookies(
  res: NextResponse,
  tokens: { accessToken?: string; refreshToken?: string; tenantSlug?: string }
): void {
  const isProd = process.env.NODE_ENV === "production";
  if (tokens.accessToken) {
    res.cookies.set(COOKIE_ACCESS, tokens.accessToken, {
      httpOnly: true,
      sameSite: "lax",
      secure: isProd,
      path: "/",
      maxAge: 60 * 60,
    });
  }
  if (tokens.refreshToken) {
    res.cookies.set(COOKIE_REFRESH, tokens.refreshToken, {
      httpOnly: true,
      sameSite: "lax",
      secure: isProd,
      path: "/",
      maxAge: 60 * 60 * 24 * 7,
    });
  }
  if (tokens.tenantSlug) {
    res.cookies.set(COOKIE_TENANT, tokens.tenantSlug, {
      httpOnly: false,
      sameSite: "lax",
      secure: isProd,
      path: "/",
      maxAge: 60 * 60 * 24 * 30,
    });
  }
}

export function clearAuthCookies(res: NextResponse): void {
  res.cookies.delete(COOKIE_ACCESS);
  res.cookies.delete(COOKIE_REFRESH);
}

export async function trySilentRefresh(tenantSlug: string): Promise<{
  accessToken: string;
  refreshToken: string;
  user: Record<string, unknown>;
} | null> {
  const store = await cookies();
  const refreshToken = store.get(COOKIE_REFRESH)?.value;
  if (!refreshToken) return null;

  const res = await fetch(`${BACKEND_API_URL}/api/v1/auth/refresh`, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
      "X-Tenant-Slug": tenantSlug,
    },
    body: JSON.stringify({ refreshToken }),
    cache: "no-store",
  });

  if (!res.ok) return null;
  const json = await res.json();
  if (!json.token || !json.refreshToken) return null;
  return {
    accessToken: json.token as string,
    refreshToken: json.refreshToken as string,
    user: json.data as Record<string, unknown>,
  };
}
