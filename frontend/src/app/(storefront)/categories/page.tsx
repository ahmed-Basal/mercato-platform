"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { ArrowRight, Layers } from "lucide-react";
import { CategoryItem } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { resolveMediaUrl } from "@/shared/config/env";

export default function CategoriesPage() {
  const { tenantSlug } = useAuth();
  const { data, isLoading } = useQuery({
    queryKey: ["categories", tenantSlug],
    queryFn: () => clientApi<{ data: CategoryItem[] }>("categories"),
  });

  const categories = data?.data ?? [];

  return (
    <div className="max-w-7xl mx-auto px-4 py-8 space-y-6">
      <div className="pb-5 border-b border-line">
        <span className="text-xs font-bold uppercase tracking-wider text-brand">
          Browse by Department · /{tenantSlug}
        </span>
        <h1 className="font-display text-3xl font-extrabold text-ink mt-1">Categories</h1>
      </div>

      {isLoading ? (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
          {Array.from({ length: 4 }).map((_, i) => (
            <div key={i} className="h-56 rounded-2xl bg-surface border border-line animate-pulse" />
          ))}
        </div>
      ) : (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
          {categories.map((cat) => (
            <Link
              key={cat.id}
              href={`/categories/${cat.id}`}
              className="group rounded-2xl bg-surface border border-line hover:border-brand/50 overflow-hidden shadow-card hover:shadow-card-hover transition-all"
            >
              <div className="h-44 bg-frame border-b border-line flex items-center justify-center overflow-hidden">
                {cat.image ? (
                  <img
                    src={resolveMediaUrl(cat.image)}
                    alt={cat.name}
                    className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                  />
                ) : (
                  <Layers className="w-10 h-10 text-ink-muted" />
                )}
              </div>
              <div className="p-4 flex items-center justify-between">
                <div>
                  <h2 className="font-bold text-sm text-ink group-hover:text-brand">{cat.name}</h2>
                  <p className="text-xs text-ink-muted">{cat.productsCount ?? 0} products</p>
                </div>
                <ArrowRight className="w-4 h-4 text-ink-muted group-hover:text-brand" />
              </div>
            </Link>
          ))}
        </div>
      )}
    </div>
  );
}
