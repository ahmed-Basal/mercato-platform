"use client";

import React, { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Briefcase, CheckCircle2, Plus, UserPlus, X, XCircle } from "lucide-react";
import { OrganizationRecord } from "@/entities/types";
import { clientApi, ApiError } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";
import { formatCents, formatMoney } from "@/shared/config/env";

export default function OrganizationsManagementPage() {
  const { tenantSlug } = useAuth();
  const { toast } = useToast();
  const queryClient = useQueryClient();

  const [showCreate, setShowCreate] = useState(false);
  const [orgName, setOrgName] = useState("");
  const [orgBudget, setOrgBudget] = useState("10000");
  const [orgThreshold, setOrgThreshold] = useState("1000");
  const [orgTax, setOrgTax] = useState("");
  const [orgEmail, setOrgEmail] = useState("");

  const [selectedOrgId, setSelectedOrgId] = useState<string | null>(null);
  const [memberEmail, setMemberEmail] = useState("");
  const [memberRole, setMemberRole] = useState("buyer");
  const [memberLimit, setMemberLimit] = useState("2000");

  const { data, isLoading } = useQuery({
    queryKey: ["organizations", tenantSlug],
    queryFn: () => clientApi<{ data: OrganizationRecord[] }>("organizations"),
  });

  const orgs = data?.data ?? [];
  const inspectedOrg = orgs.find((o) => o.id === selectedOrgId) || null;

  const handleCreateOrg = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await clientApi("organizations", {
        method: "POST",
        body: JSON.stringify({
          name: orgName,
          monthlyBudget: Number(orgBudget),
          approvalThreshold: Number(orgThreshold),
          taxId: orgTax || null,
          billingEmail: orgEmail || null,
        }),
      });
      toast(`B2B organization "${orgName}" created!`, "success");
      setShowCreate(false);
      setOrgName("");
      queryClient.invalidateQueries({ queryKey: ["organizations", tenantSlug] });
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Could not create organization", "error");
    }
  };

  const handleAddMember = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!inspectedOrg) return;
    try {
      await clientApi(`organizations/${inspectedOrg.id}/members`, {
        method: "POST",
        body: JSON.stringify({
          email: memberEmail,
          role: memberRole,
          spendingLimit: memberLimit ? Number(memberLimit) : null,
        }),
      });
      setMemberEmail("");
      toast("Member added to B2B organization", "success");
      queryClient.invalidateQueries({ queryKey: ["organizations", tenantSlug] });
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Could not add member", "error");
    }
  };

  const handleDecideOrder = async (orgId: string, orderId: string, decision: "approved" | "rejected") => {
    try {
      await clientApi(`organizations/${orgId}/orders/${orderId}/decision`, {
        method: "POST",
        body: JSON.stringify({ decision }),
      });
      toast(
        decision === "approved"
          ? "B2B Purchase Order approved!"
          : "Order rejected — inventory and monthly budget restored.",
        decision === "approved" ? "success" : "info"
      );
      queryClient.invalidateQueries({ queryKey: ["organizations", tenantSlug] });
    } catch (err) {
      toast(err instanceof ApiError ? err.message : "Approval action failed", "error");
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <span className="text-xs font-bold uppercase tracking-wider text-brand">
            Corporate Procurement · /{tenantSlug}
          </span>
          <h1 className="font-display text-2xl sm:text-3xl font-extrabold text-ink mt-0.5">
            B2B Organization Workspaces
          </h1>
          <p className="text-xs text-ink-secondary mt-1">
            Manage corporate buyer organizations, monthly spending budgets, per-member limits, and PO order approvals.
          </p>
        </div>

        <button
          type="button"
          onClick={() => setShowCreate(true)}
          className="px-4 py-2.5 rounded-xl bg-brand hover:bg-brand-hover text-white text-xs font-bold flex items-center gap-2 shadow-brand cursor-pointer"
        >
          <Plus className="w-4 h-4" /> New B2B Organization
        </button>
      </div>

      {isLoading ? (
        <div className="h-64 rounded-2xl bg-surface border border-line animate-pulse" />
      ) : orgs.length === 0 ? (
        <div className="p-12 text-center rounded-2xl bg-surface border border-line space-y-2">
          <Briefcase className="w-10 h-10 text-ink-muted mx-auto" />
          <p className="text-sm font-bold text-ink">No B2B organizations yet</p>
          <p className="text-xs text-ink-secondary">
            Requires Growth Pro or Enterprise plan entitlement.
          </p>
        </div>
      ) : (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          {orgs.map((org) => {
            const pct = Math.min(
              100,
              Math.round((org.spentThisMonthCents / Math.max(1, org.monthlyBudgetCents)) * 100)
            );
            const pendingCount = org.orders.filter((o) => o.approvalStatus === "pending_approval").length;
            return (
              <div key={org.id} className="p-6 rounded-2xl bg-surface border border-line shadow-card space-y-4">
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <h2 className="font-display text-lg font-extrabold text-ink">{org.name}</h2>
                    <p className="text-xs text-ink-muted">
                      Tax ID: {org.taxId || "—"} · {org.members.length} member(s)
                    </p>
                  </div>
                  {pendingCount > 0 && (
                    <span className="px-2.5 py-1 rounded-full bg-amber-500/15 text-amber-700 text-[11px] font-bold">
                      {pendingCount} Pending Approval
                    </span>
                  )}
                </div>

                <div className="space-y-1.5">
                  <div className="flex justify-between text-xs">
                    <span className="text-ink-secondary font-semibold">Monthly Budget Usage</span>
                    <span className="font-bold text-ink tabular-nums">
                      {formatCents(org.spentThisMonthCents)} / {formatCents(org.monthlyBudgetCents)} ({pct}%)
                    </span>
                  </div>
                  <div className="h-2 rounded-full bg-elevated overflow-hidden">
                    <div className="h-full bg-brand rounded-full" style={{ width: `${Math.max(3, pct)}%` }} />
                  </div>
                  <p className="text-[11px] text-ink-muted">
                    Approval required for buyer orders above {formatCents(org.approvalThresholdCents)}
                  </p>
                </div>

                <button
                  type="button"
                  onClick={() => setSelectedOrgId(org.id)}
                  className="w-full py-2.5 rounded-xl bg-elevated border border-line-strong hover:border-brand text-xs font-bold text-ink cursor-pointer"
                >
                  Inspect &amp; Manage Approvals ({org.orders.length} Orders)
                </button>
              </div>
            );
          })}
        </div>
      )}

      {/* Inspect Organization Drawer */}
      {inspectedOrg && (
        <div className="p-6 rounded-2xl bg-surface border border-brand/40 shadow-xl space-y-6">
          <div className="flex items-center justify-between border-b border-line pb-4">
            <div>
              <h2 className="font-display text-xl font-extrabold text-ink">
                {inspectedOrg.name} — Orders &amp; Approvals
              </h2>
              <p className="text-xs text-ink-secondary">
                Budget: {formatCents(inspectedOrg.spentThisMonthCents)} spent of {formatCents(inspectedOrg.monthlyBudgetCents)}
              </p>
            </div>
            <button type="button" onClick={() => setSelectedOrgId(null)} className="p-1.5 text-ink-muted hover:text-ink cursor-pointer">
              <X className="w-5 h-5" />
            </button>
          </div>

          {/* Members + Add Member */}
          <div className="space-y-3">
            <h3 className="text-xs font-bold uppercase tracking-wider text-ink-muted">Organization Members</h3>
            <div className="flex flex-wrap gap-2">
              {inspectedOrg.members.map((m) => (
                <span key={m.id} className="px-3 py-1.5 rounded-xl bg-elevated border border-line text-xs">
                  <span className="font-bold text-ink">{m.name}</span> ({m.role})
                  {m.spendingLimitCents ? ` · Limit ${formatCents(m.spendingLimitCents)}` : ""}
                </span>
              ))}
            </div>
            <form onSubmit={handleAddMember} className="flex flex-wrap gap-2 pt-2">
              <input required type="email" value={memberEmail} onChange={(e) => setMemberEmail(e.target.value)} placeholder="Member email" className="flex-1 min-w-[180px] px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink" />
              <select value={memberRole} onChange={(e) => setMemberRole(e.target.value)} className="px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink">
                <option value="buyer">Buyer</option>
                <option value="approver">Approver</option>
                <option value="org_owner">Org Owner</option>
              </select>
              <input type="number" value={memberLimit} onChange={(e) => setMemberLimit(e.target.value)} placeholder="Limit ($)" className="w-28 px-3 py-2 rounded-xl bg-elevated border border-line text-xs text-ink" />
              <button type="submit" className="px-4 py-2 rounded-xl bg-brand text-white text-xs font-bold flex items-center gap-1 cursor-pointer">
                <UserPlus className="w-3.5 h-3.5" /> Add Member
              </button>
            </form>
          </div>

          {/* Orders & Approvals Table */}
          <div className="space-y-3">
            <h3 className="text-xs font-bold uppercase tracking-wider text-ink-muted">Purchase Orders</h3>
            {inspectedOrg.orders.length === 0 ? (
              <p className="text-xs text-ink-muted">No purchase orders recorded for this organization yet.</p>
            ) : (
              <div className="space-y-2">
                {inspectedOrg.orders.map((o) => (
                  <div key={o.id} className="p-3.5 rounded-xl bg-elevated border border-line flex flex-wrap items-center justify-between gap-3 text-xs">
                    <div>
                      <p className="font-bold text-ink">
                        {o.orderNumber} {o.poNumber ? `· ${o.poNumber}` : ""}
                      </p>
                      <p className="text-ink-secondary">
                        {o.customerName} · {formatMoney(o.totalOrderPrice)} · Approval:{" "}
                        <span className="font-bold uppercase">{o.approvalStatus.replace("_", " ")}</span>
                      </p>
                    </div>
                    {o.approvalStatus === "pending_approval" && (
                      <div className="flex gap-2">
                        <button
                          type="button"
                          onClick={() => handleDecideOrder(inspectedOrg.id, o.id, "approved")}
                          className="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold flex items-center gap-1 cursor-pointer"
                        >
                          <CheckCircle2 className="w-3.5 h-3.5" /> Approve
                        </button>
                        <button
                          type="button"
                          onClick={() => handleDecideOrder(inspectedOrg.id, o.id, "rejected")}
                          className="px-3 py-1.5 rounded-lg bg-rose-600 text-white font-bold flex items-center gap-1 cursor-pointer"
                        >
                          <XCircle className="w-3.5 h-3.5" /> Reject
                        </button>
                      </div>
                    )}
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>
      )}

      {/* Create Organization Modal */}
      {showCreate && (
        <div className="fixed inset-0 z-[10020] bg-black/50 flex items-center justify-center p-4">
          <form onSubmit={handleCreateOrg} className="max-w-md w-full p-6 rounded-2xl bg-surface border border-line shadow-2xl space-y-4">
            <div className="flex items-center justify-between">
              <h2 className="font-display text-lg font-bold text-ink">Create B2B Organization</h2>
              <button type="button" onClick={() => setShowCreate(false)} className="text-ink-muted cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div>
              <label htmlFor="orgName" className="text-xs font-semibold text-ink-secondary block mb-1">Organization Name</label>
              <input id="orgName" required value={orgName} onChange={(e) => setOrgName(e.target.value)} placeholder="Helios Engineering LLC" className="w-full px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink" />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label htmlFor="orgBudget" className="text-xs font-semibold text-ink-secondary block mb-1">Monthly Budget ($)</label>
                <input id="orgBudget" type="number" required value={orgBudget} onChange={(e) => setOrgBudget(e.target.value)} className="w-full px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink" />
              </div>
              <div>
                <label htmlFor="orgThreshold" className="text-xs font-semibold text-ink-secondary block mb-1">Approval Threshold ($)</label>
                <input id="orgThreshold" type="number" required value={orgThreshold} onChange={(e) => setOrgThreshold(e.target.value)} className="w-full px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink" />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label htmlFor="orgTax" className="text-xs font-semibold text-ink-secondary block mb-1">Tax ID</label>
                <input id="orgTax" value={orgTax} onChange={(e) => setOrgTax(e.target.value)} placeholder="EG-304-882" className="w-full px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink" />
              </div>
              <div>
                <label htmlFor="orgEmail" className="text-xs font-semibold text-ink-secondary block mb-1">Billing Email</label>
                <input id="orgEmail" type="email" value={orgEmail} onChange={(e) => setOrgEmail(e.target.value)} placeholder="ap@corp.io" className="w-full px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink" />
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowCreate(false)} className="px-4 py-2 rounded-xl bg-elevated text-xs font-semibold cursor-pointer">Cancel</button>
              <button type="submit" className="px-5 py-2 rounded-xl bg-brand text-white text-xs font-bold cursor-pointer">Create Organization</button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}
