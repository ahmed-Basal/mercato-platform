"use client";

import React, { use, useState } from "react";
import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { ArrowLeft } from "lucide-react";
import { CategoryItem, ProductItem } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { ProductCard } from "@/features/catalog/ProductCard";

export default function CategoryDetailPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = use(params);
  const { tenantSlug } = useAuth();
  const [selectedSub, setSelectedSub] = useState("");

  const { data: catRes } = useQuery({
    queryKey: ["category-detail", tenantSlug, id],
    queryFn: () => clientApi<{ data: CategoryItem }>(`categories/${id}`),
  });

  const { data: prodRes, isLoading } = useQuery({
    queryKey: ["category-products", tenantSlug, id, selectedSub],
    queryFn: () => {
      const q = new URLSearchParams({ category: id, limit: "24" });
      if (selectedSub) q.set("subCategory", selectedSub);
      return clientApi<{ data: ProductItem[] }>(`products?${q.toString()}`);
    },
  });

  const cat = catRes?.data;
  const products = prodRes?.data ?? [];

  return (
    <div className="max-w-7xl mx-auto px-4 py-8 space-y-6">
      <Link href="/categories" className="inline-flex items-center gap-1.5 text-xs font-semibold text-ink-secondary hover:text-brand">
        <ArrowLeft className="w-3.5 h-3.5" /> All Categories
      </Link>

      <div className="pb-5 border-b border-line">
        <h1 className="font-display text-3xl font-extrabold text-ink">{cat?.name || "Category Catalog"}</h1>
        {cat?.subcategories && cat.subcategories.length > 0 && (
          <div className="flex flex-wrap gap-2 mt-4">
            <button
              type="button"
              onClick={() => setSelectedSub("")}
              className={`px-3 py-1.5 rounded-full text-xs font-semibold border cursor-pointer ${
                selectedSub === "" ? "bg-brand text-white border-brand" : "bg-surface border-line text-ink-secondary"
              }`}
            >
              All
            </button>
            {cat.subcategories.map((sub) => (
              <button
                key={sub.id}
                type="button"
                onClick={() => setSelectedSub(sub.id)}
                className={`px-3 py-1.5 rounded-full text-xs font-semibold border cursor-pointer ${
                  selectedSub === sub.id ? "bg-brand text-white border-brand" : "bg-surface border-line text-ink-secondary"
                }`}
              >
                {sub.name}
              </button>
            ))}
          </div>
        )}
      </div>

      {isLoading ? (
        <div className="h-64 rounded-2xl bg-surface border border-line animate-pulse" />
      ) : products.length === 0 ? (
        <p className="text-sm text-ink-muted py-12 text-center">No products in this category yet.</p>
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
