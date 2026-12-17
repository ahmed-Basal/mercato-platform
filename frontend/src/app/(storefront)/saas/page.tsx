"use client";

import React, { useState } from "react";
import { useRouter } from "next/navigation";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowRight, CheckCircle2, Plus, ShieldCheck, Store, X } from "lucide-react";
import { PublicStore } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";

export default function SaasHubPage() {
  const router = useRouter();
  const queryClient = useQueryClient();
  const { isLoggedIn, tenantSlug, switchTenant, onboardStore } = useAuth();
  const { toast } = useToast();

  const [showOnboard, setShowOnboard] = useState(false);
  const [storeName, setStoreName] = useState("");
  const [storeSlug, setStoreSlug] = useState("");
  const [storeTagline, setStoreTagline] = useState("");
  const [planCode, setPlanCode] = useState("free");
  const [submitting, setSubmitting] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ["public-stores"],
    queryFn: () => clientApi<{ data: PublicStore[] }>("tenants/public"),
  });

  const stores = data?.data ?? [];

  const handleSwitch = async (slug: string) => {
    try {
      await switchTenant(slug);
      toast(`Switched active storefront to /${slug}`, "success");
      router.push("/products");
    } catch (e) {
      toast(e instanceof ApiError ? e.message : "Could not switch store", "error");
    }
  };

  const handleOnboard = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!isLoggedIn) {
      toast("Please sign in or register first to launch an isolated store", "info");
      router.push("/register");
      return;
    }
    setSubmitting(true);
    try {
      const created = await onboardStore({
        name: storeName,
        slug: storeSlug || storeName,
        tagline: storeTagline,
        planCode,
      });
      toast(`Store /${created.slug} provisioned with PostgreSQL RLS!`, "success");
      setShowOnboard(false);
      queryClient.invalidateQueries({ queryKey: ["public-stores"] });
      router.push("/dashboard/billing");
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Store provisioning failed", "error");
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="max-w-7xl mx-auto px-4 py-10 space-y-8">
      <div className="flex flex-col md:flex-row md:items-end justify-between gap-4 pb-6 border-b border-line">
        <div>
          <span className="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-brand">
            <ShieldCheck className="w-4 h-4" /> PostgreSQL FORCE RLS Multi-Tenancy
          </span>
          <h1 className="font-display text-3xl sm:text-4xl font-extrabold text-ink mt-1">
            Storefront Directory &amp; Merchant Onboarding
          </h1>
          <p className="text-sm text-ink-secondary mt-2 max-w-2xl">
            Switch seamlessly between isolated tenant storefronts or provision a brand-new merchant store with its own catalog, quotas, B2B workspaces, and Stripe billing.
          </p>
        </div>

        <button
          type="button"
          onClick={() => {
            if (!isLoggedIn) {
              toast("Sign in or create an account to launch a new store", "info");
              router.push("/register");
              return;
            }
            setShowOnboard(true);
          }}
          className="px-5 py-3 rounded-xl bg-brand hover:bg-brand-hover text-white text-xs font-bold flex items-center gap-2 shadow-brand cursor-pointer shrink-0"
        >
          <Plus className="w-4 h-4" />
          <span>Launch New Store</span>
        </button>
      </div>

      {/* Storefront Cards */}
      {isLoading ? (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          {Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-56 rounded-2xl bg-surface border border-line animate-pulse" />
          ))}
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          {stores.map((store) => {
            const isActive = store.slug === tenantSlug;
            return (
              <div
                key={store.id}
                className={`p-6 rounded-2xl bg-surface border flex flex-col justify-between gap-5 shadow-card transition-all ${
                  isActive ? "border-brand ring-1 ring-brand/30" : "border-line hover:border-brand/40"
                }`}
              >
                <div className="space-y-3">
                  <div className="flex items-start justify-between gap-2">
                    <div className="flex items-center gap-3">
                      <div
                        className="w-10 h-10 rounded-xl flex items-center justify-center text-white font-display font-bold text-sm shrink-0"
                        style={{ backgroundColor: store.primaryColor || "#B44B2A" }}
                      >
                        <Store className="w-5 h-5" />
                      </div>
                      <div>
                        <h2 className="font-display font-bold text-base text-ink">{store.name}</h2>
                        <p className="text-xs font-mono text-brand">/s/{store.slug}</p>
                      </div>
                    </div>
                    <span className="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-elevated border border-line text-ink-secondary">
                      {store.planName}
                    </span>
                  </div>

                  <p className="text-xs text-ink-secondary leading-relaxed">
                    {store.tagline || store.description || "Isolated multi-tenant Mercato storefront."}
                  </p>

                  <div className="flex flex-wrap gap-2 text-[11px] font-semibold text-ink-muted">
                    <span className="px-2 py-0.5 rounded bg-elevated border border-line">
                      Isolation: {store.isolationTier} + RLS
                    </span>
                    <span className="px-2 py-0.5 rounded bg-elevated border border-line">
                      {store.productsCount} products
                    </span>
                  </div>
                </div>

                <button
                  type="button"
                  onClick={() => handleSwitch(store.slug)}
                  className={`w-full py-2.5 px-4 rounded-xl text-xs font-bold flex items-center justify-center gap-2 transition-all cursor-pointer ${
                    isActive
                      ? "bg-brand-muted text-brand border border-brand/30"
                      : "bg-ink dark:bg-brand text-white hover:opacity-90"
                  }`}
                >
                  {isActive ? (
                    <>
                      <CheckCircle2 className="w-4 h-4" />
                      <span>Active Storefront (Switch to Storefront)</span>
                    </>
                  ) : (
                    <>
                      <span>Switch to Storefront</span>
                      <ArrowRight className="w-3.5 h-3.5" />
                    </>
                  )}
                </button>
              </div>
            );
          })}
        </div>
      )}

      {/* Onboarding Modal */}
      {showOnboard && (
        <div className="fixed inset-0 z-[10020] bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="max-w-lg w-full rounded-2xl bg-surface border border-line p-6 shadow-2xl space-y-5">
            <div className="flex items-center justify-between">
              <h2 className="font-display text-xl font-bold text-ink">
                Provision Isolated Merchant Storefront
              </h2>
              <button
                type="button"
                onClick={() => setShowOnboard(false)}
                className="p-1.5 rounded-lg text-ink-muted hover:text-ink cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleOnboard} className="space-y-4">
              <div>
                <label htmlFor="storeName" className="text-xs font-semibold text-ink-secondary block mb-1">
                  Store Name
                </label>
                <input
                  id="storeName"
                  required
                  value={storeName}
                  onChange={(e) => {
                    setStoreName(e.target.value);
                    if (!storeSlug) {
                      setStoreSlug(
                        e.target.value
                          .toLowerCase()
                          .replace(/[^a-z0-9]+/g, "-")
                          .replace(/^-|-$/g, "")
                      );
                    }
                  }}
                  placeholder="e.g. Cairo Atelier"
                  className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink focus:outline-none focus:border-brand"
                />
              </div>

              <div>
                <label htmlFor="storeSlug" className="text-xs font-semibold text-ink-secondary block mb-1">
                  Store URL Slug
                </label>
                <input
                  id="storeSlug"
                  required
                  value={storeSlug}
                  onChange={(e) => setStoreSlug(e.target.value)}
                  placeholder="cairo-atelier"
                  className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm font-mono text-ink focus:outline-none focus:border-brand"
                />
              </div>

              <div>
                <label htmlFor="storeTagline" className="text-xs font-semibold text-ink-secondary block mb-1">
                  Tagline
                </label>
                <input
                  id="storeTagline"
                  value={storeTagline}
                  onChange={(e) => setStoreTagline(e.target.value)}
                  placeholder="Editorial hardware and curated essentials"
                  className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink focus:outline-none focus:border-brand"
                />
              </div>

              <div>
                <label htmlFor="planCode" className="text-xs font-semibold text-ink-secondary block mb-1">
                  Initial Plan
                </label>
                <select
                  id="planCode"
                  value={planCode}
                  onChange={(e) => setPlanCode(e.target.value)}
                  className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink"
                >
                  <option value="free">Starter Free ($0/mo — Pool + RLS)</option>
                  <option value="pro">Growth Pro ($49/mo — B2B Enabled)</option>
                  <option value="enterprise">Enterprise Bridge ($199/mo)</option>
                </select>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowOnboard(false)}
                  className="px-4 py-2.5 rounded-xl bg-elevated border border-line text-xs font-semibold text-ink cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={submitting}
                  className="px-5 py-2.5 rounded-xl bg-brand hover:bg-brand-hover text-white text-xs font-bold shadow-brand cursor-pointer disabled:opacity-50"
                >
                  {submitting ? "Provisioning..." : "Create Isolated Store"}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
