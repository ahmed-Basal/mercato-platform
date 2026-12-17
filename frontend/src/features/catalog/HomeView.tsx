"use client";

import React, { useMemo, useState } from "react";
import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { ArrowRight, ChevronLeft, ChevronRight, Search, Tag } from "lucide-react";
import { BrandItem, CartState, ProductItem } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useI18n } from "@/shared/i18n/I18nProvider";
import { resolveMediaUrl } from "@/shared/config/env";
import { ProductCard } from "@/features/catalog/ProductCard";

interface HomeViewProps {
  initialProducts: ProductItem[];
  initialTotal: number;
  initialBrands: BrandItem[];
}

export function HomeView({ initialProducts, initialTotal, initialBrands }: HomeViewProps) {
  const { isLoggedIn, tenantSlug } = useAuth();
  const { t } = useI18n();

  const [activeSlide, setActiveSlide] = useState(0);
  const [search, setSearch] = useState("");
  const [sort, setSort] = useState("-createdAt");
  const [page, setPage] = useState(1);

  const { data: productsRes, isFetching } = useQuery({
    queryKey: ["home-products", tenantSlug, search, sort, page],
    queryFn: () => {
      const params = new URLSearchParams({ limit: "12", page: String(page), sort });
      if (search.trim()) params.set("keyword", search.trim());
      return clientApi<{
        data: ProductItem[];
        paginationResult: { total: number; numberOfPages: number; currentPage: number };
      }>(`products?${params.toString()}`);
    },
    initialData:
      !search && sort === "-createdAt" && page === 1 && initialProducts.length > 0
        ? {
            data: initialProducts,
            paginationResult: {
              total: initialTotal,
              numberOfPages: Math.max(1, Math.ceil(initialTotal / 12)),
              currentPage: 1,
            },
          }
        : undefined,
  });

  const { data: brandsRes } = useQuery({
    queryKey: ["brands", tenantSlug],
    queryFn: () => clientApi<{ data: BrandItem[] }>("brands"),
    initialData: initialBrands.length > 0 ? { data: initialBrands } : undefined,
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

  const products = productsRes?.data ?? [];
  const totalProducts = productsRes?.paginationResult?.total ?? products.length;
  const totalPages = productsRes?.paginationResult?.numberOfPages ?? 1;
  const brands = brandsRes?.data ?? [];

  const slides = useMemo(() => products.slice(0, 5), [products]);
  const safeSlideIndex = slides.length > 0 ? activeSlide % slides.length : 0;

  const cartItemByProduct = useMemo(() => {
    const map = new Map<string, string>();
    for (const item of cartRes?.data?.cartItems ?? []) {
      map.set(item.productId, item.id);
    }
    return map;
  }, [cartRes]);

  const wishlistSet = useMemo(
    () => new Set((wishRes?.data ?? []).map((p) => p.id)),
    [wishRes]
  );

  return (
    <div className="min-h-screen pb-16">
      {/* HERO BANNER */}
      <section className="relative overflow-hidden bg-surface border-b border-line">
        <div className="relative max-w-7xl mx-auto px-4 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
          <div className="lg:col-span-7 space-y-5">
            <span className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-brand-muted text-brand text-xs font-bold tracking-wide uppercase">
              Multi-Tenant SaaS Commerce · /{tenantSlug}
            </span>
            <h1 className="font-display text-3xl sm:text-4xl lg:text-[2.9rem] font-extrabold text-ink leading-[1.12] tracking-tight">
              {t("hero.title1")} <br />
              <span className="text-brand">{t("hero.title2")}</span>
            </h1>
            <p className="text-ink-secondary text-base md:text-lg max-w-xl leading-relaxed">
              {t("hero.subtitle")}
            </p>
            <div className="flex flex-wrap items-center gap-3 pt-2">
              <Link
                href="/products"
                className="px-6 py-3 rounded-lg bg-ink dark:bg-brand hover:opacity-90 text-white text-sm font-semibold transition-all flex items-center gap-2 shadow-sm"
              >
                <span>{t("hero.explore")}</span>
                <ArrowRight className="w-4 h-4" />
              </Link>
              <Link
                href="/brands"
                className="px-6 py-3 rounded-lg bg-transparent border border-line-strong text-ink text-sm font-semibold hover:bg-elevated transition-colors"
              >
                {t("hero.browseBrands")}
              </Link>
              <Link
                href="/saas"
                className="px-5 py-3 rounded-lg bg-brand-muted text-brand text-sm font-semibold hover:bg-brand hover:text-white transition-colors"
              >
                Launch a Store
              </Link>
            </div>
          </div>

          {/* Right Hero Showcase */}
          <div className="lg:col-span-5">
            <div className="rounded-xl bg-frame border border-line overflow-hidden">
              {slides.length > 0 && (
                <div className="relative w-full h-[300px] sm:h-[340px] flex items-center justify-center p-6 group">
                  <Link
                    href={`/details/${slides[safeSlideIndex].id}`}
                    className="h-full w-full flex items-center justify-center"
                  >
                    <img
                      src={resolveMediaUrl(slides[safeSlideIndex].imageCover)}
                      alt={slides[safeSlideIndex].title}
                      className="max-h-full max-w-full object-contain transition-transform duration-300 group-hover:scale-105"
                    />
                  </Link>
                  <button
                    type="button"
                    onClick={() =>
                      setActiveSlide((prev) => (prev - 1 + slides.length) % slides.length)
                    }
                    aria-label="Previous highlight"
                    className="absolute start-3 top-1/2 -translate-y-1/2 w-8 h-8 rounded-full bg-surface/90 border border-line text-ink hover:bg-ink dark:hover:bg-brand hover:text-white flex items-center justify-center transition-colors cursor-pointer"
                  >
                    <ChevronLeft className="w-4 h-4" />
                  </button>
                  <button
                    type="button"
                    onClick={() => setActiveSlide((prev) => (prev + 1) % slides.length)}
                    aria-label="Next highlight"
                    className="absolute end-3 top-1/2 -translate-y-1/2 w-8 h-8 rounded-full bg-surface/90 border border-line text-ink hover:bg-ink dark:hover:bg-brand hover:text-white flex items-center justify-center transition-colors cursor-pointer"
                  >
                    <ChevronRight className="w-4 h-4" />
                  </button>
                  <div className="absolute bottom-0 inset-x-0 bg-surface/95 backdrop-blur-sm border-t border-line px-4 py-3 flex items-center justify-between gap-3">
                    <h4 className="text-xs sm:text-sm font-semibold text-ink truncate">
                      {slides[safeSlideIndex].title}
                    </h4>
                    <div className="flex items-center gap-1.5 shrink-0">
                      {slides.map((s, idx) => (
                        <button
                          key={s.id}
                          type="button"
                          onClick={() => setActiveSlide(idx)}
                          aria-label={`Slide ${idx + 1}`}
                          className={`h-1.5 rounded-full transition-all cursor-pointer ${
                            safeSlideIndex === idx ? "bg-brand w-4" : "bg-line-strong w-1.5"
                          }`}
                        />
                      ))}
                    </div>
                  </div>
                </div>
              )}
            </div>
          </div>
        </div>
      </section>

      {/* FEATURED BRANDS STRIP */}
      {brands.length > 0 && (
        <section className="max-w-7xl mx-auto px-4 py-8">
          <div className="flex items-center justify-between mb-4">
            <div>
              <h3 className="font-display text-lg font-bold text-ink">
                {t("home.featuredBrands")}
              </h3>
              <p className="text-xs text-ink-secondary">{t("home.featuredBrandsSub")}</p>
            </div>
            <Link
              href="/brands"
              className="text-xs font-semibold text-brand hover:text-brand-hover flex items-center gap-1"
            >
              <span>{t("home.viewAllBrands")}</span>
              <ChevronRight className="w-3.5 h-3.5" />
            </Link>
          </div>
          <div className="flex gap-3 overflow-x-auto pb-2 pt-1">
            {brands.map((b) => (
              <Link
                key={b.id}
                href={`/brands/${b.id}`}
                className="flex-shrink-0 group flex items-center gap-3 px-4 py-2.5 rounded-xl bg-surface border border-line hover:border-brand/50 hover:bg-elevated transition-all shadow-sm"
              >
                <div className="w-8 h-8 rounded-lg bg-frame flex items-center justify-center p-1 overflow-hidden border border-line">
                  {b.image ? (
                    <img
                      src={resolveMediaUrl(b.image)}
                      alt={b.name}
                      className="w-full h-full object-contain"
                    />
                  ) : (
                    <Tag className="w-3.5 h-3.5 text-ink-muted" />
                  )}
                </div>
                <span className="text-xs font-semibold text-ink-secondary group-hover:text-ink">
                  {b.name}
                </span>
              </Link>
            ))}
          </div>
        </section>
      )}

      {/* TRENDING CATALOG */}
      <main className="max-w-7xl mx-auto px-4 pt-6">
        <div className="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-6 border-b border-line">
          <div>
            <h2 className="font-display text-xl md:text-2xl font-extrabold text-ink tracking-tight">
              {t("home.trending")}
            </h2>
            <p className="text-xs text-ink-secondary mt-0.5 tabular-nums">
              Showing {totalProducts} curated products
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-3">
            <div className="relative w-full sm:w-64">
              <Search className="w-4 h-4 absolute start-3 top-1/2 -translate-y-1/2 text-ink-muted" />
              <input
                type="text"
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value);
                  setPage(1);
                }}
                placeholder={t("home.searchCatalog")}
                className="w-full ps-9 pe-4 py-2 text-sm rounded-xl bg-surface border border-line-strong text-ink placeholder:text-ink-muted focus:outline-none focus:border-brand"
              />
            </div>

            <select
              value={sort}
              onChange={(e) => {
                setSort(e.target.value);
                setPage(1);
              }}
              className="w-full sm:w-48 px-3 py-2 text-sm rounded-xl bg-surface border border-line-strong text-ink focus:outline-none focus:border-brand cursor-pointer"
            >
              <option value="-createdAt">Newest First</option>
              <option value="-sold">Best Selling</option>
              <option value="price">Price: Low to High</option>
              <option value="-price">Price: High to Low</option>
              <option value="-ratingsAverage">Top Rated</option>
            </select>
          </div>
        </div>

        {isFetching && products.length === 0 ? (
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 pt-6">
            {Array.from({ length: 8 }).map((_, i) => (
              <div key={i} className="h-80 rounded-2xl bg-surface border border-line animate-pulse" />
            ))}
          </div>
        ) : products.length === 0 ? (
          <div className="my-12 p-12 text-center rounded-2xl bg-surface border border-line max-w-lg mx-auto shadow-card">
            <h3 className="text-lg font-bold text-ink mb-1">No products found</h3>
            <p className="text-xs text-ink-secondary mb-5">
              Try adjusting your search keywords or switching storefronts.
            </p>
            <button
              type="button"
              onClick={() => setSearch("")}
              className="px-5 py-2 text-xs font-semibold rounded-xl bg-elevated text-ink border border-line-strong hover:bg-subtle cursor-pointer"
            >
              Clear Filters
            </button>
          </div>
        ) : (
          <>
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 pt-6">
              {products.map((product) => (
                <ProductCard
                  key={product.id}
                  product={product}
                  inWishlist={wishlistSet.has(product.id)}
                  cartItemId={cartItemByProduct.get(product.id) ?? null}
                />
              ))}
            </div>

            {totalPages > 1 && (
              <div className="mt-10 flex items-center justify-center gap-2">
                <button
                  type="button"
                  disabled={page <= 1}
                  onClick={() => setPage((p) => p - 1)}
                  className="px-3.5 py-2 rounded-lg text-xs font-semibold bg-surface border border-line disabled:opacity-40 cursor-pointer"
                >
                  Previous
                </button>
                <span className="text-xs font-semibold text-ink-secondary px-3">
                  Page {page} of {totalPages}
                </span>
                <button
                  type="button"
                  disabled={page >= totalPages}
                  onClick={() => setPage((p) => p + 1)}
                  className="px-3.5 py-2 rounded-lg text-xs font-semibold bg-surface border border-line disabled:opacity-40 cursor-pointer"
                >
                  Next
                </button>
              </div>
            )}
          </>
        )}
      </main>
    </div>
  );
}
