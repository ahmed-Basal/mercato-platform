"use client";

import React, { use, useEffect, useState } from "react";
import Link from "next/link";
import { clientApi } from "@/shared/api/client";

export default function VerifyEmailPage({
  params,
}: {
  params: Promise<{ token: string }>;
}) {
  const { token } = use(params);
  const [status, setStatus] = useState<"loading" | "ok" | "error">("loading");

  useEffect(() => {
    clientApi(`auth/verify-email/${token}`)
      .then(() => setStatus("ok"))
      .catch(() => setStatus("error"));
  }, [token]);

  return (
    <div className="max-w-md w-full p-8 rounded-2xl bg-surface border border-line shadow-card text-center space-y-4">
      <h1 className="font-display text-2xl font-extrabold text-ink">
        {status === "loading" ? "Verifying Email..." : status === "ok" ? "Email Verified!" : "Verification Failed"}
      </h1>
      <p className="text-xs text-ink-secondary">
        {status === "ok"
          ? "Your email address is now verified."
          : status === "error"
          ? "The verification token is invalid or has expired."
          : "Please wait a moment..."}
      </p>
      <Link href="/home" className="inline-block px-5 py-2.5 rounded-xl bg-brand text-white text-xs font-bold">
        Continue to Mercato
      </Link>
    </div>
  );
}
