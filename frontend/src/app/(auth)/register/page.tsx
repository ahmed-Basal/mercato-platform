"use client";

import React, { useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";
import { ApiError } from "@/shared/api/client";

export default function RegisterPage() {
  const router = useRouter();
  const { signup } = useAuth();
  const { toast } = useToast();

  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [password, setPassword] = useState("");
  const [rePassword, setRePassword] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    if (password !== rePassword) {
      setError("Passwords do not match.");
      return;
    }
    setBusy(true);
    try {
      await signup({ name, email, phone, password, passwordConfirm: rePassword });
      toast("Account created! Welcome to Mercato.", "success");
      router.push("/home");
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Registration failed");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="max-w-md w-full p-8 rounded-2xl bg-surface border border-line shadow-card space-y-6">
      <div className="text-center space-y-1">
        <h1 className="font-display text-2xl font-extrabold text-ink">Create Account</h1>
        <p className="text-xs text-ink-secondary">
          Shop curated storefronts or launch your own isolated Mercato store.
        </p>
      </div>

      {error && (
        <div className="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-xs font-semibold text-rose-700">
          {error}
        </div>
      )}

      <form onSubmit={handleSubmit} className="space-y-3.5">
        <div>
          <label htmlFor="name" className="text-xs font-semibold text-ink-secondary block mb-1">Full Name</label>
          <input id="name" required value={name} onChange={(e) => setName(e.target.value)} placeholder="Ahmed Basal" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink focus:outline-none focus:border-brand" />
        </div>
        <div>
          <label htmlFor="email" className="text-xs font-semibold text-ink-secondary block mb-1">Email</label>
          <input id="email" type="email" required value={email} onChange={(e) => setEmail(e.target.value)} placeholder="you@company.io" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink focus:outline-none focus:border-brand" />
        </div>
        <div>
          <label htmlFor="phone" className="text-xs font-semibold text-ink-secondary block mb-1">Phone (optional)</label>
          <input id="phone" value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="+20 100 000 0000" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink focus:outline-none focus:border-brand" />
        </div>
        <div>
          <label htmlFor="password" className="text-xs font-semibold text-ink-secondary block mb-1">Password</label>
          <input id="password" type="password" required value={password} onChange={(e) => setPassword(e.target.value)} placeholder="Minimum 6 characters" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink focus:outline-none focus:border-brand" />
        </div>
        <div>
          <label htmlFor="rePassword" className="text-xs font-semibold text-ink-secondary block mb-1">Confirm Password</label>
          <input id="rePassword" type="password" required value={rePassword} onChange={(e) => setRePassword(e.target.value)} placeholder="Repeat password" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink focus:outline-none focus:border-brand" />
        </div>

        <button
          type="submit"
          disabled={busy}
          className="w-full py-3 rounded-xl bg-brand hover:bg-brand-hover text-white text-sm font-bold shadow-brand cursor-pointer disabled:opacity-50"
        >
          {busy ? "Creating Account..." : "Sign Up"}
        </button>
      </form>

      <p className="text-center text-xs text-ink-secondary">
        Already have an account?{" "}
        <Link href="/login" className="font-bold text-brand hover:underline">
          Sign In
        </Link>
      </p>
    </div>
  );
}
