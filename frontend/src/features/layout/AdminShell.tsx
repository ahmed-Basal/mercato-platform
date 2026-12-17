"use client";

import React, { useState } from "react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import {
  BarChart3,
  Bell,
  Briefcase,
  ChevronLeft,
  ChevronRight,
  CreditCard,
  FolderOpen,
  Globe,
  History,
  LayoutGrid,
  LogOut,
  Menu,
  Moon,
  Package,
  ShoppingBag,
  Star,
  Sun,
  Tag,
  Ticket,
  Users,
} from "lucide-react";
import { useAuth } from "@/features/auth/AuthContext";
import { useTheme } from "@/shared/theme/ThemeProvider";
import { useToast } from "@/shared/ui/ToastProvider";

export function AdminShell({ children }: { children: React.ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const { user, loading, isAdmin, isSuperAdmin, tenantSlug, logout } = useAuth();
  const { isDark, toggle: toggleTheme } = useTheme();
  const { toast } = useToast();
  const [sidebarOpen, setSidebarOpen] = useState(true);
  const [mobileOpen, setMobileOpen] = useState(false);

  if (loading) {
    return (
      <div className="min-h-screen bg-canvas flex items-center justify-center">
        <div className="w-8 h-8 rounded-full border-2 border-brand border-t-transparent animate-spin" />
      </div>
    );
  }

  if (!isAdmin) {
    return (
      <div className="min-h-screen bg-canvas flex items-center justify-center p-4">
        <div className="max-w-md w-full p-8 rounded-2xl bg-surface border border-line text-center shadow-card space-y-4">
          <h1 className="font-display text-2xl font-bold text-ink">Admin Access Required</h1>
          <p className="text-sm text-ink-secondary">
            Sign in with a Store Owner, Admin, or Manager account for tenant{" "}
            <span className="font-semibold text-brand">/{tenantSlug}</span>.
          </p>
          <div className="flex justify-center gap-3 pt-2">
            <Link
              href="/login"
              className="px-5 py-2.5 rounded-xl bg-brand text-white text-xs font-semibold hover:bg-brand-hover"
            >
              Sign In
            </Link>
            <Link
              href="/home"
              className="px-5 py-2.5 rounded-xl bg-elevated border border-line text-ink text-xs font-semibold"
            >
              Back to Store
            </Link>
          </div>
        </div>
      </div>
    );
  }

  const navItems = [
    { href: "/dashboard/home", label: "Overview", icon: BarChart3, superOnly: false },
    { href: "/dashboard/products", label: "Products", icon: Package, superOnly: false },
    { href: "/dashboard/categories", label: "Categories", icon: LayoutGrid, superOnly: false },
    { href: "/dashboard/subcategories", label: "Subcategories", icon: FolderOpen, superOnly: false },
    { href: "/dashboard/brands", label: "Brands", icon: Tag, superOnly: false },
    { href: "/dashboard/orders", label: "Orders", icon: ShoppingBag, superOnly: false },
    { href: "/dashboard/reviews", label: "Reviews", icon: Star, superOnly: false },
    { href: "/dashboard/coupons", label: "Coupons", icon: Ticket, superOnly: false },
    { href: "/dashboard/billing", label: "Billing & Plan", icon: CreditCard, superOnly: false },
    { href: "/dashboard/organizations", label: "B2B Orgs", icon: Briefcase, superOnly: false },
    { href: "/dashboard/users", label: "Users", icon: Users, superOnly: true },
    { href: "/dashboard/audit-logs", label: "Audit Logs", icon: History, superOnly: true },
  ].filter((item) => !item.superOnly || isSuperAdmin);

  const handleLogout = async () => {
    await logout();
    toast("Signed out", "info");
    router.push("/home");
  };

  return (
    <div className="min-h-screen bg-canvas flex text-ink">
      {/* Mobile Backdrop */}
      {mobileOpen && (
        <div
          className="fixed inset-0 z-30 bg-black/40 md:hidden"
          onClick={() => setMobileOpen(false)}
        />
      )}

      {/* Sidebar */}
      <aside
        className={`fixed top-0 left-0 bottom-0 z-40 bg-surface border-r border-line flex flex-col transition-all duration-300 shadow-sm no-print ${
          sidebarOpen ? "w-64" : "w-20"
        } ${mobileOpen ? "translate-x-0" : "-translate-x-full md:translate-x-0"}`}
      >
        <div className="h-16 px-4 flex items-center justify-between border-b border-line">
          <div className="flex items-center gap-3 min-w-0">
            <div className="w-8 h-8 rounded-md bg-brand flex items-center justify-center text-white font-display font-bold text-xs tracking-tighter shrink-0">
              MC
            </div>
            {sidebarOpen && (
              <div className="min-w-0">
                <span className="font-display font-bold text-base text-ink tracking-tight block truncate">
                  Mercato Admin
                </span>
                <span className="text-[10px] font-semibold text-brand block truncate">
                  /{tenantSlug}
                </span>
              </div>
            )}
          </div>
          <button
            type="button"
            onClick={() => setSidebarOpen((v) => !v)}
            className="hidden md:flex p-1.5 rounded-lg text-ink-muted hover:text-ink hover:bg-elevated cursor-pointer"
          >
            {sidebarOpen ? <ChevronLeft className="w-4 h-4" /> : <ChevronRight className="w-4 h-4" />}
          </button>
        </div>

        <nav className="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
          {navItems.map((item) => {
            const Icon = item.icon;
            const active = pathname === item.href || pathname.startsWith(item.href + "/");
            return (
              <Link
                key={item.href}
                href={item.href}
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 px-3 py-2.5 rounded-xl text-xs font-medium transition-all ${
                  active
                    ? "bg-brand text-white shadow-brand font-semibold"
                    : "text-ink-secondary hover:text-ink hover:bg-elevated"
                }`}
              >
                <Icon className="w-4 h-4 shrink-0" />
                {sidebarOpen && <span className="truncate">{item.label}</span>}
              </Link>
            );
          })}
        </nav>

        <div className="p-3 border-t border-line space-y-1">
          <Link
            href="/home"
            className="flex items-center gap-3 px-3 py-2 rounded-xl text-xs font-medium text-ink-secondary hover:text-ink hover:bg-elevated"
          >
            <Globe className="w-4 h-4 shrink-0" />
            {sidebarOpen && <span>Storefront</span>}
          </Link>
          <button
            type="button"
            onClick={handleLogout}
            className="w-full flex items-center gap-3 px-3 py-2 rounded-xl text-xs font-medium text-rose-700 hover:bg-rose-500/10 cursor-pointer"
          >
            <LogOut className="w-4 h-4 shrink-0" />
            {sidebarOpen && <span>Logout</span>}
          </button>
        </div>
      </aside>

      {/* Main Content */}
      <div
        className={`flex-1 flex flex-col min-w-0 max-w-full overflow-x-hidden transition-all duration-300 ${
          sidebarOpen ? "md:pl-64" : "md:pl-20"
        }`}
      >
        <header className="h-16 bg-surface/95 backdrop-blur-md border-b border-line px-4 sm:px-6 flex items-center justify-between sticky top-0 z-30 no-print">
          <button
            type="button"
            onClick={() => setMobileOpen((v) => !v)}
            className="md:hidden p-2 rounded-xl text-ink-secondary hover:text-ink hover:bg-elevated cursor-pointer"
            aria-label="Open admin menu"
          >
            <Menu className="w-5 h-5" />
          </button>
          <div className="hidden md:flex items-center gap-2 text-xs text-ink-muted">
            <span>Workspace:</span>
            <span className="px-2 py-0.5 rounded-md bg-brand-muted text-brand font-bold">
              /{tenantSlug}
            </span>
          </div>

          <div className="flex items-center gap-2 sm:gap-3">
            <button
              type="button"
              onClick={toggleTheme}
              className="p-2 rounded-xl text-ink-secondary hover:text-ink hover:bg-elevated cursor-pointer"
              title="Toggle theme"
            >
              {isDark ? <Sun className="w-4 h-4 text-amber-400" /> : <Moon className="w-4 h-4" />}
            </button>
            <Link
              href="/dashboard/orders"
              className="p-2 rounded-xl text-ink-secondary hover:text-ink hover:bg-elevated"
              title="Orders"
            >
              <Bell className="w-4 h-4" />
            </Link>
            <span className="px-2.5 py-1 rounded-md bg-elevated text-ink border border-line text-[11px] font-semibold uppercase tracking-wider">
              {user?.tenantRole || user?.role}
            </span>
            <div className="flex items-center gap-2 text-xs font-semibold text-ink">
              <div className="w-7 h-7 rounded-full bg-ink dark:bg-brand flex items-center justify-center text-white text-xs font-bold">
                {user?.name?.charAt(0).toUpperCase() || "A"}
              </div>
              <span className="hidden sm:inline">{user?.name}</span>
            </div>
          </div>
        </header>

        <main className="flex-1 p-4 sm:p-6 max-w-7xl w-full mx-auto">{children}</main>
      </div>
    </div>
  );
}
