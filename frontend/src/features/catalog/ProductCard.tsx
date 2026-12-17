"use client";

import React, { useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useQueryClient } from "@tanstack/react-query";
import { Check, Heart, ShoppingCart, Star, Trash2, X } from "lucide-react";
import { ProductItem } from "@/entities/types";
import { formatMoney, resolveMediaUrl } from "@/shared/config/env";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";

interface ProductCardProps {
  product: ProductItem;
  inWishlist?: boolean;
  cartItemId?: string | null;
  onWishlistChange?: () => void;
}

export function ProductCard({
  product,
  inWishlist = false,
  cartItemId = null,
  onWishlistChange,
}: ProductCardProps) {
  const router = useRouter();
  const queryClient = useQueryClient();
  const { isLoggedIn, tenantSlug } = useAuth();
  const { toast } = useToast();

  const [busyCart, setBusyCart] = useState(false);
  const [couponCode, setCouponCode] = useState("");
  const [couponPreview, setCouponPreview] = useState<{
    discountedPrice: number;
    discountPercent: number;
  } | null>(null);
  const [couponError, setCouponError] = useState<string | null>(null);

  const basePrice = product.priceAfterDiscount ?? product.price;

  const handleToggleCart = async () => {
    if (!isLoggedIn) {
      toast("Please sign in to manage your cart", "info");
      router.push("/login");
      return;
    }
    setBusyCart(true);
    try {
      if (cartItemId) {
        await clientApi(`cart/${cartItemId}`, { method: "DELETE" });
        toast("Removed from cart", "info");
      } else {
        await clientApi("cart", {
          method: "POST",
          body: JSON.stringify({
            productId: product.id,
            quantity: 1,
            color: product.colors?.[0] || null,
          }),
        });
        toast(`Added ${product.title} to cart`, "success");
      }
      queryClient.invalidateQueries({ queryKey: ["cart", tenantSlug] });
    } catch (e) {
      toast(e instanceof ApiError ? e.message : "Could not update cart", "error");
    } finally {
      setBusyCart(false);
    }
  };

  const handleToggleWishlist = async (e: React.MouseEvent) => {
    e.preventDefault();
    e.stopPropagation();
    if (!isLoggedIn) {
      toast("Sign in to save items to your wishlist", "info");
      router.push("/login");
      return;
    }
    try {
      if (inWishlist) {
        await clientApi(`wishlist/${product.id}`, { method: "DELETE" });
        toast("Removed from wishlist", "info");
      } else {
        await clientApi("wishlist", {
          method: "POST",
          body: JSON.stringify({ productId: product.id }),
        });
        toast("Saved to wishlist", "success");
      }
      queryClient.invalidateQueries({ queryKey: ["wishlist", tenantSlug] });
      onWishlistChange?.();
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Wishlist error", "error");
    }
  };

  const applyCoupon = async () => {
    setCouponError(null);
    if (!couponCode.trim()) return;
    if (!isLoggedIn) {
      setCouponError("Sign in to preview coupon codes");
      return;
    }
    try {
      const res = await clientApi<{
        data: { discountedPrice: number; discountPercent: number };
      }>("cart/previewCoupon", {
        method: "POST",
        body: JSON.stringify({ coupon: couponCode.trim(), amount: basePrice }),
      });
      setCouponPreview(res.data);
    } catch (err) {
      setCouponError(err instanceof ApiError ? err.message : "Invalid coupon");
    }
  };

  return (
    <div className="group relative flex flex-col rounded-2xl bg-surface border border-line hover:border-brand/50 overflow-hidden shadow-card hover:shadow-card-hover transition-all duration-300 hover:-translate-y-0.5">
      {/* Image Area */}
      <Link
        href={`/details/${product.id}`}
        className="relative w-full h-52 bg-frame border-b border-line flex items-center justify-center p-4 overflow-hidden"
      >
        <img
          src={resolveMediaUrl(product.imageCover)}
          alt={product.title}
          className="max-h-full max-w-full object-contain transition-transform duration-500 group-hover:scale-105"
        />

        {product.brand?.name && (
          <span className="absolute top-3 start-3 px-2 py-0.5 rounded-md bg-surface/95 text-[11px] font-bold text-ink border border-line shadow-sm">
            {product.brand.name}
          </span>
        )}

        {couponPreview?.discountPercent ? (
          <span className="absolute bottom-3 start-3 px-2 py-0.5 rounded-md bg-rose-700 text-white text-[11px] font-extrabold tracking-wider">
            -{couponPreview.discountPercent}% OFF
          </span>
        ) : product.priceAfterDiscount && product.priceAfterDiscount < product.price ? (
          <span className="absolute bottom-3 start-3 px-2 py-0.5 rounded-md bg-brand text-white text-[10px] font-extrabold tracking-wider">
            -{Math.round(((product.price - product.priceAfterDiscount) / product.price) * 100)}%
          </span>
        ) : null}

        <button
          type="button"
          onClick={handleToggleWishlist}
          className={`absolute top-3 end-3 w-8 h-8 rounded-full bg-surface/95 border border-line flex items-center justify-center transition-all hover:scale-110 cursor-pointer shadow-sm ${
            inWishlist ? "text-rose-700" : "text-ink-muted"
          }`}
          title="Toggle Wishlist"
        >
          <Heart className={`w-4 h-4 ${inWishlist ? "fill-rose-700" : ""}`} />
        </button>
      </Link>

      {/* Content */}
      <div className="flex-1 p-4 flex flex-col justify-between space-y-3">
        <div>
          <div className="text-xs font-semibold text-ink-muted truncate">
            {product.category?.name || "General"}
          </div>
          <Link href={`/details/${product.id}`}>
            <h3 className="text-sm font-bold text-ink line-clamp-2 mt-1 group-hover:text-brand transition-colors">
              {product.title}
            </h3>
          </Link>
          <div className="flex items-center gap-1.5 mt-2">
            <Star className="w-3.5 h-3.5 fill-amber-500 text-amber-500" />
            <span className="text-xs font-bold text-ink tabular-nums">
              {product.ratingsAverage || 0}
            </span>
            <span className="text-xs text-ink-muted tabular-nums">
              ({product.ratingsQuantity || 0})
            </span>
            {product.quantity <= 5 && product.quantity > 0 && (
              <span className="ms-auto text-[10px] font-bold text-amber-700 bg-amber-500/15 px-1.5 py-0.5 rounded">
                Only {product.quantity} left
              </span>
            )}
          </div>
        </div>

        {/* Price + Cart */}
        <div className="pt-2 border-t border-line flex items-center justify-between gap-2">
          <div>
            {couponPreview ? (
              <>
                <div className="text-xs text-ink-muted line-through tabular-nums">
                  {formatMoney(product.price)}
                </div>
                <div className="text-base font-extrabold text-brand tabular-nums">
                  {formatMoney(couponPreview.discountedPrice)}
                </div>
              </>
            ) : product.priceAfterDiscount && product.priceAfterDiscount < product.price ? (
              <>
                <div className="text-xs text-ink-muted line-through tabular-nums">
                  {formatMoney(product.price)}
                </div>
                <div className="text-base font-extrabold text-brand tabular-nums">
                  {formatMoney(product.priceAfterDiscount)}
                </div>
              </>
            ) : (
              <div className="text-base font-extrabold text-ink tabular-nums">
                {formatMoney(product.price)}
              </div>
            )}
          </div>

          <button
            type="button"
            disabled={busyCart || product.quantity === 0}
            onClick={handleToggleCart}
            className={`group/btn px-3 py-1.5 rounded-lg text-white text-xs font-semibold transition-colors flex items-center gap-1.5 cursor-pointer disabled:opacity-50 ${
              cartItemId
                ? "bg-brand hover:bg-rose-700"
                : "bg-ink dark:bg-brand hover:bg-brand dark:hover:bg-brand-hover"
            }`}
          >
            {cartItemId ? (
              <>
                <span className="flex items-center gap-1 group-hover/btn:hidden">
                  <Check className="w-3.5 h-3.5" /> Added
                </span>
                <span className="hidden group-hover/btn:flex items-center gap-1">
                  <Trash2 className="w-3.5 h-3.5" /> Remove
                </span>
              </>
            ) : (
              <>
                <ShoppingCart className="w-3.5 h-3.5" />
                <span>{product.quantity === 0 ? "Sold Out" : "Add"}</span>
              </>
            )}
          </button>
        </div>

        {/* Inline Coupon Preview */}
        <div className="pt-1">
          {couponPreview ? (
            <div className="flex items-center justify-between text-xs text-brand bg-brand-muted border border-brand/20 px-2.5 py-1 rounded-lg">
              <span>Coupon applied!</span>
              <button
                type="button"
                onClick={() => {
                  setCouponPreview(null);
                  setCouponCode("");
                }}
                className="text-ink-muted hover:text-ink cursor-pointer"
              >
                <X className="w-3 h-3" />
              </button>
            </div>
          ) : (
            <div>
              <div className="flex items-center gap-1">
                <input
                  type="text"
                  value={couponCode}
                  onChange={(e) => setCouponCode(e.target.value)}
                  placeholder="Coupon (e.g. DISCOUNT10)"
                  className="flex-1 min-w-0 px-2.5 py-1 text-xs rounded-lg bg-canvas border border-line-strong text-ink placeholder:text-ink-muted focus:outline-none focus:border-brand"
                />
                <button
                  type="button"
                  onClick={applyCoupon}
                  className="px-2.5 py-1 text-xs font-semibold rounded-lg bg-elevated border border-line-strong text-ink hover:bg-subtle cursor-pointer"
                >
                  Apply
                </button>
              </div>
              {couponError && <p className="text-[11px] text-rose-700 mt-1">{couponError}</p>}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
