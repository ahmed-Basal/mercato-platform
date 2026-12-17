"use client";

import React, { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus, ShieldAlert, Trash2 } from "lucide-react";
import { AuthUser } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";

export default function UsersManagementPage() {
  const { isSuperAdmin, tenantSlug } = useAuth();
  const { toast } = useToast();
  const queryClient = useQueryClient();

  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [role, setRole] = useState("user");

  const { data } = useQuery({
    queryKey: ["admin-users", tenantSlug],
    queryFn: () => clientApi<{ data: AuthUser[] }>("users"),
    enabled: isSuperAdmin,
  });

  if (!isSuperAdmin) {
    return (
      <div className="p-12 text-center rounded-2xl bg-surface border border-line space-y-2">
        <ShieldAlert className="w-10 h-10 text-rose-600 mx-auto" />
        <h1 className="font-display text-xl font-bold text-ink">Owner / Super Admin Only</h1>
        <p className="text-xs text-ink-secondary">Managers do not have permission to access user accounts.</p>
      </div>
    );
  }

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await clientApi("users", {
        method: "POST",
        body: JSON.stringify({ name, email, password, role }),
      });
      setName("");
      setEmail("");
      setPassword("");
      toast("User created!", "success");
      queryClient.invalidateQueries({ queryKey: ["admin-users", tenantSlug] });
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Failed", "error");
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <span className="text-xs font-bold uppercase tracking-wider text-brand">Identity · /{tenantSlug}</span>
        <h1 className="font-display text-2xl sm:text-3xl font-extrabold text-ink mt-0.5">Users Management</h1>
      </div>

      <form onSubmit={handleCreate} className="p-4 rounded-2xl bg-surface border border-line flex flex-wrap gap-2 shadow-card">
        <input required value={name} onChange={(e) => setName(e.target.value)} placeholder="Full Name" className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink" />
        <input type="email" required value={email} onChange={(e) => setEmail(e.target.value)} placeholder="Email" className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink" />
        <input type="password" required value={password} onChange={(e) => setPassword(e.target.value)} placeholder="Password" className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink" />
        <select value={role} onChange={(e) => setRole(e.target.value)} className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink">
          <option value="user">Customer</option>
          <option value="manager">Manager</option>
          <option value="admin">Admin</option>
        </select>
        <button type="submit" className="px-4 py-2 rounded-xl bg-brand text-white text-xs font-bold flex items-center gap-1 cursor-pointer">
          <Plus className="w-4 h-4" /> Add User
        </button>
      </form>

      <div className="rounded-2xl bg-surface border border-line shadow-card overflow-x-auto">
        <table className="w-full text-xs text-left">
          <thead className="bg-elevated border-b border-line text-ink-muted uppercase">
            <tr>
              <th className="py-3 px-4">Name</th>
              <th className="py-3 px-4">Email</th>
              <th className="py-3 px-4">Role</th>
              <th className="py-3 px-4">Status</th>
              <th className="py-3 px-4 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-line">
            {(data?.data ?? []).map((u) => (
              <tr key={u.id}>
                <td className="py-3 px-4 font-bold text-ink">{u.name}</td>
                <td className="py-3 px-4 text-ink-secondary">{u.email}</td>
                <td className="py-3 px-4 uppercase font-bold text-brand">{u.role}</td>
                <td className="py-3 px-4">{u.active ? "Active" : "Suspended"}</td>
                <td className="py-3 px-4 text-right">
                  <button
                    type="button"
                    onClick={async () => {
                      try {
                        await clientApi(`users/${u.id}`, { method: "DELETE" });
                        toast("User deleted", "info");
                        queryClient.invalidateQueries({ queryKey: ["admin-users", tenantSlug] });
                      } catch (e) {
                        toast(e instanceof ApiError ? e.message : "Delete failed", "error");
                      }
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
