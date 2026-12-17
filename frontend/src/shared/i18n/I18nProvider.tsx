"use client";

import React, { createContext, useContext, useEffect, useState } from "react";

type Locale = "en" | "ar";

const DICTIONARY: Record<Locale, Record<string, string>> = {
  en: {
    "nav.home": "Home",
    "nav.products": "Products",
    "nav.categories": "Categories",
    "nav.brands": "Brands",
    "nav.stores": "Stores",
    "nav.searchPlaceholder": "Search hardware, brands, SKUs...",
    "nav.wishlist": "Wishlist",
    "nav.cart": "Cart",
    "nav.notifications": "Notifications",
    "nav.markAllRead": "Mark all read",
    "nav.noNotifications": "No notifications yet",
    "nav.profile": "My Profile",
    "nav.orders": "My Orders",
    "nav.dashboard": "Admin Panel",
    "nav.logout": "Sign Out",
    "nav.login": "Sign In",
    "nav.register": "Register",
    "banner.verifyEmail": "Please verify your email address to unlock full account security.",
    "banner.resend": "Resend verification",
    "hero.title1": "Curated Hardware &",
    "hero.title2": "Everyday Essentials.",
    "hero.subtitle":
      "Flagship laptops, studio audio, technical outerwear, and fine accessories — isolated multi-tenant commerce ready to ship.",
    "hero.explore": "Explore Collection",
    "hero.browseBrands": "Browse Brands",
    "home.featuredBrands": "Featured Brands",
    "home.featuredBrandsSub": "Top recognized manufacturers and designers",
    "home.viewAllBrands": "View all brands",
    "home.trending": "Trending Catalog",
    "home.searchCatalog": "Search catalog...",
  },
  ar: {
    "nav.home": "الرئيسية",
    "nav.products": "المنتجات",
    "nav.categories": "الأقسام",
    "nav.brands": "الماركات",
    "nav.stores": "المتاجر",
    "nav.searchPlaceholder": "ابحث عن المنتجات أو الماركات...",
    "nav.wishlist": "المفضلة",
    "nav.cart": "السلة",
    "nav.notifications": "الإشعارات",
    "nav.markAllRead": "تحديد الكل كمقروء",
    "nav.noNotifications": "لا توجد إشعارات حالياً",
    "nav.profile": "حسابي",
    "nav.orders": "طلباتي",
    "nav.dashboard": "لوحة الإدارة",
    "nav.logout": "تسجيل الخروج",
    "nav.login": "تسجيل الدخول",
    "nav.register": "حساب جديد",
    "banner.verifyEmail": "يرجى تفعيل بريدك الإلكتروني لتأمين حسابك بالكامل.",
    "banner.resend": "إعادة الإرسال",
    "hero.title1": "أجهزة منتقاة بعناية و",
    "hero.title2": "أساسيات كل يوم.",
    "hero.subtitle":
      "أحدث اللابتوبات، سماعات الاستوديو، الملابس التقنية، والإكسسوارات الفاخرة — منصة تجارة متعددة المتاجر جاهزة للشحن.",
    "hero.explore": "تصفح المجموعة",
    "hero.browseBrands": "تصفح الماركات",
    "home.featuredBrands": "أبرز الماركات",
    "home.featuredBrandsSub": "أشهر المصنّعين والمصممين المعتمدين",
    "home.viewAllBrands": "عرض كل الماركات",
    "home.trending": "المنتجات الرائجة",
    "home.searchCatalog": "ابحث في الكتالوج...",
  },
};

interface I18nContextValue {
  locale: Locale;
  isRtl: boolean;
  toggle: () => void;
  t: (key: string) => string;
}

const I18nContext = createContext<I18nContextValue>({
  locale: "en",
  isRtl: false,
  toggle: () => {},
  t: (k) => k,
});

export function I18nProvider({ children }: { children: React.ReactNode }) {
  const [locale, setLocale] = useState<Locale>("en");

  useEffect(() => {
    const saved = window.localStorage.getItem("mercato_locale");
    const next: Locale = saved === "ar" ? "ar" : "en";
    setLocale(next);
    document.documentElement.lang = next;
    document.documentElement.dir = next === "ar" ? "rtl" : "ltr";
  }, []);

  const toggle = () => {
    setLocale((prev) => {
      const next: Locale = prev === "en" ? "ar" : "en";
      document.documentElement.lang = next;
      document.documentElement.dir = next === "ar" ? "rtl" : "ltr";
      window.localStorage.setItem("mercato_locale", next);
      return next;
    });
  };

  const t = (key: string) => DICTIONARY[locale][key] || DICTIONARY.en[key] || key;

  return (
    <I18nContext.Provider value={{ locale, isRtl: locale === "ar", toggle, t }}>
      {children}
    </I18nContext.Provider>
  );
}

export function useI18n() {
  return useContext(I18nContext);
}
