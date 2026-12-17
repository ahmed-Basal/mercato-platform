"use client";

import React, { useState } from "react";
import Link from "next/link";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Key, Lock, MapPin, Plus, Trash2, User } from "lucide-react";
import { AddressItem, ApiKeyItem } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";

export default function ProfilePage() {
  const { user, isLoggedIn, tenantSlug, refreshSession } = useAuth();
  const { toast } = useToast();
  const queryClient = useQueryClient();

  const [name, setName] = useState(user?.name || "");
  const [phone, setPhone] = useState(user?.phone || "");
  const [currentPassword, setCurrentPassword] = useState("");
  const [newPassword, setNewPassword] = useState("");

  const [addrAlias, setAddrAlias] = useState("");
  const [addrCity, setAddrCity] = useState("");
  const [addrDetails, setAddrDetails] = useState("");
  const [addrPhone, setAddrPhone] = useState("");

  const [keyName, setKeyName] = useState("");
  const [newRawKey, setNewRawKey] = useState<string | null>(null);

  const { data: addrRes } = useQuery({
    queryKey: ["addresses"],
    queryFn: () => clientApi<{ data: AddressItem[] }>("addresses"),
    enabled: isLoggedIn,
  });

  const { data: keysRes } = useQuery({
    queryKey: ["apikeys", tenantSlug],
    queryFn: () => clientApi<{ data: ApiKeyItem[] }>("apikeys"),
    enabled: isLoggedIn,
  });

  if (!isLoggedIn) {
    return (
      <div className="max-w-lg mx-auto px-4 py-20 text-center space-y-4">
        <h1 className="font-display text-2xl font-bold">Sign in to manage your profile</h1>
        <Link href="/login" className="inline-block px-6 py-2.5 rounded-xl bg-brand text-white text-xs font-bold">
          Sign In
        </Link>
      </div>
    );
  }

  const updateProfile = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await clientApi("users/updateMe", { method: "PUT", body: JSON.stringify({ name: name || user?.name, phone }) });
      await refreshSession();
      toast("Profile updated!", "success");
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Update failed", "error");
    }
  };

  const changePassword = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await clientApi("users/changeMyPassword", {
        method: "PUT",
        body: JSON.stringify({ currentPassword, newPassword }),
      });
      setCurrentPassword("");
      setNewPassword("");
      toast("Password changed! Active sessions rotated.", "success");
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Password change failed", "error");
    }
  };

  const addAddress = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await clientApi("addresses", {
        method: "POST",
        body: JSON.stringify({ alias: addrAlias, city: addrCity, details: addrDetails, phone: addrPhone }),
      });
      setAddrAlias("");
      setAddrCity("");
      setAddrDetails("");
      setAddrPhone("");
      queryClient.invalidateQueries({ queryKey: ["addresses"] });
      toast("Address saved!", "success");
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Could not save address", "error");
    }
  };

  const createApiKey = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await clientApi<{ data: ApiKeyItem }>("apikeys", {
        method: "POST",
        body: JSON.stringify({
          name: keyName || "Storefront API Key",
          permissions: [
            { route: "/api/v1/products", methods: ["GET"] },
            { route: "/api/v1/orders", methods: ["GET"] },
          ],
        }),
      });
      setNewRawKey(res.data.rawKey || null);
      setKeyName("");
      queryClient.invalidateQueries({ queryKey: ["apikeys", tenantSlug] });
      toast("Scoped API Key created!", "success");
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "API key creation failed", "error");
    }
  };

  return (
    <div className="max-w-5xl mx-auto px-4 py-8 space-y-8">
      <div className="pb-5 border-b border-line">
        <span className="text-xs font-bold uppercase tracking-wider text-brand">Account Center</span>
        <h1 className="font-display text-3xl font-extrabold text-ink mt-1">My Profile</h1>
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
        {/* Profile Info */}
        <form onSubmit={updateProfile} className="p-6 rounded-2xl bg-surface border border-line space-y-4 shadow-card">
          <h2 className="font-display text-lg font-bold text-ink flex items-center gap-2">
            <User className="w-4 h-4 text-brand" /> Personal Details
          </h2>
          <input value={name || user?.name || ""} onChange={(e) => setName(e.target.value)} placeholder="Full Name" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink" />
          <input value={user?.email || ""} disabled className="w-full px-3.5 py-2.5 rounded-xl bg-canvas border border-line text-sm text-ink-muted" />
          <input value={phone || user?.phone || ""} onChange={(e) => setPhone(e.target.value)} placeholder="Phone" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink" />
          <button type="submit" className="px-5 py-2.5 rounded-xl bg-brand text-white text-xs font-bold cursor-pointer">
            Save Changes
          </button>
        </form>

        {/* Password */}
        <form onSubmit={changePassword} className="p-6 rounded-2xl bg-surface border border-line space-y-4 shadow-card">
          <h2 className="font-display text-lg font-bold text-ink flex items-center gap-2">
            <Lock className="w-4 h-4 text-brand" /> Security &amp; Password
          </h2>
          <input type="password" required value={currentPassword} onChange={(e) => setCurrentPassword(e.target.value)} placeholder="Current Password" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink" />
          <input type="password" required value={newPassword} onChange={(e) => setNewPassword(e.target.value)} placeholder="New Password (min 6 chars)" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink" />
          <button type="submit" className="px-5 py-2.5 rounded-xl bg-ink dark:bg-brand text-white text-xs font-bold cursor-pointer">
            Update Password
          </button>
        </form>

        {/* Saved Addresses */}
        <div className="p-6 rounded-2xl bg-surface border border-line space-y-4 shadow-card">
          <h2 className="font-display text-lg font-bold text-ink flex items-center gap-2">
            <MapPin className="w-4 h-4 text-brand" /> Saved Addresses
          </h2>
          <div className="space-y-2">
            {(addrRes?.data ?? []).map((a) => (
              <div key={a.id} className="p-3 rounded-xl bg-elevated border border-line flex items-center justify-between text-xs">
                <div>
                  <p className="font-bold text-ink">{a.alias} — {a.city}</p>
                  <p className="text-ink-secondary">{a.details}</p>
                </div>
                <button
                  type="button"
                  onClick={async () => {
                    await clientApi(`addresses/${a.id}`, { method: "DELETE" });
                    queryClient.invalidateQueries({ queryKey: ["addresses"] });
                  }}
                  className="text-ink-muted hover:text-rose-700 cursor-pointer"
                >
                  <Trash2 className="w-4 h-4" />
                </button>
              </div>
            ))}
          </div>
          <form onSubmit={addAddress} className="grid grid-cols-2 gap-2 pt-2 border-t border-line">
            <input required value={addrAlias} onChange={(e) => setAddrAlias(e.target.value)} placeholder="Alias (Home/Office)" className="px-3 py-2 rounded-lg bg-elevated border border-line text-xs text-ink" />
            <input required value={addrCity} onChange={(e) => setAddrCity(e.target.value)} placeholder="City" className="px-3 py-2 rounded-lg bg-elevated border border-line text-xs text-ink" />
            <input required value={addrDetails} onChange={(e) => setAddrDetails(e.target.value)} placeholder="Street details" className="col-span-2 px-3 py-2 rounded-lg bg-elevated border border-line text-xs text-ink" />
            <input required value={addrPhone} onChange={(e) => setAddrPhone(e.target.value)} placeholder="Phone" className="px-3 py-2 rounded-lg bg-elevated border border-line text-xs text-ink" />
            <button type="submit" className="px-3 py-2 rounded-lg bg-brand text-white text-xs font-bold flex items-center justify-center gap-1 cursor-pointer">
              <Plus className="w-3.5 h-3.5" /> Add
            </button>
          </form>
        </div>

        {/* Scoped API Keys */}
        <div className="p-6 rounded-2xl bg-surface border border-line space-y-4 shadow-card">
          <h2 className="font-display text-lg font-bold text-ink flex items-center gap-2">
            <Key className="w-4 h-4 text-brand" /> Scoped API Keys (/{tenantSlug})
          </h2>
          {newRawKey && (
            <div className="p-3 rounded-xl bg-brand-muted border border-brand/30 text-xs">
              <p className="font-bold text-brand mb-1">Copy your API key now (shown once):</p>
              <code className="block break-all font-mono text-ink select-all">{newRawKey}</code>
            </div>
          )}
          <div className="space-y-2">
            {(keysRes?.data ?? []).map((k) => (
              <div key={k.id} className="p-3 rounded-xl bg-elevated border border-line flex items-center justify-between text-xs">
                <div>
                  <p className="font-bold text-ink">{k.name}</p>
                  <p className="font-mono text-ink-muted">{k.keyPrefix}...</p>
                </div>
                <button
                  type="button"
                  onClick={async () => {
                    await clientApi(`apikeys/${k.id}`, { method: "DELETE" });
                    queryClient.invalidateQueries({ queryKey: ["apikeys", tenantSlug] });
                  }}
                  className="text-ink-muted hover:text-rose-700 cursor-pointer"
                >
                  <Trash2 className="w-4 h-4" />
                </button>
              </div>
            ))}
          </div>
          <form onSubmit={createApiKey} className="flex gap-2 pt-2 border-t border-line">
            <input value={keyName} onChange={(e) => setKeyName(e.target.value)} placeholder="Key label (e.g. ERP Sync)" className="flex-1 px-3 py-2 rounded-lg bg-elevated border border-line text-xs text-ink" />
            <button type="submit" className="px-4 py-2 rounded-lg bg-brand text-white text-xs font-bold cursor-pointer">
              Generate
            </button>
          </form>
        </div>
      </div>
    </div>
  );
}
