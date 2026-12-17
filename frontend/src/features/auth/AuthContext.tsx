"use client";

import React, { createContext, useCallback, useContext, useEffect, useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { AuthUser, BillingSummary } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { DEFAULT_TENANT_SLUG } from "@/shared/config/env";

interface AuthContextValue {
  user: AuthUser | null;
  loading: boolean;
  isLoggedIn: boolean;
  isAdmin: boolean;
  isSuperAdmin: boolean;
  tenantSlug: string;
  currentStore: BillingSummary | null;
  refreshSession: () => Promise<void>;
  login: (email: string, password: string, tenantSlug?: string) => Promise<void>;
  signup: (payload: {
    name: string;
    email: string;
    password: string;
    passwordConfirm: string;
    phone?: string;
  }) => Promise<{ verifyTokenPreview?: string | null }>;
  logout: () => Promise<void>;
  switchTenant: (slug: string) => Promise<void>;
  onboardStore: (payload: {
    name: string;
    slug: string;
    tagline?: string;
    primaryColor?: string;
    planCode?: string;
  }) => Promise<{ slug: string }>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const queryClient = useQueryClient();
  const [user, setUser] = useState<AuthUser | null>(null);
  const [loading, setLoading] = useState(true);
  const [tenantSlug, setTenantSlug] = useState(DEFAULT_TENANT_SLUG);
  const [currentStore, setCurrentStore] = useState<BillingSummary | null>(null);

  const refreshSession = useCallback(async () => {
    try {
      const data = await clientApi<{
        authenticated: boolean;
        user: AuthUser | null;
        tenantSlug: string;
        currentStore: BillingSummary | null;
      }>("/api/auth/me", { rawEndpoint: true });
      setUser(data.authenticated ? data.user : null);
      setTenantSlug(data.tenantSlug || DEFAULT_TENANT_SLUG);
      setCurrentStore(data.currentStore || null);
    } catch {
      setUser(null);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void refreshSession();
  }, [refreshSession]);

  const login = async (email: string, password: string, targetTenant?: string) => {
    await clientApi("/api/auth/login", {
      rawEndpoint: true,
      method: "POST",
      body: JSON.stringify({ email, password, tenantSlug: targetTenant || tenantSlug }),
    });
    await refreshSession();
    queryClient.invalidateQueries();
  };

  const signup = async (payload: {
    name: string;
    email: string;
    password: string;
    passwordConfirm: string;
    phone?: string;
  }) => {
    const res = await clientApi<{ verifyTokenPreview?: string | null }>("/api/auth/signup", {
      rawEndpoint: true,
      method: "POST",
      body: JSON.stringify(payload),
    });
    await refreshSession();
    queryClient.invalidateQueries();
    return res;
  };

  const logout = async () => {
    await clientApi("/api/auth/logout", { rawEndpoint: true, method: "POST" });
    setUser(null);
    queryClient.clear();
  };

  const switchTenant = async (slug: string) => {
    await clientApi("/api/auth/switch-tenant", {
      rawEndpoint: true,
      method: "POST",
      body: JSON.stringify({ slug }),
    });
    setTenantSlug(slug);
    await refreshSession();
    queryClient.invalidateQueries();
  };

  const onboardStore = async (payload: {
    name: string;
    slug: string;
    tagline?: string;
    primaryColor?: string;
    planCode?: string;
  }) => {
    const res = await clientApi<{ data: { slug: string } }>("/api/auth/onboard", {
      rawEndpoint: true,
      method: "POST",
      body: JSON.stringify(payload),
    });
    const newSlug = res.data.slug;
    setTenantSlug(newSlug);
    await refreshSession();
    queryClient.invalidateQueries();
    return { slug: newSlug };
  };

  const effectiveRole = user?.tenantRole || user?.role || null;
  const isAdmin = ["owner", "admin", "manager"].includes(effectiveRole || "");
  const isSuperAdmin = ["owner", "admin"].includes(effectiveRole || "");

  return (
    <AuthContext.Provider
      value={{
        user,
        loading,
        isLoggedIn: user !== null,
        isAdmin,
        isSuperAdmin,
        tenantSlug,
        currentStore,
        refreshSession,
        login,
        signup,
        logout,
        switchTenant,
        onboardStore,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth must be used inside AuthProvider");
  return ctx;
}
