"use client";

import React, { Suspense, useMemo, useState } from "react";
import { useSearchParams } from "next/navigation";
import { useQuery } from "@tanstack/react-query";
import { Filter, Search } from "lucide-react";
import { BrandItem, CartState, CategoryItem, ProductItem } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { ProductCard } from "@/features/catalog/ProductCard";

function ProductsContent() {
  const sp = useSearchParams();
  const { isLoggedIn, tenantSlug } = useAuth();

  const [keyword, setKeyword] = useState(sp.get("keyword") || "");
  const [category, setCategory] = useState(sp.get("category") || "");
  const [brand, setBrand] = useState(sp.get("brand") || "");
  const [minPrice, setMinPrice] = useState("");
  const [maxPrice, setMaxPrice] = useState("");
  const [sort, setSort] = useState("-createdAt");
  const [page, setPage] = useState(1);

  const { data: catRes } = useQuery({
    queryKey: ["categories", tenantSlug],
    queryFn: () => clientApi<{ data: CategoryItem[] }>("categories"),
  });

  const { data: brandRes } = useQuery({
    queryKey: ["brands", tenantSlug],
    queryFn: () => clientApi<{ data: BrandItem[] }>("brands"),
  });

  const { data: prodRes, isLoading } = useQuery({
    queryKey: ["products-list", tenantSlug, keyword, category, brand, minPrice, maxPrice, sort, page],
    queryFn: () => {
      const q = new URLSearchParams({ page: String(page), limit: "12", sort });
      if (keyword.trim()) q.set("keyword", keyword.trim());
      if (category) q.set("category", category);
      if (brand) q.set("brand", brand);
      if (minPrice) q.set("minPrice", minPrice);
      if (maxPrice) q.set("maxPrice", maxPrice);
      return clientApi<{
        data: ProductItem[];
        paginationResult: { total: number; numberOfPages: number };
      }>(`products?${q.toString()}`);
    },
  });

  const { data: cartRes } = useQuery({
    queryKey: ["cart", tenantSlug],
    queryFn: () => clientApi<{ data: CartState }>("cart"),
    enabled: isLoggedIn,
  });

  const { data: wishRes } = useQuery({
    queryKey: ["wishlist", tenantSlug],
    queryFn: () => clientApi<{ data: ProductItem[] }>("wishlist"),
    enabled: isLoggedIn,
  });

  const cartMap = useMemo(() => {
    const m = new Map<string, string>();
    for (const item of cartRes?.data?.cartItems ?? []) m.set(item.productId, item.id);
    return m;
  }, [cartRes]);
  const wishSet = useMemo(() => new Set((wishRes?.data ?? []).map((p) => p.id)), [wishRes]);

  const products = prodRes?.data ?? [];
  const totalPages = prodRes?.paginationResult?.numberOfPages ?? 1;

  return (
    <div className="max-w-7xl mx-auto px-4 py-8">
      <div className="flex flex-col md:flex-row md:items-end justify-between gap-4 pb-6 border-b border-line">
        <div>
          <span className="text-xs font-bold uppercase tracking-wider text-brand">
            Storefront Catalog · /{tenantSlug}
          </span>
          <h1 className="font-display text-3xl font-extrabold text-ink mt-1">All Products</h1>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <div className="relative">
            <Search className="w-4 h-4 absolute start-3 top-1/2 -translate-y-1/2 text-ink-muted" />
            <input
              type="text"
              value={keyword}
              onChange={(e) => {
                setKeyword(e.target.value);
                setPage(1);
              }}
              placeholder="Search products..."
              className="ps-9 pe-3 py-2 text-sm rounded-xl bg-surface border border-line-strong text-ink focus:outline-none focus:border-brand"
            />
          </div>
          <select
            value={sort}
            onChange={(e) => setSort(e.target.value)}
            className="px-3 py-2 text-sm rounded-xl bg-surface border border-line-strong text-ink cursor-pointer"
          >
            <option value="-createdAt">Newest</option>
            <option value="-sold">Best Selling</option>
            <option value="price">Price: Low → High</option>
            <option value="-price">Price: High → Low</option>
            <option value="-ratingsAverage">Highest Rated</option>
          </select>
        </div>
      </div>

      {/* Filters Bar */}
      <div className="mt-5 p-4 rounded-2xl bg-surface border border-line flex flex-wrap items-center gap-3">
        <span className="flex items-center gap-1.5 text-xs font-bold text-ink-secondary">
          <Filter className="w-3.5 h-3.5 text-brand" /> Filters:
        </span>
        <select
          value={category}
          onChange={(e) => {
            setCategory(e.target.value);
            setPage(1);
          }}
          className="px-3 py-1.5 text-xs rounded-lg bg-elevated border border-line text-ink"
        >
          <option value="">All Categories</option>
          {(catRes?.data ?? []).map((c) => (
            <option key={c.id} value={c.id}>
              {c.name}
            </option>
          ))}
        </select>

        <select
          value={brand}
          onChange={(e) => {
            setBrand(e.target.value);
            setPage(1);
          }}
          className="px-3 py-1.5 text-xs rounded-lg bg-elevated border border-line text-ink"
        >
          <option value="">All Brands</option>
          {(brandRes?.data ?? []).map((b) => (
            <option key={b.id} value={b.id}>
              {b.name}
            </option>
          ))}
        </select>

        <input
          type="number"
          value={minPrice}
          onChange={(e) => setMinPrice(e.target.value)}
          placeholder="Min $"
          className="w-24 px-2.5 py-1.5 text-xs rounded-lg bg-elevated border border-line text-ink"
        />
        <input
          type="number"
          value={maxPrice}
          onChange={(e) => setMaxPrice(e.target.value)}
          placeholder="Max $"
          className="w-24 px-2.5 py-1.5 text-xs rounded-lg bg-elevated border border-line text-ink"
        />

        {(keyword || category || brand || minPrice || maxPrice) && (
          <button
            type="button"
            onClick={() => {
              setKeyword("");
              setCategory("");
              setBrand("");
              setMinPrice("");
              setMaxPrice("");
              setPage(1);
            }}
            className="ms-auto text-xs font-semibold text-brand hover:underline cursor-pointer"
          >
            Reset all
          </button>
        )}
      </div>

      {isLoading ? (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 pt-6">
          {Array.from({ length: 8 }).map((_, i) => (
            <div key={i} className="h-80 rounded-2xl bg-surface border border-line animate-pulse" />
          ))}
        </div>
      ) : products.length === 0 ? (
        <div className="my-12 p-12 text-center rounded-2xl bg-surface border border-line">
          <p className="text-sm font-semibold text-ink">No matching products in /{tenantSlug}.</p>
        </div>
      ) : (
        <>
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 pt-6">
            {products.map((p) => (
              <ProductCard
                key={p.id}
                product={p}
                inWishlist={wishSet.has(p.id)}
                cartItemId={cartMap.get(p.id) ?? null}
              />
            ))}
          </div>

          {totalPages > 1 && (
            <div className="mt-10 flex items-center justify-center gap-3">
              <button
                type="button"
                disabled={page <= 1}
                onClick={() => setPage((p) => p - 1)}
                className="px-4 py-2 rounded-lg text-xs font-semibold bg-surface border border-line disabled:opacity-40 cursor-pointer"
              >
                Previous
              </button>
              <span className="text-xs font-semibold text-ink-secondary">
                Page {page} of {totalPages}
              </span>
              <button
                type="button"
                disabled={page >= totalPages}
                onClick={() => setPage((p) => p + 1)}
                className="px-4 py-2 rounded-lg text-xs font-semibold bg-surface border border-line disabled:opacity-40 cursor-pointer"
              >
                Next
              </button>
            </div>
          )}
        </>
      )}
    </div>
  );
}

export default function ProductsPage() {
  return (
    <Suspense fallback={<div className="max-w-7xl mx-auto px-4 py-12 text-sm text-ink-muted">Loading catalog...</div>}>
      <ProductsContent />
    </Suspense>
  );
}
