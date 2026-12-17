"use client";

import React, { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus, Trash2 } from "lucide-react";
import { CouponItem } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";

export default function CouponsManagementPage() {
  const { tenantSlug } = useAuth();
  const { toast } = useToast();
  const queryClient = useQueryClient();

  const [name, setName] = useState("");
  const [discount, setDiscount] = useState("15");
  const [discountType, setDiscountType] = useState<"percentage" | "fixed">("percentage");
  const [expire, setExpire] = useState("2027-12-31");

  const { data } = useQuery({
    queryKey: ["admin-coupons", tenantSlug],
    queryFn: () => clientApi<{ data: CouponItem[] }>("coupons"),
  });

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await clientApi("coupons", {
        method: "POST",
        body: JSON.stringify({ name, discount: Number(discount), discountType, expire }),
      });
      setName("");
      toast("Coupon created!", "success");
      queryClient.invalidateQueries({ queryKey: ["admin-coupons", tenantSlug] });
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Failed", "error");
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <span className="text-xs font-bold uppercase tracking-wider text-brand">Promotions · /{tenantSlug}</span>
        <h1 className="font-display text-2xl sm:text-3xl font-extrabold text-ink mt-0.5">Coupons Management</h1>
      </div>

      <form onSubmit={handleCreate} className="p-4 rounded-2xl bg-surface border border-line flex flex-wrap gap-2 shadow-card">
        <input required value={name} onChange={(e) => setName(e.target.value)} placeholder="CODE (e.g. WINTER15)" className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs font-mono uppercase text-ink" />
        <input type="number" required value={discount} onChange={(e) => setDiscount(e.target.value)} placeholder="Discount" className="w-24 px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink" />
        <select value={discountType} onChange={(e) => setDiscountType(e.target.value as "percentage" | "fixed")} className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink">
          <option value="percentage">% Percentage</option>
          <option value="fixed">$ Fixed Amount</option>
        </select>
        <input type="date" required value={expire} onChange={(e) => setExpire(e.target.value)} className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink" />
        <button type="submit" className="px-4 py-2 rounded-xl bg-brand text-white text-xs font-bold flex items-center gap-1 cursor-pointer">
          <Plus className="w-4 h-4" /> Create
        </button>
      </form>

      <div className="rounded-2xl bg-surface border border-line shadow-card overflow-x-auto">
        <table className="w-full text-xs text-left">
          <thead className="bg-elevated border-b border-line text-ink-muted uppercase">
            <tr>
              <th className="py-3 px-4">Code</th>
              <th className="py-3 px-4">Discount</th>
              <th className="py-3 px-4">Usage</th>
              <th className="py-3 px-4">Expires</th>
              <th className="py-3 px-4 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-line">
            {(data?.data ?? []).map((c) => (
              <tr key={c.id}>
                <td className="py-3 px-4 font-mono font-bold text-brand">{c.name}</td>
                <td className="py-3 px-4 font-semibold text-ink">
                  {c.discountType === "fixed" ? `$${c.discount}` : `${c.discount}%`}
                </td>
                <td className="py-3 px-4 tabular-nums">{c.usedCount} / {c.maxUses ?? "∞"}</td>
                <td className="py-3 px-4 text-ink-secondary">{new Date(c.expire).toLocaleDateString()}</td>
                <td className="py-3 px-4 text-right">
                  <button
                    type="button"
                    onClick={async () => {
                      await clientApi(`coupons/${c.id}`, { method: "DELETE" });
                      queryClient.invalidateQueries({ queryKey: ["admin-coupons", tenantSlug] });
                    }}
                    className="p-1.5 text-ink-muted hover:text-rose-700 cursor-pointer"
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
