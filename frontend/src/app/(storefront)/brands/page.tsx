"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { Tag } from "lucide-react";
import { BrandItem } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { resolveMediaUrl } from "@/shared/config/env";

export default function BrandsPage() {
  const { tenantSlug } = useAuth();
  const { data, isLoading } = useQuery({
    queryKey: ["brands", tenantSlug],
    queryFn: () => clientApi<{ data: BrandItem[] }>("brands"),
  });

  const brands = data?.data ?? [];

  return (
    <div className="max-w-7xl mx-auto px-4 py-8 space-y-6">
      <div className="pb-5 border-b border-line">
        <span className="text-xs font-bold uppercase tracking-wider text-brand">
          Authorized Makers · /{tenantSlug}
        </span>
        <h1 className="font-display text-3xl font-extrabold text-ink mt-1">Brands</h1>
      </div>

      {isLoading ? (
        <div className="grid grid-cols-2 sm:grid-cols-4 gap-5">
          {Array.from({ length: 8 }).map((_, i) => (
            <div key={i} className="h-36 rounded-2xl bg-surface border border-line animate-pulse" />
          ))}
        </div>
      ) : (
        <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-5">
          {brands.map((b) => (
            <Link
              key={b.id}
              href={`/brands/${b.id}`}
              className="group p-6 rounded-2xl bg-surface border border-line hover:border-brand/50 flex flex-col items-center justify-center gap-3 shadow-card hover:shadow-card-hover transition-all"
            >
              <div className="w-16 h-16 rounded-xl bg-frame border border-line flex items-center justify-center p-2.5">
                {b.image ? (
                  <img
                    src={resolveMediaUrl(b.image)}
                    alt={b.name}
                    className="max-h-full max-w-full object-contain"
                  />
                ) : (
                  <Tag className="w-6 h-6 text-ink-muted" />
                )}
              </div>
              <div className="text-center">
                <h2 className="font-bold text-sm text-ink group-hover:text-brand">{b.name}</h2>
                <p className="text-xs text-ink-muted">{b.productsCount ?? 0} items</p>
              </div>
            </Link>
          ))}
        </div>
      )}
    </div>
  );
}
