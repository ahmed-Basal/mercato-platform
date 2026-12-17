"use client";

import React, { Suspense, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { clientApi, ApiError } from "@/shared/api/client";
import { useToast } from "@/shared/ui/ToastProvider";

function ResetPasswordInner() {
  const sp = useSearchParams();
  const router = useRouter();
  const { toast } = useToast();
  const [email, setEmail] = useState(sp.get("email") || "");
  const [newPassword, setNewPassword] = useState("");

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await clientApi("auth/resetPassword", {
        method: "PUT",
        body: JSON.stringify({ email, newPassword }),
      });
      toast("Password reset! Sign in with your new password.", "success");
      router.push("/login");
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Reset failed", "error");
    }
  };

  return (
    <div className="max-w-md w-full p-8 rounded-2xl bg-surface border border-line shadow-card space-y-5">
      <h1 className="font-display text-2xl font-extrabold text-ink text-center">Set New Password</h1>
      <form onSubmit={handleSubmit} className="space-y-4">
        <input type="email" required value={email} onChange={(e) => setEmail(e.target.value)} placeholder="Email" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink" />
        <input type="password" required value={newPassword} onChange={(e) => setNewPassword(e.target.value)} placeholder="New Password" className="w-full px-3.5 py-2.5 rounded-xl bg-elevated border border-line text-sm text-ink" />
        <button type="submit" className="w-full py-3 rounded-xl bg-brand text-white text-sm font-bold cursor-pointer">
          Reset Password
        </button>
      </form>
    </div>
  );
}

export default function ResetPasswordPage() {
  return <Suspense><ResetPasswordInner /></Suspense>;
}
