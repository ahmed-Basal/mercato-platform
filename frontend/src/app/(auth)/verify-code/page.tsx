"use client";

import React, { Suspense, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { clientApi, ApiError } from "@/shared/api/client";
import { useToast } from "@/shared/ui/ToastProvider";

function VerifyCodeInner() {
  const sp = useSearchParams();
  const router = useRouter();
  const { toast } = useToast();
  const [email, setEmail] = useState(sp.get("email") || "");
  const [resetCode, setResetCode] = useState("");

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await clientApi("auth/verifyResetCode", {
        method: "POST",
        body: JSON.stringify({ email, resetCode }),
      });
      toast("Code verified!", "success");
      router.push(`/reset-password?email=${encodeURIComponent(email)}`);
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Invalid code", "error");
    }
  };

  return (
    <div className="max-w-md w-full p-8 rounded-2xl bg-surface border border-line shadow-card space-y-5">
      <h1 className="font-display text-2xl font-extrabold text-ink text-center">Verify Reset Code</h1>
      <form onSubmit={handleSubmit} className="space-y-4">
        <input type="email" required value={email} onChange={(e) => setEmail(e.target.value)} placeholder="Email" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink" />
        <input required value={resetCode} onChange={(e) => setResetCode(e.target.value)} placeholder="6-digit OTP code" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm font-mono text-ink" />
        <button type="submit" className="w-full py-3 rounded-xl bg-brand text-white text-sm font-bold cursor-pointer">
          Verify Code
        </button>
      </form>
    </div>
  );
}

export default function VerifyCodePage() {
  return <Suspense><VerifyCodeInner /></Suspense>;
}
