"use client";

import React, { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { ShieldAlert } from "lucide-react";
import { AuditLogItem } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";

export default function AuditLogsPage() {
  const { isSuperAdmin, tenantSlug } = useAuth();
  const [actionFilter, setActionFilter] = useState("");

  const { data, isLoading } = useQuery({
    queryKey: ["audit-logs", tenantSlug, actionFilter],
    queryFn: () =>
      clientApi<{ data: AuditLogItem[] }>(
        actionFilter ? `audit-logs?action=${encodeURIComponent(actionFilter)}` : "audit-logs"
      ),
    enabled: isSuperAdmin,
  });

  if (!isSuperAdmin) {
    return (
      <div className="p-12 text-center rounded-2xl bg-surface border border-line space-y-2">
        <ShieldAlert className="w-10 h-10 text-rose-600 mx-auto" />
        <h1 className="font-display text-xl font-bold text-ink">Owner / Super Admin Only</h1>
        <p className="text-xs text-ink-secondary">Audit logs are restricted to store owners and admins.</p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <span className="text-xs font-bold uppercase tracking-wider text-brand">Governance · /{tenantSlug}</span>
          <h1 className="font-display text-2xl sm:text-3xl font-extrabold text-ink mt-0.5">
            Tenant Audit Trail
          </h1>
        </div>
        <input
          value={actionFilter}
          onChange={(e) => setActionFilter(e.target.value)}
          placeholder="Filter by action (e.g. billing, order)..."
          className="px-3.5 py-2 rounded-xl bg-surface border border-line-strong text-xs text-ink"
        />
      </div>

      <div className="rounded-2xl bg-surface border border-line shadow-card overflow-x-auto">
        {isLoading ? (
          <div className="p-8 text-xs text-ink-muted">Loading audit events...</div>
        ) : (
          <table className="w-full text-xs text-left">
            <thead className="bg-elevated border-b border-line text-ink-muted uppercase">
              <tr>
                <th className="py-3 px-4">Action</th>
                <th className="py-3 px-4">Actor</th>
                <th className="py-3 px-4">Entity</th>
                <th className="py-3 px-4">Metadata (Redacted)</th>
                <th className="py-3 px-4">Timestamp</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {(data?.data ?? []).map((log) => (
                <tr key={log.id}>
                  <td className="py-3 px-4 font-mono font-bold text-brand">{log.action}</td>
                  <td className="py-3 px-4 text-ink-secondary">{log.actorEmail || "system"}</td>
                  <td className="py-3 px-4 text-ink">{log.entityType}</td>
                  <td className="py-3 px-4 font-mono text-[11px] text-ink-muted max-w-xs truncate">
                    {log.metadata ? JSON.stringify(log.metadata) : "—"}
                  </td>
                  <td className="py-3 px-4 text-ink-secondary">
                    {new Date(log.createdAt).toLocaleString()}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>
    </div>
  );
}
