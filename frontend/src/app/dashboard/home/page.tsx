"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, Briefcase, DollarSign, Package, ShoppingBag, Users } from "lucide-react";
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import { DashboardAnalytics } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { formatMoney } from "@/shared/config/env";

export default function DashboardHomePage() {
  const { tenantSlug } = useAuth();
  const { data, isLoading } = useQuery({
    queryKey: ["dashboard-analytics", tenantSlug],
    queryFn: () => clientApi<{ data: DashboardAnalytics }>("dashboard/analytics"),
  });

  const analytics = data?.data;

  if (isLoading || !analytics) {
    return <div className="h-96 rounded-2xl bg-surface border border-line animate-pulse" />;
  }

  const kpis = [
    { label: "Total Revenue", value: formatMoney(analytics.kpis.totalRevenue), icon: DollarSign },
    { label: "Orders", value: String(analytics.kpis.totalOrders), icon: ShoppingBag },
    { label: "Products", value: String(analytics.kpis.totalProducts), icon: Package },
    { label: "Store Members", value: String(analytics.kpis.totalCustomers), icon: Users },
    { label: "B2B Workspaces", value: String(analytics.kpis.totalOrganizations), icon: Briefcase },
    { label: "Low Stock Alerts", value: String(analytics.kpis.lowStockCount), icon: AlertTriangle },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <span className="text-xs font-bold uppercase tracking-wider text-brand">
            Analytics · /{tenantSlug}
          </span>
          <h1 className="font-display text-2xl sm:text-3xl font-extrabold text-ink mt-0.5">
            Storefront Overview
          </h1>
        </div>
        <div className="flex gap-2">
          <Link href="/dashboard/billing" className="px-3.5 py-2 rounded-xl bg-surface border border-line text-xs font-semibold text-ink hover:border-brand">
            Plan &amp; Quotas
          </Link>
          <Link href="/dashboard/organizations" className="px-3.5 py-2 rounded-xl bg-brand text-white text-xs font-bold shadow-brand">
            B2B Approvals ({analytics.kpis.pendingB2bApprovals})
          </Link>
        </div>
      </div>

      {/* KPI Grid */}
      <div className="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        {kpis.map((kpi) => {
          const Icon = kpi.icon;
          return (
            <div key={kpi.label} className="p-4 rounded-2xl bg-surface border border-line shadow-card space-y-2">
              <div className="w-8 h-8 rounded-lg bg-brand-muted text-brand flex items-center justify-center">
                <Icon className="w-4 h-4" />
              </div>
              <p className="text-xs font-semibold text-ink-muted">{kpi.label}</p>
              <p className="font-display text-xl font-extrabold text-ink tabular-nums">{kpi.value}</p>
            </div>
          );
        })}
      </div>

      {/* Charts + Low Stock */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div className="lg:col-span-8 p-5 rounded-2xl bg-surface border border-line shadow-card">
          <h2 className="font-display text-base font-bold text-ink mb-4">Top Selling Products (Units Sold)</h2>
          <div className="h-64 w-full">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={analytics.topProducts.map((p) => ({ name: p.title.slice(0, 18), sold: p.sold }))}>
                <CartesianGrid strokeDasharray="3 3" stroke="var(--clr-border)" />
                <XAxis dataKey="name" tick={{ fontSize: 11, fill: "var(--clr-text-muted)" }} />
                <YAxis tick={{ fontSize: 11, fill: "var(--clr-text-muted)" }} />
                <Tooltip />
                <Bar dataKey="sold" fill="var(--clr-accent)" radius={[6, 6, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </div>

        <div className="lg:col-span-4 p-5 rounded-2xl bg-surface border border-line shadow-card space-y-3">
          <h2 className="font-display text-base font-bold text-ink flex items-center gap-2">
            <AlertTriangle className="w-4 h-4 text-amber-600" /> Low Stock Watchlist
          </h2>
          {analytics.lowStockProducts.length === 0 ? (
            <p className="text-xs text-ink-muted">All catalog SKUs have healthy stock levels.</p>
          ) : (
            <div className="space-y-2">
              {analytics.lowStockProducts.map((p) => (
                <div key={p.id} className="p-3 rounded-xl bg-elevated border border-line flex items-center justify-between text-xs">
                  <span className="font-semibold text-ink truncate pe-2">{p.title}</span>
                  <span className="px-2 py-0.5 rounded bg-rose-500/15 text-rose-700 font-bold shrink-0">
                    {p.quantity} left
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>

      {/* Recent Orders */}
      <div className="p-5 rounded-2xl bg-surface border border-line shadow-card space-y-4">
        <div className="flex items-center justify-between">
          <h2 className="font-display text-base font-bold text-ink">Recent Storefront Orders</h2>
          <Link href="/dashboard/orders" className="text-xs font-semibold text-brand hover:underline">
            Manage all →
          </Link>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-xs text-left">
            <thead className="border-b border-line text-ink-muted uppercase">
              <tr>
                <th className="py-2.5 pe-4">Order #</th>
                <th className="py-2.5 pe-4">Customer</th>
                <th className="py-2.5 pe-4">Status</th>
                <th className="py-2.5 pe-4">Approval</th>
                <th className="py-2.5 text-right">Total</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {analytics.recentOrders.map((o) => (
                <tr key={o.id}>
                  <td className="py-3 pe-4 font-bold text-ink">{o.orderNumber}</td>
                  <td className="py-3 pe-4 text-ink-secondary">{o.customerName || "Guest"}</td>
                  <td className="py-3 pe-4">
                    <span className="px-2 py-0.5 rounded bg-elevated border border-line font-semibold uppercase">
                      {o.status}
                    </span>
                  </td>
                  <td className="py-3 pe-4 text-ink-secondary">{o.approvalStatus.replace("_", " ")}</td>
                  <td className="py-3 text-right font-bold text-brand tabular-nums">
                    {formatMoney(o.totalOrderPrice)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}
