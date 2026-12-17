"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Star, Trash2 } from "lucide-react";
import { ReviewItem } from "@/entities/types";
import { clientApi } from "@/shared/api/client";
import { useAuth } from "@/features/auth/AuthContext";
import { useToast } from "@/shared/ui/ToastProvider";

export default function ReviewsManagementPage() {
  const { tenantSlug } = useAuth();
  const { toast } = useToast();
  const queryClient = useQueryClient();

  const { data } = useQuery({
    queryKey: ["admin-reviews", tenantSlug],
    queryFn: () => clientApi<{ data: ReviewItem[] }>("reviews"),
  });

  return (
    <div className="space-y-6">
      <div>
        <span className="text-xs font-bold uppercase tracking-wider text-brand">Moderation · /{tenantSlug}</span>
        <h1 className="font-display text-2xl sm:text-3xl font-extrabold text-ink mt-0.5">Reviews Moderation</h1>
      </div>

      <div className="rounded-2xl bg-surface border border-line shadow-card overflow-x-auto">
        <table className="w-full text-xs text-left">
          <thead className="bg-elevated border-b border-line text-ink-muted uppercase">
            <tr>
              <th className="py-3 px-4">Product</th>
              <th className="py-3 px-4">Reviewer</th>
              <th className="py-3 px-4">Rating</th>
              <th className="py-3 px-4">Comment</th>
              <th className="py-3 px-4 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-line">
            {(data?.data ?? []).map((r) => (
              <tr key={r.id}>
                <td className="py-3 px-4 font-bold text-ink">{r.productTitle}</td>
                <td className="py-3 px-4 text-ink-secondary">{r.user.name}</td>
                <td className="py-3 px-4">
                  <span className="inline-flex items-center gap-1 font-bold text-amber-600">
                    <Star className="w-3.5 h-3.5 fill-amber-500" /> {r.ratings}
                  </span>
                </td>
                <td className="py-3 px-4 text-ink-secondary max-w-xs truncate">{r.title}</td>
                <td className="py-3 px-4 text-right">
                  <button
                    type="button"
                    onClick={async () => {
                      await clientApi(`reviews/${r.id}`, { method: "DELETE" });
                      toast("Review deleted", "info");
                      queryClient.invalidateQueries({ queryKey: ["admin-reviews", tenantSlug] });
                    }}
                    className="p-1.5 text-ink-muted hover:text-rose-700 cursor-pointer"
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
