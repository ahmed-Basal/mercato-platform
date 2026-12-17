"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import {
  Bell,
  Box,
  ChevronDown,
  Heart,
  LogOut,
  Mail,
  Menu,
  Moon,
  Search,
  Shield,
  ShoppingCart,
  Store,
  Sun,
  User,
  X,
} from "lucide-react";
import { useAuth } from "@/features/auth/AuthContext";
import { useTheme } from "@/shared/theme/ThemeProvider";
import { useI18n } from "@/shared/i18n/I18nProvider";
import { useToast } from "@/shared/ui/ToastProvider";
import { clientApi } from "@/shared/api/client";
import { CartState, NotificationItem, ProductItem } from "@/entities/types";
import { formatMoney, resolveMediaUrl } from "@/shared/config/env";

export function StoreNavbar() {
  const pathname = usePathname();
  const router = useRouter();
  const queryClient = useQueryClient();
  const { user, isLoggedIn, isAdmin, tenantSlug, currentStore, logout } = useAuth();
  const { isDark, toggle: toggleTheme } = useTheme();
  const { isRtl, toggle: toggleLang, t } = useI18n();
  const { toast } = useToast();

  const [searchQuery, setSearchQuery] = useState("");
  const [searchResults, setSearchResults] = useState<ProductItem[]>([]);
  const [showSearch, setShowSearch] = useState(false);
  const [showNotifs, setShowNotifs] = useState(false);
  const [showUserMenu, setShowUserMenu] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [resending, setResending] = useState(false);

  const { data: cartRes } = useQuery({
    queryKey: ["cart", tenantSlug],
    queryFn: () => clientApi<{ numOfCartItems: number; data: CartState }>("cart"),
    enabled: isLoggedIn,
  });

  const { data: notifRes } = useQuery({
    queryKey: ["notifications", tenantSlug],
    queryFn: () =>
      clientApi<{ unreadCount: number; data: NotificationItem[] }>("notifications"),
    enabled: isLoggedIn,
    refetchInterval: 30_000,
  });

  const cartCount = cartRes?.numOfCartItems ?? 0;
  const notifications = notifRes?.data ?? [];
  const unreadCount = notifRes?.unreadCount ?? 0;

  useEffect(() => {
    const closeAll = () => {
      setShowSearch(false);
      setShowNotifs(false);
      setShowUserMenu(false);
    };
    window.addEventListener("click", closeAll);
    return () => window.removeEventListener("click", closeAll);
  }, []);

  useEffect(() => {
    const q = searchQuery.trim();
    if (q.length < 2) {
      setSearchResults([]);
      setShowSearch(false);
      return;
    }
    const timer = setTimeout(async () => {
      try {
        const res = await clientApi<{ data: ProductItem[] }>(
          `products?keyword=${encodeURIComponent(q)}&limit=5`
        );
        setSearchResults(res.data || []);
        setShowSearch(true);
      } catch {
        setSearchResults([]);
      }
    }, 220);
    return () => clearTimeout(timer);
  }, [searchQuery, tenantSlug]);

  const submitSearch = (e: React.FormEvent) => {
    e.preventDefault();
    setShowSearch(false);
    setMobileOpen(false);
    router.push(`/products?keyword=${encodeURIComponent(searchQuery.trim())}`);
  };

  const handleMarkAllRead = async () => {
    try {
      await clientApi("notifications/read-all", { method: "PUT" });
      queryClient.invalidateQueries({ queryKey: ["notifications", tenantSlug] });
    } catch {
      // ignore
    }
  };

  const handleOpenNotification = async (n: NotificationItem) => {
    setShowNotifs(false);
    if (!n.isRead) {
      await clientApi(`notifications/${n.id}/read`, { method: "PUT" }).catch(() => {});
      queryClient.invalidateQueries({ queryKey: ["notifications", tenantSlug] });
    }
    if (n.link) router.push(n.link);
  };

  const handleLogout = async () => {
    setShowUserMenu(false);
    await logout();
    toast("Signed out successfully", "info");
    router.push("/home");
  };

  const handleResendVerification = async () => {
    setResending(true);
    try {
      const res = await clientApi<{ verifyTokenPreview?: string | null }>(
        "auth/resend-verification",
        { method: "POST" }
      );
      toast(
        res.verifyTokenPreview
          ? `Verification token generated (dev): ${res.verifyTokenPreview.slice(0, 12)}...`
          : "Verification email dispatched!",
        "success"
      );
    } catch {
      toast("Failed to send verification email", "error");
    } finally {
      setResending(false);
    }
  };

  const navLinks = [
    { href: "/home", label: t("nav.home") },
    { href: "/products", label: t("nav.products") },
    { href: "/categories", label: t("nav.categories") },
    { href: "/brands", label: t("nav.brands") },
    { href: "/saas", label: t("nav.stores") },
  ];

  return (
    <>
      <nav className="fixed top-0 left-0 right-0 z-[9999] h-16 bg-surface/95 backdrop-blur-md border-b border-line no-print">
        <div className="max-w-7xl mx-auto px-4 h-full flex items-center justify-between gap-3">
          {/* LEFT: Brand + Links */}
          <div className="flex items-center gap-5 shrink-0">
            <Link href="/home" className="flex items-center gap-2.5 group">
              <div className="w-8 h-8 rounded-md bg-brand flex items-center justify-center text-white font-display font-extrabold text-xs tracking-tighter shadow-brand">
                MC
              </div>
              <div className="flex flex-col leading-none">
                <span className="font-display font-bold text-lg text-ink tracking-tight">
                  Mercato
                </span>
                {tenantSlug !== "mercato" && (
                  <span className="text-[10px] font-semibold text-brand truncate max-w-[110px]">
                    {currentStore?.tenant?.name || tenantSlug}
                  </span>
                )}
              </div>
            </Link>

            <div className="hidden lg:flex items-center gap-1">
              {navLinks.map((link) => {
                const active =
                  link.href === "/home"
                    ? pathname === "/" || pathname === "/home"
                    : pathname.startsWith(link.href);
                return (
                  <Link
                    key={link.href}
                    href={link.href}
                    className={`px-3 py-1.5 rounded-lg text-sm transition-all ${
                      active
                        ? "text-brand bg-brand-muted font-semibold"
                        : "text-ink-secondary hover:text-ink hover:bg-elevated"
                    }`}
                  >
                    {link.label}
                  </Link>
                );
              })}
            </div>
          </div>

          {/* CENTER: Global Live Autocomplete Search */}
          <div
            className="hidden md:block relative flex-1 max-w-sm"
            onClick={(e) => e.stopPropagation()}
          >
            <form onSubmit={submitSearch} className="relative">
              <Search className="w-3.5 h-3.5 absolute start-3 top-1/2 -translate-y-1/2 text-ink-muted" />
              <input
                type="search"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder={t("nav.searchPlaceholder")}
                className="w-full ps-9 pe-3 py-1.5 rounded-xl bg-elevated border border-line text-sm text-ink placeholder:text-ink-muted focus:outline-none focus:border-brand transition-all"
              />
            </form>

            {showSearch && (
              <div className="absolute start-0 end-0 mt-2 bg-surface border border-line rounded-2xl shadow-xl overflow-hidden z-[10001]">
                {searchResults.length > 0 ? (
                  <>
                    <div className="divide-y divide-line">
                      {searchResults.map((item) => (
                        <button
                          key={item.id}
                          type="button"
                          onClick={() => {
                            setShowSearch(false);
                            router.push(`/details/${item.id}`);
                          }}
                          className="w-full flex items-center gap-3 p-2.5 text-start hover:bg-elevated transition-colors cursor-pointer"
                        >
                          <img
                            src={resolveMediaUrl(item.imageCover)}
                            alt={item.title}
                            className="w-10 h-10 rounded-lg object-contain bg-frame shrink-0 p-1"
                          />
                          <div className="min-w-0 flex-1">
                            <p className="text-xs font-semibold text-ink truncate">
                              {item.title}
                            </p>
                            <p className="text-xs font-bold text-brand">
                              {formatMoney(item.priceAfterDiscount || item.price)}
                            </p>
                          </div>
                        </button>
                      ))}
                    </div>
                    <button
                      type="button"
                      onClick={submitSearch}
                      className="w-full py-2 text-center text-xs font-semibold text-brand bg-elevated hover:bg-subtle border-t border-line cursor-pointer"
                    >
                      View all results for &ldquo;{searchQuery}&rdquo;
                    </button>
                  </>
                ) : (
                  <div className="p-4 text-center text-xs text-ink-muted">
                    No matching products found.
                  </div>
                )}
              </div>
            )}
          </div>

          {/* RIGHT: Controls */}
          <div className="flex items-center gap-1 sm:gap-1.5 shrink-0">
            {/* Active Store Switcher Pill */}
            <Link
              href="/saas"
              className="hidden xl:flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-elevated border border-line text-xs font-semibold text-ink-secondary hover:text-brand hover:border-brand/40 transition-all"
              title="Switch Multi-Tenant Storefront"
            >
              <Store className="w-3.5 h-3.5 text-brand" />
              <span>/{tenantSlug}</span>
            </Link>

            {/* EN/AR Toggle */}
            <button
              type="button"
              onClick={toggleLang}
              className="px-2 py-1.5 rounded-lg text-xs font-bold text-ink-secondary hover:text-ink hover:bg-elevated border border-transparent hover:border-line transition-all cursor-pointer"
              title="Switch Language / تغيير اللغة"
            >
              {isRtl ? "EN" : "AR"}
            </button>

            {/* Dark Mode Toggle */}
            <button
              type="button"
              onClick={toggleTheme}
              className="p-2 rounded-xl text-ink-secondary hover:text-ink hover:bg-elevated transition-all cursor-pointer"
              title={isDark ? "Switch to Light Mode" : "Switch to Dark Mode"}
            >
              {isDark ? (
                <Sun className="w-4 h-4 text-amber-400" />
              ) : (
                <Moon className="w-4 h-4" />
              )}
            </button>

            {isLoggedIn && (
              <Link
                href="/wishlist"
                className="relative p-2 rounded-xl text-ink-secondary hover:text-rose-700 hover:bg-elevated transition-all"
                title={t("nav.wishlist")}
              >
                <Heart className="w-4 h-4" />
              </Link>
            )}

            <Link
              href="/cart"
              className="relative p-2 rounded-xl text-ink-secondary hover:text-brand hover:bg-elevated transition-all"
              title={t("nav.cart")}
            >
              <ShoppingCart className="w-4 h-4" />
              {cartCount > 0 && (
                <span className="absolute -top-0.5 -end-0.5 min-w-[18px] h-[18px] px-1 bg-brand text-white text-[10px] font-bold rounded-full flex items-center justify-center shadow-brand tabular-nums">
                  {cartCount}
                </span>
              )}
            </Link>

            {isLoggedIn ? (
              <>
                {/* Notifications Bell */}
                <div className="relative" onClick={(e) => e.stopPropagation()}>
                  <button
                    type="button"
                    onClick={() => {
                      setShowNotifs((v) => !v);
                      setShowUserMenu(false);
                    }}
                    className="relative p-2 rounded-xl text-ink-secondary hover:text-ink hover:bg-elevated transition-all cursor-pointer"
                    title={t("nav.notifications")}
                  >
                    <Bell className="w-4 h-4" />
                    {unreadCount > 0 && (
                      <span className="absolute -top-0.5 -end-0.5 min-w-[18px] h-[18px] px-1 bg-rose-700 text-white text-[10px] font-bold rounded-full flex items-center justify-center tabular-nums">
                        {unreadCount}
                      </span>
                    )}
                  </button>

                  {showNotifs && (
                    <div className="absolute end-0 mt-3 w-[calc(100vw-2rem)] sm:w-80 bg-surface border border-line rounded-2xl shadow-xl overflow-hidden z-[10000]">
                      <div className="px-4 py-3 border-b border-line bg-elevated flex items-center justify-between">
                        <span className="font-bold text-sm text-ink">
                          {t("nav.notifications")}
                        </span>
                        {unreadCount > 0 && (
                          <button
                            type="button"
                            onClick={handleMarkAllRead}
                            className="text-xs text-brand font-semibold hover:underline cursor-pointer"
                          >
                            {t("nav.markAllRead")}
                          </button>
                        )}
                      </div>
                      <div className="max-h-72 overflow-y-auto divide-y divide-line">
                        {notifications.length > 0 ? (
                          notifications.map((n) => (
                            <button
                              key={n.id}
                              type="button"
                              onClick={() => handleOpenNotification(n)}
                              className={`w-full text-start p-3 text-xs hover:bg-elevated transition-colors cursor-pointer block ${
                                !n.isRead ? "bg-brand-muted/60" : ""
                              }`}
                            >
                              <p className="font-bold text-ink mb-0.5">{n.title}</p>
                              <p className="text-ink-secondary leading-relaxed">
                                {n.message}
                              </p>
                              <span className="text-ink-muted mt-1 block text-[11px]">
                                {new Date(n.createdAt).toLocaleString()}
                              </span>
                            </button>
                          ))
                        ) : (
                          <div className="py-8 text-center text-xs text-ink-secondary">
                            {t("nav.noNotifications")}
                          </div>
                        )}
                      </div>
                    </div>
                  )}
                </div>

                {/* User Menu */}
                <div className="relative" onClick={(e) => e.stopPropagation()}>
                  <button
                    type="button"
                    onClick={() => {
                      setShowUserMenu((v) => !v);
                      setShowNotifs(false);
                    }}
                    className="flex items-center gap-2 ps-1.5 pe-2.5 py-1 rounded-full bg-elevated border border-line hover:border-brand transition-all cursor-pointer shadow-sm"
                  >
                    <div className="w-7 h-7 rounded-full bg-brand flex items-center justify-center text-white text-xs font-bold">
                      {user?.name?.charAt(0).toUpperCase() || "U"}
                    </div>
                    <span className="text-xs font-semibold text-ink max-w-[90px] truncate hidden sm:inline">
                      {user?.name || "Account"}
                    </span>
                    <ChevronDown
                      className={`w-3.5 h-3.5 text-ink-secondary transition-transform ${
                        showUserMenu ? "rotate-180" : ""
                      }`}
                    />
                  </button>

                  {showUserMenu && (
                    <div className="absolute end-0 mt-3 w-[min(16rem,calc(100vw-2rem))] bg-surface border border-line rounded-2xl shadow-xl overflow-hidden z-[10000]">
                      <div className="px-4 py-3.5 border-b border-line bg-elevated flex items-center gap-3">
                        <div className="w-9 h-9 rounded-full bg-brand flex items-center justify-center text-white font-bold text-sm shrink-0">
                          {user?.name?.charAt(0).toUpperCase() || "U"}
                        </div>
                        <div className="overflow-hidden">
                          <p className="text-sm font-bold text-ink truncate">
                            {user?.name}
                          </p>
                          <span className="inline-block px-2 py-0.5 mt-0.5 text-[10px] font-semibold uppercase tracking-wider rounded-md bg-brand-muted text-brand border border-brand/20">
                            {user?.tenantRole || user?.role || "customer"}
                          </span>
                        </div>
                      </div>

                      <div className="p-2 space-y-1">
                        <Link
                          href="/profile"
                          onClick={() => setShowUserMenu(false)}
                          className="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-medium text-ink-secondary hover:text-ink hover:bg-elevated"
                        >
                          <User className="w-4 h-4 text-ink-muted" /> {t("nav.profile")}
                        </Link>
                        <Link
                          href="/orders"
                          onClick={() => setShowUserMenu(false)}
                          className="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-medium text-ink-secondary hover:text-ink hover:bg-elevated"
                        >
                          <Box className="w-4 h-4 text-ink-muted" /> {t("nav.orders")}
                        </Link>
                        <Link
                          href="/wishlist"
                          onClick={() => setShowUserMenu(false)}
                          className="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-medium text-ink-secondary hover:text-ink hover:bg-elevated"
                        >
                          <Heart className="w-4 h-4 text-ink-muted" /> {t("nav.wishlist")}
                        </Link>

                        {isAdmin && (
                          <div className="pt-1 border-t border-line">
                            <Link
                              href="/dashboard/home"
                              onClick={() => setShowUserMenu(false)}
                              className="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-semibold text-brand hover:bg-brand-muted"
                            >
                              <Shield className="w-4 h-4" /> {t("nav.dashboard")}
                            </Link>
                          </div>
                        )}

                        <div className="pt-1 border-t border-line">
                          <button
                            type="button"
                            onClick={handleLogout}
                            className="w-full flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-medium text-rose-700 hover:bg-rose-500/10 cursor-pointer text-start"
                          >
                            <LogOut className="w-4 h-4" /> {t("nav.logout")}
                          </button>
                        </div>
                      </div>
                    </div>
                  )}
                </div>
              </>
            ) : (
              <div className="flex items-center gap-1.5">
                <Link
                  href="/login"
                  className="px-3 py-1.5 text-xs font-semibold text-ink-secondary hover:text-ink hover:bg-elevated rounded-md transition-colors"
                >
                  {t("nav.login")}
                </Link>
                <Link
                  href="/register"
                  className="px-3.5 py-1.5 text-xs font-semibold text-white bg-ink dark:bg-brand hover:opacity-90 rounded-md transition-colors"
                >
                  {t("nav.register")}
                </Link>
              </div>
            )}

            <button
              type="button"
              onClick={() => setMobileOpen((v) => !v)}
              className="lg:hidden p-2 rounded-xl text-ink-secondary hover:text-ink hover:bg-elevated cursor-pointer"
              aria-label="Toggle menu"
            >
              {mobileOpen ? <X className="w-5 h-5" /> : <Menu className="w-5 h-5" />}
            </button>
          </div>
        </div>

        {/* Mobile Drawer */}
        {mobileOpen && (
          <div className="lg:hidden border-t border-line bg-surface px-4 py-4 space-y-2 shadow-xl">
            <form onSubmit={submitSearch} className="mb-2 md:hidden">
              <input
                type="search"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder={t("nav.searchPlaceholder")}
                className="w-full px-3 py-2 rounded-xl bg-elevated border border-line text-sm text-ink placeholder:text-ink-muted focus:outline-none focus:border-brand"
              />
            </form>
            {navLinks.map((link) => (
              <Link
                key={link.href}
                href={link.href}
                onClick={() => setMobileOpen(false)}
                className="block px-3 py-2 rounded-lg text-sm text-ink-secondary hover:text-ink hover:bg-elevated"
              >
                {link.label}
              </Link>
            ))}
            {isLoggedIn && isAdmin && (
              <Link
                href="/dashboard/home"
                onClick={() => setMobileOpen(false)}
                className="block px-3 py-2 rounded-lg text-sm font-semibold text-brand hover:bg-brand-muted"
              >
                {t("nav.dashboard")}
              </Link>
            )}
          </div>
        )}
      </nav>

      <div className="h-16 no-print" />

      {isLoggedIn && user && !user.isEmailVerified && (
        <div className="bg-amber-500/15 border-b border-amber-500/30 text-ink px-4 py-2 text-xs flex flex-wrap items-center justify-center gap-3 no-print">
          <span className="flex items-center gap-1.5 font-medium">
            <Mail className="w-3.5 h-3.5 text-amber-600" />
            {t("banner.verifyEmail")}
          </span>
          <button
            type="button"
            onClick={handleResendVerification}
            disabled={resending}
            className="font-bold text-brand underline hover:opacity-80 cursor-pointer disabled:opacity-50"
          >
            {resending ? "Sending..." : t("banner.resend")}
          </button>
        </div>
      )}
    </>
  );
}
