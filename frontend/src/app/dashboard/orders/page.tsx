"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { RotateCcw } from "lucide-react";
import { OrderRecord } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";
import { formatMoney } from "@/shared/config/env";

export default function OrdersManagementPage() {
  const { tenantSlug } = useAuth();
  const { toast } = useToast();
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: ["admin-orders", tenantSlug],
    queryFn: () => clientApi<{ data: OrderRecord[] }>("orders"),
  });

  const updateOrder = async (id: string, body: Record<string, unknown>, label: string) => {
    try {
      await clientApi(`orders/${id}/status`, { method: "PUT", body: JSON.stringify(body) });
      toast(label, "success");
      queryClient.invalidateQueries({ queryKey: ["admin-orders", tenantSlug] });
    } catch (e) {
      toast(e instanceof ApiError ? e.message : "Update failed", "error");
    }
  };

  const refundOrder = async (id: string) => {
    try {
      await clientApi(`orders/${id}/refund`, { method: "POST" });
      toast("Order refunded & inventory restored!", "info");
      queryClient.invalidateQueries({ queryKey: ["admin-orders", tenantSlug] });
    } catch (e) {
      toast(e instanceof ApiError ? e.message : "Refund failed", "error");
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <span className="text-xs font-bold uppercase tracking-wider text-brand">Fulfillment · /{tenantSlug}</span>
        <h1 className="font-display text-2xl sm:text-3xl font-extrabold text-ink mt-0.5">Orders Management</h1>
      </div>

      <div className="rounded-2xl bg-surface border border-line shadow-card overflow-x-auto">
        {isLoading ? (
          <div className="p-8 text-xs text-ink-muted">Loading orders...</div>
        ) : (
          <table className="w-full text-xs text-left">
            <thead className="bg-elevated border-b border-line text-ink-muted uppercase">
              <tr>
                <th className="py-3 px-4">Order #</th>
                <th className="py-3 px-4">Customer</th>
                <th className="py-3 px-4">Payment</th>
                <th className="py-3 px-4">Status</th>
                <th className="py-3 px-4">Total</th>
                <th className="py-3 px-4 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {(data?.data ?? []).map((o) => (
                <tr key={o.id}>
                  <td className="py-3 px-4">
                    <p className="font-bold text-ink">{o.orderNumber}</p>
                    {o.poNumber && <p className="text-[10px] text-brand font-semibold">{o.poNumber}</p>}
                  </td>
                  <td className="py-3 px-4 text-ink-secondary">{o.customerName || o.customerEmail}</td>
                  <td className="py-3 px-4">
                    <span className={`px-2 py-0.5 rounded font-bold uppercase ${o.isPaid ? "bg-emerald-500/15 text-emerald-700" : "bg-amber-500/15 text-amber-700"}`}>
                      {o.paymentMethodType} · {o.isPaid ? "Paid" : "Unpaid"}
                    </span>
                  </td>
                  <td className="py-3 px-4">
                    <select
                      value={o.status}
                      onChange={(e) => updateOrder(o.id, { status: e.target.value }, `Status set to ${e.target.value}`)}
                      className="px-2 py-1 rounded-lg bg-elevated border border-line text-xs text-ink"
                    >
                      {["pending", "confirmed", "processing", "shipped", "delivered", "cancelled", "refunded"].map((s) => (
                        <option key={s} value={s}>{s}</option>
                      ))}
                    </select>
                  </td>
                  <td className="py-3 px-4 font-bold text-brand tabular-nums">{formatMoney(o.totalOrderPrice)}</td>
                  <td className="py-3 px-4 text-right space-x-2">
                    {!o.isPaid && (
                      <button
                        type="button"
                        onClick={() => updateOrder(o.id, { isPaid: true }, "Marked as paid")}
                        className="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-semibold cursor-pointer"
                      >
                        Mark Paid
                      </button>
                    )}
                    {o.status !== "refunded" && o.status !== "cancelled" && (
                      <button
                        type="button"
                        onClick={() => refundOrder(o.id)}
                        className="px-2.5 py-1 rounded-lg bg-rose-500/10 text-rose-700 border border-rose-500/30 font-semibold inline-flex items-center gap-1 cursor-pointer"
                      >
                        <RotateCcw className="w-3 h-3" /> Refund
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>
    </div>
  );
}
