export class ApiError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly code?: string
  ) {
    super(message);
  }
}

export async function clientApi<T = Record<string, unknown>>(
  path: string,
  options: RequestInit & { rawEndpoint?: boolean } = {}
): Promise<T> {
  const { rawEndpoint = false, headers, ...rest } = options;
  const url = rawEndpoint
    ? path
    : `/api/proxy/${path.replace(/^\/+/, "")}`;

  const isFormData = typeof FormData !== "undefined" && rest.body instanceof FormData;
  const res = await fetch(url, {
    credentials: "include",
    ...rest,
    headers: {
      Accept: "application/json",
      ...(isFormData ? {} : { "Content-Type": "application/json" }),
      ...(headers as Record<string, string> | undefined),
    },
  });

  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    throw new ApiError(
      (data as { message?: string }).message || `Request failed (${res.status})`,
      res.status,
      (data as { code?: string }).code
    );
  }
  return data as T;
}
