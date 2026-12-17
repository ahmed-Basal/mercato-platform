"use client";

import Link from "next/link";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Heart } from "lucide-react";
import { ProductItem } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { ProductCard } from "@/features/catalog/ProductCard";

export default function WishlistPage() {
  const { isLoggedIn, tenantSlug } = useAuth();
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: ["wishlist", tenantSlug],
    queryFn: () => clientApi<{ data: ProductItem[] }>("wishlist"),
    enabled: isLoggedIn,
  });

  if (!isLoggedIn) {
    return (
      <div className="max-w-lg mx-auto px-4 py-20 text-center space-y-4">
        <Heart className="w-12 h-12 text-ink-muted mx-auto" />
        <h1 className="font-display text-2xl font-bold text-ink">Sign in to view your wishlist</h1>
        <Link href="/login" className="inline-block px-6 py-2.5 rounded-xl bg-brand text-white text-xs font-bold">
          Sign In
        </Link>
      </div>
    );
  }

  const items = data?.data ?? [];

  return (
    <div className="max-w-7xl mx-auto px-4 py-8 space-y-6">
      <div className="pb-5 border-b border-line">
        <span className="text-xs font-bold uppercase tracking-wider text-brand">Saved Items · /{tenantSlug}</span>
        <h1 className="font-display text-3xl font-extrabold text-ink mt-1">My Wishlist</h1>
      </div>

      {isLoading ? (
        <div className="h-64 rounded-2xl bg-surface border border-line animate-pulse" />
      ) : items.length === 0 ? (
        <div className="p-14 text-center rounded-2xl bg-surface border border-line space-y-3">
          <Heart className="w-10 h-10 text-ink-muted mx-auto" />
          <p className="text-sm font-semibold text-ink">No saved items yet.</p>
          <Link href="/products" className="inline-block px-5 py-2 rounded-xl bg-brand text-white text-xs font-bold">
            Discover Products
          </Link>
        </div>
      ) : (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
          {items.map((p) => (
            <ProductCard
              key={p.id}
              product={p}
              inWishlist
              onWishlistChange={() => queryClient.invalidateQueries({ queryKey: ["wishlist", tenantSlug] })}
            />
          ))}
        </div>
      )}
    </div>
  );
}
