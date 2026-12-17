"use client";

import React, { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, CreditCard, ExternalLink, ShieldCheck } from "lucide-react";
import { BillingSummary } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";
import { formatCents } from "@/shared/config/env";

export default function BillingManagementPage() {
  const { tenantSlug } = useAuth();
  const { toast } = useToast();
  const queryClient = useQueryClient();

  const [interval, setInterval] = useState<"monthly" | "yearly">("monthly");
  const [busyPlan, setBusyPlan] = useState<string | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ["billing-summary", tenantSlug],
    queryFn: () => clientApi<{ data: BillingSummary }>("billing/summary"),
  });

  const summary = data?.data;

  const handleCheckout = async (planCode: string) => {
    setBusyPlan(planCode);
    try {
      const res = await clientApi<{ data: { mode: string; url?: string } }>("billing/checkout", {
        method: "POST",
        body: JSON.stringify({ planCode, interval }),
      });
      if (res.data.mode === "stripe" && res.data.url) {
        window.location.href = res.data.url;
        return;
      }
      toast(`Plan switched to ${planCode.toUpperCase()} (${interval})!`, "success");
      queryClient.invalidateQueries({ queryKey: ["billing-summary", tenantSlug] });
    } catch (e) {
      toast(e instanceof ApiError ? e.message : "Plan upgrade failed", "error");
    } finally {
      setBusyPlan(null);
    }
  };

  const handlePortal = async () => {
    try {
      const res = await clientApi<{ data: { mode: string; url: string } }>("billing/portal", {
        method: "POST",
      });
      if (res.data.mode === "stripe") {
        window.location.href = res.data.url;
      } else {
        toast("Billing Portal opened in local sandbox mode", "info");
      }
    } catch (e) {
      toast(e instanceof ApiError ? e.message : "Could not open portal", "error");
    }
  };

  if (isLoading || !summary) {
    return <div className="h-96 rounded-2xl bg-surface border border-line animate-pulse" />;
  }

  const meters = [
    { label: "Catalog Products", used: summary.usage.products, max: summary.plan.quotas.maxProducts },
    { label: "Team & Staff Seats", used: summary.usage.staff, max: summary.plan.quotas.maxStaff },
    { label: "B2B Organizations", used: summary.usage.organizations, max: summary.plan.quotas.maxOrganizations },
    { label: "Monthly Orders", used: summary.usage.ordersThisMonth, max: summary.plan.quotas.maxOrdersPerMonth },
  ];

  return (
    <div className="space-y-8">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <span className="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-brand">
            <ShieldCheck className="w-4 h-4" /> PostgreSQL RLS Enforced
          </span>
          <h1 className="font-display text-2xl sm:text-3xl font-extrabold text-ink mt-1">
            SaaS Billing &amp; Plan Quotas
          </h1>
          <p className="text-xs text-ink-secondary mt-1">
            Workspace <span className="font-bold text-ink">{summary.tenant.name}</span> (
            <span className="font-mono text-brand">{summary.tenant.slug}</span>) · Isolation Tier:{" "}
            <span className="uppercase font-bold">{summary.tenant.isolationTier}</span>
          </p>
        </div>

        <button
          type="button"
          onClick={handlePortal}
          className="px-4 py-2.5 rounded-xl bg-surface border border-line-strong text-xs font-bold text-ink hover:border-brand flex items-center gap-2 cursor-pointer"
        >
          <CreditCard className="w-4 h-4 text-brand" />
          <span>Stripe Billing Portal</span>
          <ExternalLink className="w-3.5 h-3.5" />
        </button>
      </div>

      {/* Current Subscription + Quotas */}
      <div className="p-6 rounded-2xl bg-surface border border-line shadow-card space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-4 border-b border-line pb-4">
          <div>
            <p className="text-xs font-semibold text-ink-muted uppercase">Active Subscription</p>
            <h2 className="font-display text-2xl font-extrabold text-brand mt-0.5">{summary.plan.name}</h2>
          </div>
          <div className="flex flex-wrap gap-2 text-xs">
            <span className="px-3 py-1 rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 font-bold uppercase">
              {summary.subscription?.status || "active"}
            </span>
            <span className="px-3 py-1 rounded-full bg-elevated border border-line font-semibold">
              Rate Limit: {summary.plan.quotas.rateLimitRps} RPS
            </span>
            <span className="px-3 py-1 rounded-full bg-brand-muted text-brand font-bold">
              B2B Workspaces: {summary.plan.entitlements.b2bEnabled ? "Enabled" : "Locked"}
            </span>
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          {meters.map((m) => {
            const pct = Math.min(100, Math.round((m.used / Math.max(1, m.max)) * 100));
            return (
              <div key={m.label} className="p-4 rounded-xl bg-elevated border border-line space-y-2">
                <div className="flex items-center justify-between text-xs">
                  <span className="font-semibold text-ink-secondary">{m.label}</span>
                  <span className="font-bold text-ink tabular-nums">
                    {m.used} / {m.max.toLocaleString()}
                  </span>
                </div>
                <div className="h-2 rounded-full bg-subtle overflow-hidden">
                  <div
                    className={`h-full rounded-full ${pct >= 90 ? "bg-rose-600" : "bg-brand"}`}
                    style={{ width: `${Math.max(4, pct)}%` }}
                  />
                </div>
              </div>
            );
          })}
        </div>
      </div>

      {/* Plan Matrix */}
      <div className="space-y-4">
        <div className="flex items-center justify-between">
          <h2 className="font-display text-xl font-bold text-ink">Upgrade or Switch Plan</h2>
          <div className="inline-flex rounded-xl bg-surface border border-line p-1">
            <button
              type="button"
              onClick={() => setInterval("monthly")}
              className={`px-3 py-1 rounded-lg text-xs font-bold cursor-pointer ${
                interval === "monthly" ? "bg-brand text-white" : "text-ink-secondary"
              }`}
            >
              Monthly
            </button>
            <button
              type="button"
              onClick={() => setInterval("yearly")}
              className={`px-3 py-1 rounded-lg text-xs font-bold cursor-pointer ${
                interval === "yearly" ? "bg-brand text-white" : "text-ink-secondary"
              }`}
            >
              Yearly (Save ~20%)
            </button>
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
          {summary.availablePlans.map((plan) => {
            const isCurrent = plan.code === summary.plan.code;
            const price = interval === "yearly" ? plan.priceYearlyCents : plan.priceMonthlyCents;
            return (
              <div
                key={plan.id}
                className={`p-6 rounded-2xl bg-surface border flex flex-col justify-between gap-5 shadow-card ${
                  isCurrent ? "border-brand ring-1 ring-brand/30" : "border-line"
                }`}
              >
                <div className="space-y-3">
                  <div className="flex items-center justify-between">
                    <h3 className="font-display text-lg font-extrabold text-ink">{plan.name}</h3>
                    {isCurrent && (
                      <span className="px-2 py-0.5 rounded bg-brand-muted text-brand text-[10px] font-bold uppercase">
                        Current
                      </span>
                    )}
                  </div>
                  <p className="font-display text-3xl font-extrabold text-ink tabular-nums">
                    {formatCents(price)}
                    <span className="text-xs font-medium text-ink-muted">
                      /{interval === "yearly" ? "yr" : "mo"}
                    </span>
                  </p>
                  <p className="text-xs text-ink-secondary leading-relaxed">{plan.description}</p>
                  <ul className="space-y-2 pt-2">
                    {plan.features.map((f) => (
                      <li key={f} className="flex items-start gap-2 text-xs text-ink-secondary">
                        <Check className="w-3.5 h-3.5 text-brand shrink-0 mt-0.5" />
                        <span>{f}</span>
                      </li>
                    ))}
                  </ul>
                </div>

                <button
                  type="button"
                  disabled={isCurrent || busyPlan === plan.code}
                  onClick={() => handleCheckout(plan.code)}
                  className={`w-full py-2.5 rounded-xl text-xs font-bold cursor-pointer disabled:opacity-50 ${
                    isCurrent
                      ? "bg-elevated text-ink-muted border border-line"
                      : "bg-brand hover:bg-brand-hover text-white shadow-brand"
                  }`}
                >
                  {isCurrent
                    ? "Active Plan"
                    : busyPlan === plan.code
                    ? "Updating..."
                    : `Select ${plan.name}`}
                </button>
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
}
