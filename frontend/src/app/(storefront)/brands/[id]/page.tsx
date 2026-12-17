"use client";

import React, { use } from "react";
import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { ArrowLeft } from "lucide-react";
import { BrandItem, ProductItem } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { ProductCard } from "@/features/catalog/ProductCard";

export default function BrandProductsPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = use(params);
  const { tenantSlug } = useAuth();

  const { data: brandRes } = useQuery({
    queryKey: ["brand-detail", tenantSlug, id],
    queryFn: () => clientApi<{ data: BrandItem }>(`brands/${id}`),
  });

  const { data: prodRes, isLoading } = useQuery({
    queryKey: ["brand-products", tenantSlug, id],
    queryFn: () => clientApi<{ data: ProductItem[] }>(`products?brand=${id}&limit=24`),
  });

  const products = prodRes?.data ?? [];

  return (
    <div className="max-w-7xl mx-auto px-4 py-8 space-y-6">
      <Link href="/brands" className="inline-flex items-center gap-1.5 text-xs font-semibold text-ink-secondary hover:text-brand">
        <ArrowLeft className="w-3.5 h-3.5" /> All Brands
      </Link>

      <div className="pb-5 border-b border-line">
        <h1 className="font-display text-3xl font-extrabold text-ink">
          {brandRes?.data?.name || "Brand Catalog"}
        </h1>
      </div>

      {isLoading ? (
        <div className="h-64 rounded-2xl bg-surface border border-line animate-pulse" />
      ) : products.length === 0 ? (
        <p className="text-sm text-ink-muted py-12 text-center">No products for this brand.</p>
      ) : (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
          {products.map((p) => (
            <ProductCard key={p.id} product={p} />
          ))}
        </div>
      )}
    </div>
  );
}
