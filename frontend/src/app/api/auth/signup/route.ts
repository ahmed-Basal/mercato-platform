import { NextRequest, NextResponse } from "next/server";
import { BACKEND_API_URL } from "@/shared/config/env";
import { applyAuthCookies, getActiveTenantSlug } from "@/shared/api/bff";

export async function POST(request: NextRequest) {
  const body = await request.json();
  const tenantSlug = (body.tenantSlug as string) || (await getActiveTenantSlug());

  const upstream = await fetch(`${BACKEND_API_URL}/api/v1/auth/signup`, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
      "X-Tenant-Slug": tenantSlug,
    },
    body: JSON.stringify(body),
    cache: "no-store",
  });

  const data = await upstream.json();
  if (!upstream.ok) {
    return NextResponse.json(data, { status: upstream.status });
  }

  const res = NextResponse.json(
    {
      status: "success",
      user: data.data,
      tenantRole: data.tenantRole,
      tenantSlug,
      verifyTokenPreview: data.verifyTokenPreview ?? null,
    },
    { status: 201 }
  );

  applyAuthCookies(res, {
    accessToken: data.token,
    refreshToken: data.refreshToken,
    tenantSlug,
  });

  return res;
}
