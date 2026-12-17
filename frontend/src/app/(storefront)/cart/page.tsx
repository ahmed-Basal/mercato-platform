"use client";

import React, { useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Briefcase, CreditCard, ShoppingBag, Tag, Trash2, Truck } from "lucide-react";
import { AddressItem, CartState, OrganizationRecord } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";
import { formatMoney, resolveMediaUrl } from "@/shared/config/env";

export default function CartPage() {
  const router = useRouter();
  const queryClient = useQueryClient();
  const { isLoggedIn, tenantSlug } = useAuth();
  const { toast } = useToast();

  const [couponCode, setCouponCode] = useState("");
  const [paymentMethod, setPaymentMethod] = useState<"cash" | "card" | "invoice">("cash");
  const [orgId, setOrgId] = useState("");
  const [poNumber, setPoNumber] = useState("");
  const [city, setCity] = useState("Cairo");
  const [details, setDetails] = useState("14 Nile Corniche, Zamalek");
  const [phone, setPhone] = useState("01012345678");
  const [postalCode, setPostalCode] = useState("11211");
  const [checkingOut, setCheckingOut] = useState(false);

  const { data: cartRes, isLoading } = useQuery({
    queryKey: ["cart", tenantSlug],
    queryFn: () => clientApi<{ data: CartState }>("cart"),
    enabled: isLoggedIn,
  });

  const { data: addrRes } = useQuery({
    queryKey: ["addresses"],
    queryFn: () => clientApi<{ data: AddressItem[] }>("addresses"),
    enabled: isLoggedIn,
  });

  const { data: orgsRes } = useQuery({
    queryKey: ["my-orgs", tenantSlug],
    queryFn: () => clientApi<{ data: OrganizationRecord[] }>("organizations"),
    enabled: isLoggedIn,
  });

  const cart = cartRes?.data;
  const items = cart?.cartItems ?? [];
  const orgs = orgsRes?.data ?? [];
  const addresses = addrRes?.data ?? [];

  if (!isLoggedIn) {
    return (
      <div className="max-w-lg mx-auto px-4 py-20 text-center space-y-4">
        <ShoppingBag className="w-12 h-12 text-ink-muted mx-auto" />
        <h1 className="font-display text-2xl font-bold text-ink">Sign in to view your cart</h1>
        <Link href="/login" className="inline-block px-6 py-2.5 rounded-xl bg-brand text-white text-xs font-bold">
          Sign In
        </Link>
      </div>
    );
  }

  const updateQty = async (itemId: string, quantity: number) => {
    try {
      await clientApi(`cart/${itemId}`, { method: "PUT", body: JSON.stringify({ quantity }) });
      queryClient.invalidateQueries({ queryKey: ["cart", tenantSlug] });
    } catch (e) {
      toast(e instanceof ApiError ? e.message : "Could not update quantity", "error");
    }
  };

  const removeItem = async (itemId: string) => {
    await clientApi(`cart/${itemId}`, { method: "DELETE" });
    toast("Item removed", "info");
    queryClient.invalidateQueries({ queryKey: ["cart", tenantSlug] });
  };

  const applyCoupon = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!couponCode.trim()) return;
    try {
      await clientApi("cart/applyCoupon", {
        method: "PUT",
        body: JSON.stringify({ coupon: couponCode.trim() }),
      });
      toast("Coupon applied to cart!", "success");
      queryClient.invalidateQueries({ queryKey: ["cart", tenantSlug] });
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Invalid coupon", "error");
    }
  };

  const handleCheckout = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!cart?.id) return;
    setCheckingOut(true);
    try {
      const shippingAddress = { city, details, phone, postalCode };
      if (paymentMethod === "card") {
        const res = await clientApi<{ mode: string; session?: { url?: string }; order?: { id: string } }>(
          `orders/checkout-session/${cart.id}`,
          { method: "POST", body: JSON.stringify({ shippingAddress }) }
        );
        queryClient.invalidateQueries({ queryKey: ["cart", tenantSlug] });
        queryClient.invalidateQueries({ queryKey: ["orders", tenantSlug] });
        if (res.mode === "stripe" && res.session?.url) {
          window.location.href = res.session.url;
          return;
        }
        toast("Card order placed (Sandbox Stripe Checkout)!", "success");
        router.push(res.order?.id ? `/orders/${res.order.id}` : "/orders");
      } else {
        const res = await clientApi<{ data: { id: string; approvalStatus: string } }>(
          `orders/${cart.id}`,
          {
            method: "POST",
            body: JSON.stringify({
              paymentMethodType: paymentMethod,
              shippingAddress,
              ...(paymentMethod === "invoice" && orgId ? { organizationId: orgId, poNumber: poNumber || `PO-${Date.now()}` } : {}),
            }),
          }
        );
        queryClient.invalidateQueries({ queryKey: ["cart", tenantSlug] });
        queryClient.invalidateQueries({ queryKey: ["orders", tenantSlug] });
        toast(
          res.data.approvalStatus === "pending_approval"
            ? "B2B Order submitted for approver sign-off!"
            : "Order confirmed!",
          "success"
        );
        router.push(`/orders/${res.data.id}`);
      }
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Checkout failed", "error");
    } finally {
      setCheckingOut(false);
    }
  };

  const subtotal = cart?.totalCartPrice ?? 0;
  const effectiveSubtotal = cart?.totalPriceAfterDiscount ?? subtotal;
  const shipping = effectiveSubtotal >= 100 || effectiveSubtotal === 0 ? 0 : 10;
  const grandTotal = effectiveSubtotal + shipping;

  return (
    <div className="max-w-7xl mx-auto px-4 py-8">
      <div className="pb-5 border-b border-line mb-6 flex items-center justify-between">
        <div>
          <span className="text-xs font-bold uppercase tracking-wider text-brand">Checkout · /{tenantSlug}</span>
          <h1 className="font-display text-3xl font-extrabold text-ink mt-1">Shopping Cart</h1>
        </div>
        {items.length > 0 && (
          <button
            type="button"
            onClick={async () => {
              await clientApi("cart", { method: "DELETE" });
              queryClient.invalidateQueries({ queryKey: ["cart", tenantSlug] });
            }}
            className="text-xs font-semibold text-rose-700 hover:underline cursor-pointer"
          >
            Clear Cart
          </button>
        )}
      </div>

      {isLoading ? (
        <div className="h-64 rounded-2xl bg-surface border border-line animate-pulse" />
      ) : items.length === 0 ? (
        <div className="p-14 text-center rounded-2xl bg-surface border border-line space-y-4">
          <ShoppingBag className="w-12 h-12 text-ink-muted mx-auto" />
          <h2 className="font-display text-xl font-bold text-ink">Your cart is empty</h2>
          <Link href="/products" className="inline-block px-6 py-2.5 rounded-xl bg-brand text-white text-xs font-bold">
            Explore Products
          </Link>
        </div>
      ) : (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
          {/* Items */}
          <div className="lg:col-span-7 space-y-4">
            {items.map((item) => (
              <div
                key={item.id}
                className="p-4 rounded-2xl bg-surface border border-line flex items-center gap-4 shadow-card"
              >
                <img
                  src={resolveMediaUrl(item.imageCover)}
                  alt={item.title}
                  className="w-20 h-20 rounded-xl bg-frame object-contain p-2 shrink-0 border border-line"
                />
                <div className="flex-1 min-w-0">
                  <Link href={`/details/${item.productId}`} className="font-bold text-sm text-ink hover:text-brand line-clamp-1">
                    {item.title}
                  </Link>
                  <p className="text-xs text-ink-muted mt-0.5">
                    {[item.color, item.storage, item.size].filter(Boolean).join(" · ") || "Standard"}
                  </p>
                  <p className="text-sm font-extrabold text-brand mt-1">{formatMoney(item.price)}</p>
                </div>
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => updateQty(item.id, item.quantity - 1)}
                    className="w-7 h-7 rounded-lg bg-elevated border border-line font-bold text-xs cursor-pointer"
                  >
                    -
                  </button>
                  <span className="w-6 text-center text-xs font-bold tabular-nums">{item.quantity}</span>
                  <button
                    type="button"
                    onClick={() => updateQty(item.id, item.quantity + 1)}
                    className="w-7 h-7 rounded-lg bg-elevated border border-line font-bold text-xs cursor-pointer"
                  >
                    +
                  </button>
                  <button
                    type="button"
                    onClick={() => removeItem(item.id)}
                    className="p-1.5 text-ink-muted hover:text-rose-700 cursor-pointer ms-1"
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                </div>
              </div>
            ))}

            {/* Coupon Bar */}
            <form onSubmit={applyCoupon} className="p-4 rounded-2xl bg-surface border border-line flex items-center gap-2">
              <Tag className="w-4 h-4 text-brand shrink-0" />
              <input
                value={couponCode}
                onChange={(e) => setCouponCode(e.target.value)}
                placeholder="Enter promo code (DISCOUNT10, WELCOME20, FLAT25)"
                className="flex-1 bg-transparent text-sm text-ink focus:outline-none"
              />
              <button
                type="submit"
                className="px-4 py-2 rounded-xl bg-elevated border border-line-strong text-xs font-bold text-ink hover:bg-subtle cursor-pointer"
              >
                Apply
              </button>
            </form>
          </div>

          {/* Checkout Form */}
          <form onSubmit={handleCheckout} className="lg:col-span-5 p-6 rounded-2xl bg-surface border border-line space-y-5 shadow-card">
            <h2 className="font-display text-lg font-bold text-ink">Order Summary &amp; Checkout</h2>

            <div className="space-y-2 text-sm border-b border-line pb-4">
              <div className="flex justify-between text-ink-secondary">
                <span>Subtotal</span>
                <span className="font-semibold text-ink tabular-nums">{formatMoney(subtotal)}</span>
              </div>
              {cart?.totalPriceAfterDiscount != null && (
                <div className="flex justify-between text-emerald-700 dark:text-emerald-400">
                  <span>Coupon Discount</span>
                  <span className="font-semibold tabular-nums">-{formatMoney(subtotal - cart.totalPriceAfterDiscount)}</span>
                </div>
              )}
              <div className="flex justify-between text-ink-secondary">
                <span>Shipping</span>
                <span className="font-semibold text-ink">{shipping === 0 ? "FREE" : formatMoney(shipping)}</span>
              </div>
              <div className="flex justify-between text-base font-extrabold text-ink pt-2 border-t border-line">
                <span>Total</span>
                <span className="text-brand tabular-nums">{formatMoney(grandTotal)}</span>
              </div>
            </div>

            {/* Saved address picker */}
            {addresses.length > 0 && (
              <div className="space-y-1.5">
                <label className="text-xs font-semibold text-ink-secondary">Quick-fill Saved Address</label>
                <div className="flex flex-wrap gap-2">
                  {addresses.map((a) => (
                    <button
                      key={a.id}
                      type="button"
                      onClick={() => {
                        setCity(a.city || "");
                        setDetails(a.details || "");
                        setPhone(a.phone || "");
                        setPostalCode(a.postalCode || "");
                      }}
                      className="px-3 py-1 rounded-lg bg-elevated border border-line text-xs font-semibold text-ink hover:border-brand cursor-pointer"
                    >
                      {a.alias || a.city}
                    </button>
                  ))}
                </div>
              </div>
            )}

            <div className="grid grid-cols-2 gap-3">
              <input value={city} onChange={(e) => setCity(e.target.value)} required placeholder="City" className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink" />
              <input value={phone} onChange={(e) => setPhone(e.target.value)} required placeholder="Phone" className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink" />
              <input value={details} onChange={(e) => setDetails(e.target.value)} required placeholder="Street Address" className="col-span-2 px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink" />
            </div>

            {/* Payment Method */}
            <div className="space-y-2">
              <label className="text-xs font-bold uppercase tracking-wider text-ink-muted block">Payment Method</label>
              <div className="grid grid-cols-3 gap-2">
                <button
                  type="button"
                  onClick={() => setPaymentMethod("cash")}
                  className={`p-2.5 rounded-xl border text-xs font-semibold flex flex-col items-center gap-1 cursor-pointer ${
                    paymentMethod === "cash" ? "border-brand bg-brand-muted text-brand" : "border-line bg-elevated text-ink-secondary"
                  }`}
                >
                  <Truck className="w-4 h-4" /> Cash (COD)
                </button>
                <button
                  type="button"
                  onClick={() => setPaymentMethod("card")}
                  className={`p-2.5 rounded-xl border text-xs font-semibold flex flex-col items-center gap-1 cursor-pointer ${
                    paymentMethod === "card" ? "border-brand bg-brand-muted text-brand" : "border-line bg-elevated text-ink-secondary"
                  }`}
                >
                  <CreditCard className="w-4 h-4" /> Stripe Card
                </button>
                <button
                  type="button"
                  onClick={() => setPaymentMethod("invoice")}
                  className={`p-2.5 rounded-xl border text-xs font-semibold flex flex-col items-center gap-1 cursor-pointer ${
                    paymentMethod === "invoice" ? "border-brand bg-brand-muted text-brand" : "border-line bg-elevated text-ink-secondary"
                  }`}
                >
                  <Briefcase className="w-4 h-4" /> B2B PO
                </button>
              </div>
            </div>

            {paymentMethod === "invoice" && (
              <div className="p-3.5 rounded-xl bg-elevated border border-line space-y-2.5">
                <select
                  value={orgId}
                  onChange={(e) => setOrgId(e.target.value)}
                  required
                  className="w-full px-3 py-2 rounded-lg bg-surface border border-line text-xs text-ink"
                >
                  <option value="">Select B2B Organization...</option>
                  {orgs.map((o) => (
                    <option key={o.id} value={o.id}>
                      {o.name} (Budget left: {formatMoney((o.monthlyBudgetCents - o.spentThisMonthCents) / 100)})
                    </option>
                  ))}
                </select>
                <input
                  value={poNumber}
                  onChange={(e) => setPoNumber(e.target.value)}
                  required
                  placeholder="PO Number (e.g. PO-2026-441)"
                  className="w-full px-3 py-2 rounded-lg bg-surface border border-line text-xs text-ink"
                />
              </div>
            )}

            <button
              type="submit"
              disabled={checkingOut}
              className="w-full py-3 rounded-xl bg-brand hover:bg-brand-hover text-white text-sm font-bold shadow-brand cursor-pointer disabled:opacity-50"
            >
              {checkingOut ? "Processing..." : paymentMethod === "card" ? "Pay with Stripe Checkout" : "Place Order"}
            </button>
          </form>
        </div>
      )}
    </div>
  );
}
