import { NextRequest, NextResponse } from "next/server";
import { cookies } from "next/headers";
import { BACKEND_API_URL, COOKIE_ACCESS } from "@/shared/config/env";
import { applyAuthCookies, getActiveTenantSlug, trySilentRefresh } from "@/shared/api/bff";

async function proxyRequest(
  request: NextRequest,
  context: { params: Promise<{ path: string[] }> }
): Promise<NextResponse> {
  const { path } = await context.params;
  const store = await cookies();
  const tenantSlug = request.headers.get("x-tenant-slug") || (await getActiveTenantSlug());
  const accessToken = store.get(COOKIE_ACCESS)?.value;

  const targetUrl = new URL(`${BACKEND_API_URL}/api/v1/${path.join("/")}`);
  request.nextUrl.searchParams.forEach((value, key) => {
    targetUrl.searchParams.append(key, value);
  });

  const contentType = request.headers.get("content-type") || "";
  const isMultipart = contentType.includes("multipart/form-data");
  const hasBody = !["GET", "HEAD"].includes(request.method.toUpperCase());

  const rawBody = hasBody ? await request.arrayBuffer() : undefined;

  const forward = async (token?: string) => {
    const headers: Record<string, string> = {
      Accept: "application/json",
      "X-Tenant-Slug": tenantSlug,
    };
    if (token) headers.Authorization = `Bearer ${token}`;
    if (hasBody && contentType) headers["Content-Type"] = contentType;
    if (isMultipart) {
      // Preserve exact multipart boundary header
      headers["Content-Type"] = contentType;
    }

    return fetch(targetUrl.toString(), {
      method: request.method,
      headers,
      body: hasBody ? rawBody : undefined,
      cache: "no-store",
    });
  };

  let upstream = await forward(accessToken);
  let refreshedTokens: { accessToken: string; refreshToken: string } | null = null;

  if (upstream.status === 401 && accessToken) {
    const refreshed = await trySilentRefresh(tenantSlug);
    if (refreshed) {
      refreshedTokens = { accessToken: refreshed.accessToken, refreshToken: refreshed.refreshToken };
      upstream = await forward(refreshed.accessToken);
    }
  }

  const text = await upstream.text();
  let response: NextResponse;
  try {
    const json = JSON.parse(text);
    response = NextResponse.json(json, { status: upstream.status });
  } catch {
    response = new NextResponse(text, {
      status: upstream.status,
      headers: { "Content-Type": upstream.headers.get("content-type") || "text/plain" },
    });
  }

  if (refreshedTokens) {
    applyAuthCookies(response, refreshedTokens);
  }

  return response;
}

export const GET = proxyRequest;
export const POST = proxyRequest;
export const PUT = proxyRequest;
export const PATCH = proxyRequest;
export const DELETE = proxyRequest;
