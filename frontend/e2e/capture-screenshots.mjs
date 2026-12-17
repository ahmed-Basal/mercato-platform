import { chromium } from "@playwright/test";
import path from "path";
import fs from "fs";
import { fileURLToPath } from "url";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const BASE = process.env.PLAYWRIGHT_BASE_URL || "http://127.0.0.1:3000";
const OUT_DIR = path.resolve(__dirname, "../../docs/screenshots");
fs.mkdirSync(OUT_DIR, { recursive: true });

async function run() {
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();

  const shot = async (name, url, waitMs = 800) => {
    await page.goto(`${BASE}${url}`, { waitUntil: "networkidle" });
    await page.waitForTimeout(waitMs);
    await page.screenshot({ path: path.join(OUT_DIR, name), fullPage: false });
    console.log("Captured", name);
  };

  // Public Storefront
  await shot("01-home.png", "/home");
  await shot("02-products.png", "/products");
  await shot("03-categories.png", "/categories");
  await shot("04-brands.png", "/brands");
  await shot("05-saas-hub.png", "/saas");
  await shot("06-login.png", "/login");

  // Dark Mode Home
  await page.goto(`${BASE}/home`, { waitUntil: "networkidle" });
  await page.locator('button[title*="Dark"]').click();
  await page.waitForTimeout(400);
  await page.screenshot({ path: path.join(OUT_DIR, "07-home-dark.png"), fullPage: false });
  await page.locator('button[title*="Light"]').click();
  await page.waitForTimeout(300);
  console.log("Captured 07-home-dark.png");

  // Sign in as Mercato Admin
  await page.goto(`${BASE}/login`, { waitUntil: "networkidle" });
  await page.locator("#email").fill("admin@mercato.io");
  await page.locator("#password").fill("adminpassword123");
  await page.getByRole("button", { name: /sign in/i }).click();
  await page.waitForURL((u) => !u.pathname.endsWith("/login"), { timeout: 15_000 });

  await shot("08-admin-overview.png", "/dashboard/home", 1000);
  await shot("09-admin-billing.png", "/dashboard/billing");
  await shot("10-admin-organizations.png", "/dashboard/organizations");
  await shot("11-admin-products.png", "/dashboard/products");
  await shot("12-admin-orders.png", "/dashboard/orders");

  // Mobile Screenshots
  await page.setViewportSize({ width: 375, height: 812 });
  await shot("13-mobile-home.png", "/home");
  await shot("14-mobile-billing.png", "/dashboard/billing");

  await browser.close();
}

run().catch((err) => {
  console.error(err);
  process.exit(1);
});
