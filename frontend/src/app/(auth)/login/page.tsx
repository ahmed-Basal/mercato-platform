"use client";

import React, { useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";
import { ApiError } from "@/shared/api/client";

const DEMO_ACCOUNTS = [
  { label: "Store Admin (Mercato)", email: "admin@mercato.io", password: "adminpassword123", tenant: "mercato" },
  { label: "Store Manager", email: "manager@mercato.io", password: "managerpassword123", tenant: "mercato" },
  { label: "Shopper + B2B Owner", email: "ahmed@mercato.io", password: "userpassword123", tenant: "mercato" },
  { label: "NovaTech Owner (2nd Tenant)", email: "owner@novatech.io", password: "novapassword123", tenant: "novatech" },
];

export default function LoginPage() {
  const router = useRouter();
  const { login } = useAuth();
  const { toast } = useToast();

  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [targetTenant, setTargetTenant] = useState<string | undefined>(undefined);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    setBusy(true);
    try {
      await login(email, password, targetTenant);
      toast("Signed in successfully!", "success");
      router.push("/home");
    } catch (err) {
      const msg = err instanceof ApiError ? err.message : "Invalid email or password";
      setError(msg);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="max-w-md w-full p-8 rounded-2xl bg-surface border border-line shadow-card space-y-6">
      <div className="text-center space-y-1">
        <h1 className="font-display text-2xl font-extrabold text-ink">Welcome Back</h1>
        <p className="text-xs text-ink-secondary">
          Sign in with HttpOnly session cookies and tenant-scoped JWT security.
        </p>
      </div>

      {error && (
        <div className="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-xs font-semibold text-rose-700">
          {error}
        </div>
      )}

      <form onSubmit={handleSubmit} className="space-y-4">
        <div>
          <label htmlFor="email" className="text-xs font-semibold text-ink-secondary block mb-1">
            Email Address
          </label>
          <input
            id="email"
            type="email"
            required
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="admin@mercato.io"
            className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink focus:outline-none focus:border-brand"
          />
        </div>
        <div>
          <div className="flex items-center justify-between mb-1">
            <label htmlFor="password" className="text-xs font-semibold text-ink-secondary">
              Password
            </label>
            <Link href="/forgot-password" className="text-xs font-semibold text-brand hover:underline">
              Forgot password?
            </Link>
          </div>
          <input
            id="password"
            type="password"
            required
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            placeholder="••••••••"
            className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink focus:outline-none focus:border-brand"
          />
        </div>

        <button
          type="submit"
          disabled={busy}
          className="w-full py-3 rounded-xl bg-brand hover:bg-brand-hover text-white text-sm font-bold shadow-brand cursor-pointer disabled:opacity-50"
        >
          {busy ? "Signing In..." : "Sign In"}
        </button>
      </form>

      {/* Demo Account Quick-Fill */}
      <div className="pt-4 border-t border-line space-y-2">
        <p className="text-[11px] font-bold uppercase tracking-wider text-ink-muted">
          Quick-Fill Seeded Demo Accounts
        </p>
        <div className="grid grid-cols-2 gap-2">
          {DEMO_ACCOUNTS.map((acc) => (
            <button
              key={acc.email}
              type="button"
              onClick={() => {
                setEmail(acc.email);
                setPassword(acc.password);
                setTargetTenant(acc.tenant);
              }}
              className="px-2.5 py-2 rounded-lg bg-elevated border border-line hover:border-brand text-[11px] font-semibold text-ink text-start cursor-pointer"
            >
              {acc.label}
            </button>
          ))}
        </div>
      </div>

      <p className="text-center text-xs text-ink-secondary">
        Don&apos;t have an account?{" "}
        <Link href="/register" className="font-bold text-brand hover:underline">
          Create Account
        </Link>
      </p>
    </div>
  );
}
