"use client";

import React, { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus, Trash2 } from "lucide-react";
import { CategoryItem } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";

export default function CategoriesManagementPage() {
  const { tenantSlug } = useAuth();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [name, setName] = useState("");

  const { data } = useQuery({
    queryKey: ["admin-categories", tenantSlug],
    queryFn: () => clientApi<{ data: CategoryItem[] }>("categories"),
  });

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await clientApi("categories", { method: "POST", body: JSON.stringify({ name }) });
      setName("");
      toast("Category created!", "success");
      queryClient.invalidateQueries({ queryKey: ["admin-categories", tenantSlug] });
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Failed", "error");
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <span className="text-xs font-bold uppercase tracking-wider text-brand">Catalog · /{tenantSlug}</span>
        <h1 className="font-display text-2xl sm:text-3xl font-extrabold text-ink mt-0.5">Categories Management</h1>
      </div>

      <form onSubmit={handleCreate} className="p-4 rounded-2xl bg-surface border border-line flex gap-2 max-w-lg shadow-card">
        <input required value={name} onChange={(e) => setName(e.target.value)} placeholder="New category name..." className="flex-1 px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink" />
        <button type="submit" className="px-4 py-2 rounded-xl bg-brand text-white text-xs font-bold flex items-center gap-1 cursor-pointer">
          <Plus className="w-4 h-4" /> Add
        </button>
      </form>

      <div className="rounded-2xl bg-surface border border-line shadow-card overflow-hidden">
        <table className="w-full text-xs text-left">
          <thead className="bg-elevated border-b border-line text-ink-muted uppercase">
            <tr>
              <th className="py-3 px-4">Name</th>
              <th className="py-3 px-4">Slug</th>
              <th className="py-3 px-4">Products</th>
              <th className="py-3 px-4 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-line">
            {(data?.data ?? []).map((c) => (
              <tr key={c.id}>
                <td className="py-3 px-4 font-bold text-ink">{c.name}</td>
                <td className="py-3 px-4 font-mono text-ink-muted">{c.slug}</td>
                <td className="py-3 px-4">{c.productsCount ?? 0}</td>
                <td className="py-3 px-4 text-right">
                  <button
                    type="button"
                    onClick={async () => {
                      await clientApi(`categories/${c.id}`, { method: "DELETE" });
                      queryClient.invalidateQueries({ queryKey: ["admin-categories", tenantSlug] });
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
