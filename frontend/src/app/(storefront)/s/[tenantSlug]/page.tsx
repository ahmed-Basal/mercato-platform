"use client";

import React, { use, useEffect } from "react";
import { useRouter } from "next/navigation";
import { useAuth } from "@/features/auth/AuthContext";

export default function DirectTenantStorePage({
  params,
}: {
  params: Promise<{ tenantSlug: string }>;
}) {
  const { tenantSlug } = use(params);
  const router = useRouter();
  const { switchTenant } = useAuth();

  useEffect(() => {
    void switchTenant(tenantSlug).finally(() => {
      router.replace("/products");
    });
  }, [tenantSlug, switchTenant, router]);

  return (
    <div className="min-h-[60vh] flex items-center justify-center">
      <p className="text-sm text-ink-secondary">Loading storefront /{tenantSlug}...</p>
    </div>
  );
}
