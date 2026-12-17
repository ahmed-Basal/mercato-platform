"use client";

import React, { use, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, CheckCircle2, Heart, ShieldCheck, ShoppingCart, Star, Trash2 } from "lucide-react";
import { ProductItem, ProductVariant } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { formatMoney, resolveMediaUrl } from "@/shared/config/env";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";

export default function ProductDetailsPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = use(params);
  const router = useRouter();
  const queryClient = useQueryClient();
  const { user, isLoggedIn, isAdmin, tenantSlug } = useAuth();
  const { toast } = useToast();

  const [selectedVariant, setSelectedVariant] = useState<ProductVariant | null>(null);
  const [selectedColor, setSelectedColor] = useState<string | null>(null);
  const [qty, setQty] = useState(1);
  const [reviewTitle, setReviewTitle] = useState("");
  const [reviewRating, setReviewRating] = useState(5);
  const [submittingReview, setSubmittingReview] = useState(false);

  const { data, isLoading, error } = useQuery({
    queryKey: ["product-detail", tenantSlug, id],
    queryFn: () => clientApi<{ data: ProductItem }>(`products/${id}`),
  });

  const product = data?.data;

  if (isLoading) {
    return (
      <div className="max-w-7xl mx-auto px-4 py-16">
        <div className="h-96 rounded-2xl bg-surface border border-line animate-pulse" />
      </div>
    );
  }

  if (error || !product) {
    return (
      <div className="max-w-lg mx-auto px-4 py-20 text-center">
        <h1 className="font-display text-2xl font-bold text-ink mb-2">Product Not Found</h1>
        <p className="text-sm text-ink-secondary mb-6">
          This product does not exist in storefront <span className="font-bold">/{tenantSlug}</span>.
        </p>
        <Link href="/products" className="px-5 py-2.5 rounded-xl bg-brand text-white text-xs font-semibold">
          Browse Catalog
        </Link>
      </div>
    );
  }

  const effectivePrice =
    selectedVariant?.price ?? product.priceAfterDiscount ?? product.price;
  const effectiveStock = selectedVariant?.quantity ?? product.quantity;

  const handleAddToCart = async () => {
    if (!isLoggedIn) {
      toast("Sign in to add products to your cart", "info");
      router.push("/login");
      return;
    }
    try {
      await clientApi("cart", {
        method: "POST",
        body: JSON.stringify({
          productId: product.id,
          quantity: qty,
          variantId: selectedVariant?.id ?? null,
          color: selectedColor || selectedVariant?.color || product.colors?.[0] || null,
        }),
      });
      toast("Added to cart!", "success");
      queryClient.invalidateQueries({ queryKey: ["cart", tenantSlug] });
    } catch (e) {
      toast(e instanceof ApiError ? e.message : "Could not add to cart", "error");
    }
  };

  const handleWishlist = async () => {
    if (!isLoggedIn) {
      router.push("/login");
      return;
    }
    try {
      await clientApi("wishlist", {
        method: "POST",
        body: JSON.stringify({ productId: product.id }),
      });
      toast("Saved to wishlist", "success");
      queryClient.invalidateQueries({ queryKey: ["wishlist", tenantSlug] });
    } catch (e) {
      toast(e instanceof ApiError ? e.message : "Wishlist error", "error");
    }
  };

  const handleReviewSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!isLoggedIn) {
      router.push("/login");
      return;
    }
    setSubmittingReview(true);
    try {
      await clientApi(`products/${product.id}/reviews`, {
        method: "POST",
        body: JSON.stringify({ ratings: reviewRating, title: reviewTitle }),
      });
      setReviewTitle("");
      toast("Review published!", "success");
      queryClient.invalidateQueries({ queryKey: ["product-detail", tenantSlug, id] });
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Could not publish review", "error");
    } finally {
      setSubmittingReview(false);
    }
  };

  const handleDeleteReview = async (reviewId: string) => {
    try {
      await clientApi(`reviews/${reviewId}`, { method: "DELETE" });
      toast("Review removed", "info");
      queryClient.invalidateQueries({ queryKey: ["product-detail", tenantSlug, id] });
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Could not remove review", "error");
    }
  };

  return (
    <div className="max-w-7xl mx-auto px-4 py-8 space-y-12">
      <Link
        href="/products"
        className="inline-flex items-center gap-1.5 text-xs font-semibold text-ink-secondary hover:text-brand"
      >
        <ArrowLeft className="w-3.5 h-3.5" /> Back to Catalog
      </Link>

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        {/* Image Frame */}
        <div className="lg:col-span-6 rounded-2xl bg-frame border border-line p-8 flex items-center justify-center min-h-[380px]">
          <img
            src={resolveMediaUrl(product.imageCover)}
            alt={product.title}
            className="max-h-[400px] max-w-full object-contain"
          />
        </div>

        {/* Info & Purchase */}
        <div className="lg:col-span-6 space-y-5">
          <div className="flex flex-wrap items-center gap-2 text-xs">
            {product.category && (
              <Link
                href={`/categories/${product.category.id}`}
                className="px-2.5 py-1 rounded-md bg-elevated border border-line text-ink-secondary hover:text-brand font-semibold"
              >
                {product.category.name}
              </Link>
            )}
            {product.brand && (
              <Link
                href={`/brands/${product.brand.id}`}
                className="px-2.5 py-1 rounded-md bg-brand-muted text-brand font-bold"
              >
                {product.brand.name}
              </Link>
            )}
          </div>

          <h1 className="font-display text-2xl sm:text-3xl font-extrabold text-ink leading-tight">
            {product.title}
          </h1>

          <div className="flex items-center gap-3 text-sm">
            <div className="flex items-center gap-1 text-amber-500">
              <Star className="w-4 h-4 fill-amber-500" />
              <span className="font-bold text-ink">{product.ratingsAverage || 0}</span>
            </div>
            <span className="text-ink-muted text-xs">({product.ratingsQuantity} reviews)</span>
            <span className="text-ink-muted text-xs">· {product.sold} sold</span>
          </div>

          <div className="flex items-baseline gap-3 pt-1">
            <span className="font-display text-3xl font-extrabold text-brand tabular-nums">
              {formatMoney(effectivePrice)}
            </span>
            {product.priceAfterDiscount && product.priceAfterDiscount < product.price && !selectedVariant && (
              <span className="text-base text-ink-muted line-through tabular-nums">
                {formatMoney(product.price)}
              </span>
            )}
            <span
              className={`ms-auto px-2.5 py-1 rounded-md text-xs font-bold ${
                effectiveStock > 5
                  ? "bg-emerald-500/15 text-emerald-700 dark:text-emerald-400"
                  : effectiveStock > 0
                  ? "bg-amber-500/15 text-amber-700"
                  : "bg-rose-500/15 text-rose-700"
              }`}
            >
              {effectiveStock > 0 ? `${effectiveStock} in stock` : "Out of stock"}
            </span>
          </div>

          <p className="text-sm text-ink-secondary leading-relaxed">{product.description}</p>

          {/* Variants */}
          {product.variants && product.variants.length > 0 && (
            <div className="space-y-2 pt-2">
              <p className="text-xs font-bold uppercase tracking-wider text-ink-muted">
                Select SKU / Configuration
              </p>
              <div className="flex flex-wrap gap-2">
                {product.variants.map((v) => {
                  const active = selectedVariant?.id === v.id;
                  return (
                    <button
                      key={v.id}
                      type="button"
                      onClick={() => setSelectedVariant(active ? null : v)}
                      className={`px-3 py-2 rounded-xl border text-xs font-semibold transition-all cursor-pointer ${
                        active
                          ? "border-brand bg-brand-muted text-brand"
                          : "border-line bg-surface text-ink hover:border-brand/40"
                      }`}
                    >
                      {[v.color, v.storage, v.size].filter(Boolean).join(" · ") || v.sku}
                      {v.price ? ` — ${formatMoney(v.price)}` : ""}
                    </button>
                  );
                })}
              </div>
            </div>
          )}

          {/* Colors */}
          {product.colors && product.colors.length > 0 && (
            <div className="space-y-2">
              <p className="text-xs font-bold uppercase tracking-wider text-ink-muted">Finish / Color</p>
              <div className="flex flex-wrap gap-2">
                {product.colors.map((c) => (
                  <button
                    key={c}
                    type="button"
                    onClick={() => setSelectedColor(c)}
                    className={`px-3 py-1.5 rounded-lg border text-xs font-medium cursor-pointer ${
                      (selectedColor || product.colors[0]) === c
                        ? "border-brand bg-brand text-white"
                        : "border-line bg-surface text-ink-secondary"
                    }`}
                  >
                    {c}
                  </button>
                ))}
              </div>
            </div>
          )}

          {/* Quantity & Actions */}
          <div className="flex flex-wrap items-center gap-3 pt-4 border-t border-line">
            <div className="flex items-center rounded-xl border border-line-strong bg-surface overflow-hidden">
              <button
                type="button"
                onClick={() => setQty((q) => Math.max(1, q - 1))}
                className="px-3.5 py-2.5 text-sm font-bold text-ink hover:bg-elevated cursor-pointer"
              >
                -
              </button>
              <span className="px-4 text-sm font-bold tabular-nums">{qty}</span>
              <button
                type="button"
                onClick={() => setQty((q) => Math.min(effectiveStock || 1, q + 1))}
                className="px-3.5 py-2.5 text-sm font-bold text-ink hover:bg-elevated cursor-pointer"
              >
                +
              </button>
            </div>

            <button
              type="button"
              disabled={effectiveStock <= 0}
              onClick={handleAddToCart}
              className="flex-1 px-6 py-3 rounded-xl bg-brand hover:bg-brand-hover text-white text-sm font-semibold flex items-center justify-center gap-2 shadow-brand cursor-pointer disabled:opacity-50"
            >
              <ShoppingCart className="w-4 h-4" />
              <span>Add to Cart</span>
            </button>

            <button
              type="button"
              onClick={handleWishlist}
              className="p-3 rounded-xl border border-line-strong bg-surface text-ink-secondary hover:text-rose-700 hover:border-rose-400 cursor-pointer"
              title="Add to Wishlist"
            >
              <Heart className="w-5 h-5" />
            </button>
          </div>

          <div className="grid grid-cols-2 gap-3 pt-3 text-xs text-ink-secondary">
            <div className="flex items-center gap-2 p-3 rounded-xl bg-surface border border-line">
              <ShieldCheck className="w-4 h-4 text-brand shrink-0" />
              <span>Atomic inventory lock on checkout</span>
            </div>
            <div className="flex items-center gap-2 p-3 rounded-xl bg-surface border border-line">
              <CheckCircle2 className="w-4 h-4 text-brand shrink-0" />
              <span>Free shipping on orders over $100</span>
            </div>
          </div>
        </div>
      </div>

      {/* Reviews Section */}
      <section className="pt-8 border-t border-line grid grid-cols-1 lg:grid-cols-12 gap-8">
        <div className="lg:col-span-7 space-y-4">
          <h2 className="font-display text-xl font-bold text-ink">
            Customer Reviews ({product.reviews?.length || 0})
          </h2>
          {product.reviews && product.reviews.length > 0 ? (
            <div className="space-y-3">
              {product.reviews.map((rev) => (
                <div key={rev.id} className="p-4 rounded-2xl bg-surface border border-line space-y-2">
                  <div className="flex items-center justify-between">
                    <div className="flex items-center gap-2">
                      <span className="font-bold text-sm text-ink">{rev.user.name}</span>
                      {rev.isVerifiedPurchase && (
                        <span className="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 text-[10px] font-bold">
                          Verified Purchase
                        </span>
                      )}
                    </div>
                    <div className="flex items-center gap-2">
                      <span className="flex items-center gap-1 text-xs font-bold text-amber-600">
                        <Star className="w-3.5 h-3.5 fill-amber-500" /> {rev.ratings}
                      </span>
                      {(isAdmin || user?.id === rev.user.id) && (
                        <button
                          type="button"
                          onClick={() => handleDeleteReview(rev.id)}
                          className="text-ink-muted hover:text-rose-700 cursor-pointer"
                          title="Delete review"
                        >
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
                      )}
                    </div>
                  </div>
                  {rev.title && <p className="text-sm text-ink-secondary">{rev.title}</p>}
                </div>
              ))}
            </div>
          ) : (
            <p className="text-sm text-ink-muted">No reviews yet. Be the first to review this item!</p>
          )}
        </div>

        <div className="lg:col-span-5">
          <form
            onSubmit={handleReviewSubmit}
            className="p-6 rounded-2xl bg-surface border border-line space-y-4 shadow-card"
          >
            <h3 className="font-display text-base font-bold text-ink">Write a Review</h3>
            <div>
              <label className="text-xs font-semibold text-ink-secondary block mb-1">Rating</label>
              <select
                value={reviewRating}
                onChange={(e) => setReviewRating(Number(e.target.value))}
                className="w-full px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink"
              >
                {[5, 4, 3, 2, 1].map((n) => (
                  <option key={n} value={n}>
                    {n} Star{n > 1 ? "s" : ""}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="text-xs font-semibold text-ink-secondary block mb-1">Comment</label>
              <textarea
                rows={3}
                value={reviewTitle}
                onChange={(e) => setReviewTitle(e.target.value)}
                required
                placeholder="Share your thoughts on build quality, performance..."
                className="w-full px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink focus:outline-none focus:border-brand"
              />
            </div>
            <button
              type="submit"
              disabled={submittingReview}
              className="w-full py-2.5 rounded-xl bg-brand hover:bg-brand-hover text-white text-xs font-bold cursor-pointer disabled:opacity-50"
            >
              {submittingReview ? "Publishing..." : "Publish Review"}
            </button>
          </form>
        </div>
      </section>
    </div>
  );
}
