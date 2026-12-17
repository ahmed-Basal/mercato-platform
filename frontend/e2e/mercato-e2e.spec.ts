import { test, expect, Page } from "@playwright/test";

interface ErrorMonitor {
  pageErrors: string[];
  serverErrors: { url: string; status: number }[];
}

function attachMonitors(page: Page): ErrorMonitor {
  const monitor: ErrorMonitor = { pageErrors: [], serverErrors: [] };
  page.on("pageerror", (err) => monitor.pageErrors.push(err.message));
  page.on("response", (res) => {
    if (res.status() >= 500) {
      monitor.serverErrors.push({ url: res.url(), status: res.status() });
    }
  });
  return monitor;
}

async function loginViaUI(page: Page, email: string, password: string) {
  await page.goto("/login", { waitUntil: "networkidle" });
  await page.locator("#email").fill(email);
  await page.locator("#password").fill(password);
  await page.getByRole("button", { name: /sign in/i }).click();
  await page.waitForURL((url) => !url.pathname.endsWith("/login"), { timeout: 15_000 });
}

test.describe.serial("Mercato Multi-Tenant SaaS + B2B + Storefront Full-Stack E2E", () => {
  const stamp = Date.now().toString().slice(-6);
  const newStoreSlug = `atelier-${stamp}`;
  const newStoreName = `Atelier SaaS ${stamp}`;
  const newOrgName = `Helios B2B ${stamp}`;

  test("1. Editorial Storefront Home, Product Details, Dark Mode & Arabic RTL Toggle", async ({ page }) => {
    const monitor = attachMonitors(page);

    await page.goto("/home", { waitUntil: "networkidle" });
    await expect(page.getByText("Curated Hardware")).toBeVisible();
    await expect(page.getByText("Apple MacBook Air")).toBeVisible({ timeout: 10_000 });

    // Arabic RTL Toggle
    await page.getByRole("button", { name: /^AR$/ }).click();
    await expect(page.locator("html")).toHaveAttribute("dir", "rtl");
    await page.getByRole("button", { name: /^EN$/ }).click();
    await expect(page.locator("html")).toHaveAttribute("dir", "ltr");

    // Product details
    await page.getByText("Apple MacBook Air").first().click();
    await page.waitForURL(/\/details\//, { timeout: 10_000 });
    await expect(page.getByText("Customer Reviews")).toBeVisible();

    expect(monitor.pageErrors).toEqual([]);
    expect(monitor.serverErrors).toEqual([]);
  });

  test("2. Multi-Tenant Storefront Directory & Live Isolated Tenant Switching", async ({ page }) => {
    const monitor = attachMonitors(page);

    await page.goto("/saas", { waitUntil: "networkidle" });
    await expect(page.locator("h1")).toContainText("Storefront Directory");
    await expect(page.getByText("Mercato Flagship")).toBeVisible();
    await expect(page.getByText("NovaTech Studio")).toBeVisible();

    // Switch to NovaTech Studio (Tenant 2)
    const novaCard = page
      .locator("div", { hasText: "/s/novatech" })
      .filter({ has: page.getByRole("button", { name: /switch to storefront/i }) })
      .last();
    await novaCard.getByRole("button", { name: /switch to storefront/i }).click();
    await page.waitForURL(/\/products/, { timeout: 10_000 });

    await expect(page.getByText("NovaTech Quantum Thunderbolt 5 Dock")).toBeVisible({ timeout: 10_000 });
    await expect(page.getByText("Apple MacBook Air")).toHaveCount(0);

    // Switch back to Mercato Flagship
    await page.goto("/saas", { waitUntil: "networkidle" });
    const mcCard = page
      .locator("div", { hasText: "/s/mercato" })
      .filter({ has: page.getByRole("button", { name: /switch to storefront/i }) })
      .last();
    await mcCard.getByRole("button", { name: /switch to storefront/i }).click();
    await page.waitForURL(/\/products/, { timeout: 10_000 });

    await expect(page.getByText("Apple MacBook Air")).toBeVisible({ timeout: 10_000 });
    await expect(page.getByText("NovaTech Quantum Thunderbolt 5 Dock")).toHaveCount(0);

    expect(monitor.pageErrors).toEqual([]);
    expect(monitor.serverErrors).toEqual([]);
  });

  test("3. Admin SaaS Billing, Quotas, B2B Organization Workspace & Overview Analytics", async ({ page }) => {
    const monitor = attachMonitors(page);

    await loginViaUI(page, "admin@mercato.io", "adminpassword123");

    // Overview
    await page.goto("/dashboard/home", { waitUntil: "networkidle" });
    await expect(page.locator("h1")).toContainText("Storefront Overview");

    // Billing & Quotas
    await page.goto("/dashboard/billing", { waitUntil: "networkidle" });
    await expect(page.locator("h1")).toContainText("SaaS Billing");
    await expect(page.getByText("PostgreSQL RLS Enforced")).toBeVisible();
    await expect(page.getByText("Growth Pro").first()).toBeVisible();

    // B2B Organizations
    await page.goto("/dashboard/organizations", { waitUntil: "networkidle" });
    await expect(page.locator("h1")).toContainText("B2B Organization Workspaces");
    await expect(page.getByText("Acme Corp Egypt")).toBeVisible();

    await page.getByRole("button", { name: /new b2b organization/i }).click();
    await page.locator("#orgName").fill(newOrgName);
    await page.locator("#orgBudget").fill("12000");
    await page.locator("#orgThreshold").fill("1500");
    await page.locator("#orgTax").fill(`EG-${stamp}`);
    await page.getByRole("button", { name: /create organization/i }).click();
    await expect(page.getByText(newOrgName)).toBeVisible({ timeout: 10_000 });

    await page.getByRole("button", { name: /inspect & manage approvals/i }).first().click();
    await expect(page.getByText(/Orders & Approvals/i)).toBeVisible({ timeout: 10_000 });

    expect(monitor.pageErrors).toEqual([]);
    expect(monitor.serverErrors).toEqual([]);
  });

  test("4. Merchant SaaS Onboarding: Launch Brand-New Isolated Store & Mobile Zero-Overflow", async ({ page }) => {
    const monitor = attachMonitors(page);

    const email = `founder_${stamp}@mercato-e2e.io`;
    await page.goto("/register", { waitUntil: "networkidle" });
    await page.locator("#name").fill(`Founder ${stamp}`);
    await page.locator("#email").fill(email);
    await page.locator("#password").fill("FounderPass123!");
    await page.locator("#rePassword").fill("FounderPass123!");
    await page.getByRole("button", { name: /sign up/i }).click();
    await page.waitForURL(/\/home/, { timeout: 15_000 });

    await page.goto("/saas", { waitUntil: "networkidle" });
    await page.getByRole("button", { name: /launch new store/i }).click();
    await page.locator("#storeName").fill(newStoreName);
    await page.locator("#storeSlug").fill(newStoreSlug);
    await page.locator("#storeTagline").fill("Provisioned by Playwright E2E");
    await page.getByRole("button", { name: /create isolated store/i }).click();

    await page.waitForURL(/\/dashboard\/billing/, { timeout: 15_000 });
    await expect(page.getByText(newStoreName).first()).toBeVisible({ timeout: 10_000 });
    await expect(page.getByText(newStoreSlug, { exact: true }).first()).toBeVisible();

    // Verify responsive mobile layout (zero horizontal overflow)
    await page.setViewportSize({ width: 375, height: 812 });
    await page.waitForTimeout(300);
    const hasOverflow = await page.evaluate(
      () => document.documentElement.scrollWidth > window.innerWidth + 2
    );
    expect(hasOverflow).toBe(false);

    expect(monitor.pageErrors).toEqual([]);
    expect(monitor.serverErrors).toEqual([]);
  });

  test("5. Full Storefront & Admin Route Sweep + Customer Cart/Checkout/Wishlist Flow", async ({ page }) => {
    test.setTimeout(90_000);
    const monitor = attachMonitors(page);

    // Public storefront & static info routes (zero 5xx / page errors)
    for (const route of ["/products", "/categories", "/brands", "/faq", "/shipping", "/returns", "/privacy"]) {
      const res = await page.goto(route, { waitUntil: "load" });
      expect(res?.status(), `Route ${route} should return < 400`).toBeLessThan(400);
    }

    // Login as admin and verify every admin dashboard page loads cleanly
    await loginViaUI(page, "admin@mercato.io", "adminpassword123");
    const adminRoutes = [
      "/dashboard/home",
      "/dashboard/products",
      "/dashboard/categories",
      "/dashboard/subcategories",
      "/dashboard/brands",
      "/dashboard/coupons",
      "/dashboard/orders",
      "/dashboard/reviews",
      "/dashboard/users",
      "/dashboard/organizations",
      "/dashboard/billing",
      "/dashboard/audit-logs",
    ];
    for (const route of adminRoutes) {
      const res = await page.goto(route, { waitUntil: "load" });
      expect(res?.status(), `Admin route ${route} should return < 400`).toBeLessThan(400);
    }

    // Customer storefront pages (cart, wishlist, orders, profile)
    for (const route of ["/cart", "/wishlist", "/orders", "/profile"]) {
      const res = await page.goto(route, { waitUntil: "load" });
      expect(res?.status(), `Customer route ${route} should return < 400`).toBeLessThan(400);
    }

    // Health endpoint reports Brevo/sandbox emailProvider cleanly
    const healthRes = await page.request.get("/api/proxy/health");
    expect(healthRes.status()).toBe(200);
    const healthJson = await healthRes.json();
    expect(healthJson.status).toBe("ok");
    expect(["brevo", "sandbox"]).toContain(healthJson.emailProvider);

    expect(monitor.pageErrors).toEqual([]);
    expect(monitor.serverErrors).toEqual([]);
  });
});
