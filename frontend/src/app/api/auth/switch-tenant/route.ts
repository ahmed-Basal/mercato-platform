import { NextRequest, NextResponse } from "next/server";
import { cookies } from "next/headers";
import { BACKEND_API_URL, COOKIE_ACCESS } from "@/shared/config/env";
import { applyAuthCookies } from "@/shared/api/bff";

export async function POST(request: NextRequest) {
  const body = await request.json();
  const slug = String(body.slug || "").toLowerCase().trim();
  if (!slug) {
    return NextResponse.json({ status: "fail", message: "Tenant slug is required." }, { status: 400 });
  }

  const store = await cookies();
  const accessToken = store.get(COOKIE_ACCESS)?.value;

  if (accessToken) {
    const upstream = await fetch(`${BACKEND_API_URL}/api/v1/tenants/switch`, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        Authorization: `Bearer ${accessToken}`,
        "X-Tenant-Slug": slug,
      },
      body: JSON.stringify({ slug }),
      cache: "no-store",
    });

    if (upstream.ok) {
      const json = await upstream.json();
      const res = NextResponse.json({ status: "success", tenant: json.data, role: json.role });
      applyAuthCookies(res, { accessToken: json.token, tenantSlug: slug });
      return res;
    }
  }

  // Anonymous storefront switch: set tenant cookie so all RSC & proxy calls target the new store
  const res = NextResponse.json({ status: "success", tenantSlug: slug });
  applyAuthCookies(res, { tenantSlug: slug });
  return res;
}
