"use client";

import React, { useState } from "react";
import { useRouter } from "next/navigation";
import { clientApi, ApiError } from "@/shared/api/client";
import { useToast } from "@/shared/ui/ToastProvider";

export default function ForgotPasswordPage() {
  const router = useRouter();
  const { toast } = useToast();
  const [email, setEmail] = useState("");
  const [busy, setBusy] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    try {
      const res = await clientApi<{ resetCodePreview?: string | null }>("auth/forgotPassword", {
        method: "POST",
        body: JSON.stringify({ email }),
      });
      toast(
        res.resetCodePreview
          ? `Reset code sent (dev preview: ${res.resetCodePreview})`
          : "6-digit reset code sent to your email",
        "success"
      );
      router.push(`/verify-code?email=${encodeURIComponent(email)}`);
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Request failed", "error");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="max-w-md w-full p-8 rounded-2xl bg-surface border border-line shadow-card space-y-5">
      <div className="text-center space-y-1">
        <h1 className="font-display text-2xl font-extrabold text-ink">Forgot Password</h1>
        <p className="text-xs text-ink-secondary">Enter your email to receive a 6-digit verification code.</p>
      </div>
      <form onSubmit={handleSubmit} className="space-y-4">
        <input type="email" required value={email} onChange={(e) => setEmail(e.target.value)} placeholder="you@company.io" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink" />
        <button type="submit" disabled={busy} className="w-full py-3 rounded-xl bg-brand text-white text-sm font-bold cursor-pointer disabled:opacity-50">
          {busy ? "Sending..." : "Send Reset Code"}
        </button>
      </form>
    </div>
  );
}
