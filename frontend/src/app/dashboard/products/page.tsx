"use client";

import React, { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus, Trash2, X } from "lucide-react";
import { BrandItem, CategoryItem, ProductItem } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";
import { formatMoney, resolveMediaUrl } from "@/shared/config/env";

export default function ProductsManagementPage() {
  const { tenantSlug } = useAuth();
  const { toast } = useToast();
  const queryClient = useQueryClient();

  const [showModal, setShowModal] = useState(false);
  const [title, setTitle] = useState("");
  const [description, setDescription] = useState("");
  const [price, setPrice] = useState("199");
  const [quantity, setQuantity] = useState("20");
  const [categoryId, setCategoryId] = useState("");
  const [brandId, setBrandId] = useState("");

  const { data: prodRes, isLoading } = useQuery({
    queryKey: ["admin-products", tenantSlug],
    queryFn: () => clientApi<{ data: ProductItem[] }>("products?limit=50"),
  });
  const { data: catRes } = useQuery({
    queryKey: ["categories", tenantSlug],
    queryFn: () => clientApi<{ data: CategoryItem[] }>("categories"),
  });
  const { data: brandRes } = useQuery({
    queryKey: ["brands", tenantSlug],
    queryFn: () => clientApi<{ data: BrandItem[] }>("brands"),
  });

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await clientApi("products", {
        method: "POST",
        body: JSON.stringify({
          title,
          description: description || "Curated Mercato catalog item.",
          price: Number(price),
          quantity: Number(quantity),
          categoryId: categoryId || null,
          brandId: brandId || null,
        }),
      });
      toast("Product created!", "success");
      setShowModal(false);
      setTitle("");
      setDescription("");
      queryClient.invalidateQueries({ queryKey: ["admin-products", tenantSlug] });
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Could not create product", "error");
    }
  };

  const handleDelete = async (id: string) => {
    await clientApi(`products/${id}`, { method: "DELETE" });
    toast("Product deleted", "info");
    queryClient.invalidateQueries({ queryKey: ["admin-products", tenantSlug] });
  };

  return (
    <div className="space-y-6">
      <div className="flex items-end justify-between gap-4">
        <div>
          <span className="text-xs font-bold uppercase tracking-wider text-brand">Catalog · /{tenantSlug}</span>
          <h1 className="font-display text-2xl sm:text-3xl font-extrabold text-ink mt-0.5">Products Management</h1>
        </div>
        <button
          type="button"
          onClick={() => setShowModal(true)}
          className="px-4 py-2.5 rounded-xl bg-brand text-white text-xs font-bold flex items-center gap-1.5 shadow-brand cursor-pointer"
        >
          <Plus className="w-4 h-4" /> New Product
        </button>
      </div>

      <div className="rounded-2xl bg-surface border border-line shadow-card overflow-x-auto">
        {isLoading ? (
          <div className="p-8 text-xs text-ink-muted">Loading products...</div>
        ) : (
          <table className="w-full text-xs text-left">
            <thead className="bg-elevated border-b border-line text-ink-muted uppercase">
              <tr>
                <th className="py-3 px-4">Product</th>
                <th className="py-3 px-4">Category</th>
                <th className="py-3 px-4">Price</th>
                <th className="py-3 px-4">Stock</th>
                <th className="py-3 px-4">Sold</th>
                <th className="py-3 px-4 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {(prodRes?.data ?? []).map((p) => (
                <tr key={p.id}>
                  <td className="py-3 px-4 flex items-center gap-3">
                    <img src={resolveMediaUrl(p.imageCover)} alt={p.title} className="w-10 h-10 rounded-lg bg-frame object-contain p-1 border border-line shrink-0" />
                    <span className="font-bold text-ink line-clamp-1">{p.title}</span>
                  </td>
                  <td className="py-3 px-4 text-ink-secondary">{p.category?.name || "—"}</td>
                  <td className="py-3 px-4 font-bold text-brand tabular-nums">{formatMoney(p.priceAfterDiscount ?? p.price)}</td>
                  <td className="py-3 px-4 tabular-nums">{p.quantity}</td>
                  <td className="py-3 px-4 tabular-nums">{p.sold}</td>
                  <td className="py-3 px-4 text-right">
                    <button type="button" onClick={() => handleDelete(p.id)} className="p-1.5 text-ink-muted hover:text-rose-700 cursor-pointer">
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>

      {showModal && (
        <div className="fixed inset-0 z-[10020] bg-black/50 flex items-center justify-center p-4">
          <form onSubmit={handleCreate} className="max-w-md w-full p-6 rounded-2xl bg-surface border border-line shadow-2xl space-y-3.5">
            <div className="flex items-center justify-between">
              <h2 className="font-display text-lg font-bold text-ink">Add Catalog Product</h2>
              <button type="button" onClick={() => setShowModal(false)} className="cursor-pointer"><X className="w-5 h-5" /></button>
            </div>
            <input required value={title} onChange={(e) => setTitle(e.target.value)} placeholder="Product title" className="w-full px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink" />
            <textarea rows={2} value={description} onChange={(e) => setDescription(e.target.value)} placeholder="Description" className="w-full px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink" />
            <div className="grid grid-cols-2 gap-3">
              <input type="number" required value={price} onChange={(e) => setPrice(e.target.value)} placeholder="Price ($)" className="px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink" />
              <input type="number" required value={quantity} onChange={(e) => setQuantity(e.target.value)} placeholder="Stock qty" className="px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink" />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <select value={categoryId} onChange={(e) => setCategoryId(e.target.value)} className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink">
                <option value="">Category</option>
                {(catRes?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
              <select value={brandId} onChange={(e) => setBrandId(e.target.value)} className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink">
                <option value="">Brand</option>
                {(brandRes?.data ?? []).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
              </select>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowModal(false)} className="px-4 py-2 rounded-xl bg-elevated text-xs font-semibold cursor-pointer">Cancel</button>
              <button type="submit" className="px-5 py-2 rounded-xl bg-brand text-white text-xs font-bold cursor-pointer">Create Product</button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}
