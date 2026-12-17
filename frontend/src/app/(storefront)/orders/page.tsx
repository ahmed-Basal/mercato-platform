"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { ArrowRight, Box, Briefcase } from "lucide-react";
import { OrderRecord } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { formatMoney } from "@/shared/config/env";

export default function OrdersPage() {
  const { isLoggedIn, tenantSlug } = useAuth();

  const { data, isLoading } = useQuery({
    queryKey: ["orders", tenantSlug],
    queryFn: () => clientApi<{ data: OrderRecord[] }>("orders"),
    enabled: isLoggedIn,
  });

  if (!isLoggedIn) {
    return (
      <div className="max-w-lg mx-auto px-4 py-20 text-center space-y-4">
        <Box className="w-12 h-12 text-ink-muted mx-auto" />
        <h1 className="font-display text-2xl font-bold text-ink">Sign in to track orders</h1>
        <Link href="/login" className="inline-block px-6 py-2.5 rounded-xl bg-brand text-white text-xs font-bold">
          Sign In
        </Link>
      </div>
    );
  }

  const orders = data?.data ?? [];

  return (
    <div className="max-w-5xl mx-auto px-4 py-8 space-y-6">
      <div className="pb-5 border-b border-line">
        <span className="text-xs font-bold uppercase tracking-wider text-brand">Order History · /{tenantSlug}</span>
        <h1 className="font-display text-3xl font-extrabold text-ink mt-1">My Orders</h1>
      </div>

      {isLoading ? (
        <div className="h-56 rounded-2xl bg-surface border border-line animate-pulse" />
      ) : orders.length === 0 ? (
        <div className="p-12 text-center rounded-2xl bg-surface border border-line space-y-3">
          <p className="text-sm font-semibold text-ink">You have not placed any orders in /{tenantSlug} yet.</p>
          <Link href="/products" className="inline-block px-5 py-2 rounded-xl bg-brand text-white text-xs font-bold">
            Start Shopping
          </Link>
        </div>
      ) : (
        <div className="space-y-4">
          {orders.map((order) => (
            <Link
              key={order.id}
              href={`/orders/${order.id}`}
              className="block p-5 rounded-2xl bg-surface border border-line hover:border-brand/50 shadow-card transition-all"
            >
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <div className="flex items-center gap-2">
                    <span className="font-display font-bold text-base text-ink">{order.orderNumber}</span>
                    {order.poNumber && (
                      <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-brand-muted text-brand text-[11px] font-bold">
                        <Briefcase className="w-3 h-3" /> {order.poNumber}
                      </span>
                    )}
                  </div>
                  <p className="text-xs text-ink-muted mt-0.5">
                    {new Date(order.createdAt).toLocaleString()} · {order.orderItems.length} item(s) · {order.paymentMethodType.toUpperCase()}
                  </p>
                </div>

                <div className="flex items-center gap-3">
                  <span className="px-2.5 py-1 rounded-full text-[11px] font-bold uppercase bg-elevated border border-line text-ink">
                    {order.status}
                  </span>
                  {order.approvalStatus !== "not_required" && (
                    <span className="px-2.5 py-1 rounded-full text-[11px] font-bold uppercase bg-amber-500/15 text-amber-700">
                      {order.approvalStatus.replace("_", " ")}
                    </span>
                  )}
                  <span className="font-display font-extrabold text-base text-brand tabular-nums">
                    {formatMoney(order.totalOrderPrice, order.currency)}
                  </span>
                  <ArrowRight className="w-4 h-4 text-ink-muted" />
                </div>
              </div>
            </Link>
          ))}
        </div>
      )}
    </div>
  );
}
