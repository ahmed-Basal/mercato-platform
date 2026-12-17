import { NextRequest, NextResponse } from "next/server";
import { cookies } from "next/headers";
import { BACKEND_API_URL, COOKIE_ACCESS } from "@/shared/config/env";
import { applyAuthCookies, getActiveTenantSlug } from "@/shared/api/bff";

export async function POST(request: NextRequest) {
  const store = await cookies();
  const accessToken = store.get(COOKIE_ACCESS)?.value;
  if (!accessToken) {
    return NextResponse.json({ status: "fail", message: "Please sign in to launch a new store." }, { status: 401 });
  }

  const body = await request.json();
  const tenantSlug = await getActiveTenantSlug();

  const upstream = await fetch(`${BACKEND_API_URL}/api/v1/tenants`, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
      Authorization: `Bearer ${accessToken}`,
      "X-Tenant-Slug": tenantSlug,
    },
    body: JSON.stringify(body),
    cache: "no-store",
  });

  const json = await upstream.json();
  if (!upstream.ok) {
    return NextResponse.json(json, { status: upstream.status });
  }

  const res = NextResponse.json(json, { status: 201 });
  applyAuthCookies(res, {
    accessToken: json.token,
    tenantSlug: json.data?.slug,
  });
  return res;
}
