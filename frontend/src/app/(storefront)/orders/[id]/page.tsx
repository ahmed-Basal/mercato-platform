"use client";

import React, { use } from "react";
import Link from "next/link";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Printer, Truck, XCircle } from "lucide-react";
import { OrderRecord } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";
import { formatMoney, resolveMediaUrl } from "@/shared/config/env";

export default function OrderDetailPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = use(params);
  const queryClient = useQueryClient();
  const { tenantSlug } = useAuth();
  const { toast } = useToast();

  const { data, isLoading } = useQuery({
    queryKey: ["order-detail", tenantSlug, id],
    queryFn: () => clientApi<{ data: OrderRecord }>(`orders/${id}`),
  });

  const order = data?.data;

  if (isLoading) {
    return <div className="max-w-4xl mx-auto px-4 py-12 text-sm text-ink-muted">Loading receipt...</div>;
  }

  if (!order) {
    return (
      <div className="max-w-lg mx-auto px-4 py-16 text-center space-y-3">
        <h1 className="font-display text-2xl font-bold">Order Not Found</h1>
        <Link href="/orders" className="text-xs font-bold text-brand underline">Back to Orders</Link>
      </div>
    );
  }

  const canCancel = !["shipped", "delivered", "cancelled", "refunded"].includes(order.status);

  const handleCancel = async () => {
    try {
      await clientApi(`orders/${order.id}/cancel`, { method: "PUT", body: JSON.stringify({ reason: "Customer requested cancellation" }) });
      toast("Order cancelled and stock restored", "info");
      queryClient.invalidateQueries({ queryKey: ["order-detail", tenantSlug, id] });
    } catch (e) {
      toast(e instanceof ApiError ? e.message : "Could not cancel order", "error");
    }
  };

  return (
    <div className="max-w-4xl mx-auto px-4 py-8 space-y-6">
      <div className="flex items-center justify-between no-print">
        <Link href="/orders" className="inline-flex items-center gap-1.5 text-xs font-semibold text-ink-secondary hover:text-brand">
          <ArrowLeft className="w-3.5 h-3.5" /> Back to Orders
        </Link>
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => window.print()}
            className="px-3.5 py-2 rounded-xl bg-surface border border-line text-xs font-semibold text-ink flex items-center gap-1.5 cursor-pointer"
          >
            <Printer className="w-3.5 h-3.5" /> Print Receipt
          </button>
          {canCancel && (
            <button
              type="button"
              onClick={handleCancel}
              className="px-3.5 py-2 rounded-xl bg-rose-500/10 text-rose-700 border border-rose-500/30 text-xs font-semibold flex items-center gap-1.5 cursor-pointer"
            >
              <XCircle className="w-3.5 h-3.5" /> Cancel Order
            </button>
          )}
        </div>
      </div>

      <div className="p-6 sm:p-8 rounded-2xl bg-surface border border-line shadow-card space-y-6">
        <div className="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-5">
          <div>
            <p className="text-xs font-bold uppercase tracking-wider text-brand">Order Receipt</p>
            <h1 className="font-display text-2xl font-extrabold text-ink mt-1">{order.orderNumber}</h1>
            <p className="text-xs text-ink-muted mt-1">{new Date(order.createdAt).toLocaleString()}</p>
          </div>
          <div className="flex flex-wrap gap-2">
            <span className="px-3 py-1 rounded-full text-xs font-bold uppercase bg-elevated border border-line text-ink">
              {order.status}
            </span>
            <span className={`px-3 py-1 rounded-full text-xs font-bold uppercase ${order.isPaid ? "bg-emerald-500/15 text-emerald-700" : "bg-amber-500/15 text-amber-700"}`}>
              {order.isPaid ? "Paid" : "Unpaid"}
            </span>
            {order.poNumber && (
              <span className="px-3 py-1 rounded-full text-xs font-bold bg-brand-muted text-brand">
                PO: {order.poNumber} ({order.approvalStatus.replace("_", " ")})
              </span>
            )}
          </div>
        </div>

        {/* Tracking & Shipping */}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
          <div className="p-4 rounded-xl bg-elevated border border-line space-y-1">
            <p className="font-bold text-ink uppercase tracking-wider">Shipping Destination</p>
            <p className="text-ink-secondary">{order.customerName}</p>
            <p className="text-ink-secondary">{order.shippingAddress.details}</p>
            <p className="text-ink-secondary">{order.shippingAddress.city} {order.shippingAddress.postalCode}</p>
            <p className="text-ink-muted">{order.shippingAddress.phone}</p>
          </div>
          <div className="p-4 rounded-xl bg-elevated border border-line space-y-1">
            <p className="font-bold text-ink uppercase tracking-wider flex items-center gap-1.5">
              <Truck className="w-3.5 h-3.5 text-brand" /> Fulfillment &amp; Carrier
            </p>
            <p className="text-ink-secondary">Payment: {order.paymentMethodType.toUpperCase()}</p>
            <p className="text-ink-secondary">Carrier: {order.carrier || "Pending assignment"}</p>
            <p className="text-ink-secondary">Tracking: {order.trackingNumber || "—"}</p>
          </div>
        </div>

        {/* Line Items */}
        <div className="divide-y divide-line border-t border-b border-line">
          {order.orderItems.map((it) => (
            <div key={it.id} className="py-3.5 flex items-center gap-4">
              <img
                src={resolveMediaUrl(it.productImage)}
                alt={it.productTitle}
                className="w-14 h-14 rounded-lg bg-frame object-contain p-1 border border-line"
              />
              <div className="flex-1 min-w-0">
                <p className="font-bold text-sm text-ink truncate">{it.productTitle}</p>
                <p className="text-xs text-ink-muted">
                  Qty {it.quantity} × {formatMoney(it.price, order.currency)}
                  {it.color ? ` · ${it.color}` : ""}
                  {it.storage ? ` · ${it.storage}` : ""}
                </p>
              </div>
              <span className="font-bold text-sm text-ink tabular-nums">
                {formatMoney(it.price * it.quantity, order.currency)}
              </span>
            </div>
          ))}
        </div>

        <div className="flex flex-col items-end space-y-1 text-sm">
          {order.discountAmount > 0 && (
            <p className="text-emerald-700">Discount: -{formatMoney(order.discountAmount, order.currency)}</p>
          )}
          <p className="text-ink-secondary">Shipping: {order.shippingPrice === 0 ? "FREE" : formatMoney(order.shippingPrice, order.currency)}</p>
          <p className="font-display text-xl font-extrabold text-brand pt-1">
            Total: {formatMoney(order.totalOrderPrice, order.currency)}
          </p>
        </div>
      </div>
    </div>
  );
}
