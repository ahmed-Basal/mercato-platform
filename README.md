<p align="center">
  <img src="docs/assets/mercato-logo.svg" alt="Mercato Logo" width="220" />
</p>

<h1 align="center">Mercato — Multi-Tenant Commerce SaaS & B2B Workspaces</h1>

<p align="center">
  <strong>Production-grade Multi-Tenant E-Commerce SaaS & B2B Organization Platform</strong><br/>
  Laravel 12 Modular Monolith (Clean/Hexagonal) · PostgreSQL <code>FORCE ROW LEVEL SECURITY</code> · Next.js App Router (React 19) · BFF <code>HttpOnly</code> Auth · Dual-Layer Stripe · Brevo Transactional Email
</p>

<p align="center">
  <strong>Live Storefront & Admin:</strong> <a href="https://mercato-web.vercel.app">https://mercato-web.vercel.app</a> ·
  <strong>Live Laravel 12 API:</strong> <a href="https://mercato-api-production.up.railway.app/api/v1/health">https://mercato-api-production.up.railway.app</a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.3+" />
  <img src="https://img.shields.io/badge/Laravel-12_Modular_Monolith-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 12" />
  <img src="https://img.shields.io/badge/PostgreSQL-FORCE_RLS-4169E1?style=flat-square&logo=postgresql&logoColor=white" alt="PostgreSQL RLS" />
  <img src="https://img.shields.io/badge/Next.js-App_Router_%2B_React_19-111317?style=flat-square&logo=nextdotjs&logoColor=white" alt="Next.js" />
  <img src="https://img.shields.io/badge/PHPStan-Level_8_(0_Errors)-2ea44f?style=flat-square" alt="PHPStan Level 8" />
  <img src="https://img.shields.io/badge/Deptrac-0_Violations-2ea44f?style=flat-square" alt="Deptrac" />
  <img src="https://img.shields.io/badge/Email-Brevo_API_v3-0B996E?style=flat-square" alt="Brevo" />
</p>

---

## Architecture Overview

Mercato is engineered as a **strict 7-Module Clean/Hexagonal Modular Monolith** on **Laravel 12** paired with a **Next.js App Router + React 19 BFF Frontend**. Architectural boundaries are enforced automatically in CI via **Deptrac** (both layer and module boundary rules), **PHPStan / Larastan Level 8**, and **Pest Architecture Tests**.

```mermaid
flowchart TB
    subgraph Web["Next.js App Router + React 19 (Modular Feature Slices)"]
        RSC["Storefront RSC / SSR Pages"]
        UI["Editorial Light/Dark + Arabic RTL UI"]
        BFF["Next.js BFF Route Handlers (/api/auth/*, /api/proxy/*)\nHttpOnly Cookies + Silent Refresh Rotation"]
        RSC --> BFF
        UI --> BFF
    end

    subgraph API["Laravel 12 Modular Monolith (7 Bounded Modules)"]
        MW["TenantMiddleware (Fail-Closed TenantContext + Anti-Spoofing)"]
        MODS["Tenancy | Billing | Organizations | Identity | Catalog | Commerce | Governance"]
        PLAT["Shared Platform: PgSQL RLS Binder · JwtService · StripeGateway · BrevoMailGateway · SSE · Prometheus"]
        MW --> MODS
        MODS --> PLAT
    end

    subgraph Infra["Data & External Services"]
        PG["PostgreSQL 16/18\nENABLE & FORCE ROW LEVEL SECURITY"]
        STRIPE["Stripe (SaaS Subscriptions + Storefront Checkout)"]
        BREVO["Brevo v3 REST API (Verification, OTP, Order Confirmation)"]
    end

    BFF -->|"Bearer JWT + X-Tenant-Slug"| MW
    PLAT --> PG
    PLAT --> STRIPE
    PLAT --> BREVO
```

### Bounded Modules & Enforced Layer Purity

```mermaid
flowchart LR
    INT["Interface Layer\n(HTTP Controllers, Routes)"] --> APP["Application Layer\n(Use-Case Services & Repository Ports)"]
    APP --> DOM["Domain Layer\n(Pure PHP Policies & Calculators)"]
    INF["Infrastructure Layer\n(PostgreSQL RLS Repositories)"] -. implements .-> APP
    DOM --> KERNEL["Shared Kernel\n(Money cents, Slug, TenantContext, DomainException)"]
```

| Module | Responsibilities |
|---|---|
| **Tenancy** | Storefront directory, self-serve merchant onboarding, tenant memberships, plan quota guards (`products`, `staff`, `organizations`, `orders`) |
| **Billing** | SaaS Plans (`Starter Free`, `Growth Pro`, `Enterprise`), Stripe Subscription checkout & Billing Portal, entitlement sync, grace periods |
| **Organizations** | B2B workspaces, monthly spending budgets, per-member limits, PO numbers, `org_owner` / `approver` / `buyer` approval workflows (rejections atomically restore stock & budget) |
| **Identity** | Tenant-scoped JWT access tokens (`sub`, `tid`, `tenantRole`), DB-backed Refresh Token Rotation with reuse detection & family revocation, OTP reset, email verification, Scoped API Keys |
| **Catalog** | Products, Variants, Categories, Subcategories, Brands, Reviews, media uploads, quota enforcement |
| **Commerce** | Cart, Coupons, Wishlist, atomic `InventoryReservation` locks, COD / B2B Invoice / Stripe Checkout, Dual-Layer signed Stripe Webhook idempotency inbox |
| **Governance** | Redacted Audit Logs, DB + Real-Time SSE Notifications (`/api/v1/notifications/stream`), Dashboard Analytics, Health (`/health`), Readiness (`/ready`), Prometheus (`/metrics`) |

---

## Live UI Showcase

### Editorial Storefront (Light, Dark & Arabic RTL)
| Storefront Home (Light) | Storefront Home (Dark) |
|---|---|
| ![Home Light](docs/screenshots/01-home.png) | ![Home Dark](docs/screenshots/07-home-dark.png) |

| Product Catalog | Multi-Tenant SaaS Storefront Directory |
|---|---|
| ![Products](docs/screenshots/02-products.png) | ![SaaS Hub](docs/screenshots/05-saas-hub.png) |

### Admin Command Center, SaaS Billing & B2B Workspaces
| Admin Storefront Overview | SaaS Billing & PostgreSQL RLS Quotas |
|---|---|
| ![Admin Overview](docs/screenshots/08-admin-overview.png) | ![SaaS Billing](docs/screenshots/09-admin-billing.png) |

| B2B Organization Workspaces & Approvals | Catalog & Orders Management |
|---|---|
| ![B2B Organizations](docs/screenshots/10-admin-organizations.png) | ![Admin Orders](docs/screenshots/12-admin-orders.png) |

### Responsive Mobile (Zero Horizontal Overflow)
| Mobile Storefront (`375×812`) | Mobile SaaS Billing (`375×812`) |
|---|---|
| ![Mobile Home](docs/screenshots/13-mobile-home.png) | ![Mobile Billing](docs/screenshots/14-mobile-billing.png) |

---

## Verified Quality Gates

| Gate | Command | Verified Status |
|---|---|---|
| **Deptrac Layer Architecture** | `deptrac analyse --config-file=backend/architecture/deptrac.layers.yaml` | **0 Violations** (994 allowed) |
| **Deptrac Module Boundaries** | `deptrac analyse --config-file=backend/architecture/deptrac.modules.yaml` | **0 Violations** (922 allowed) |
| **PHPStan / Larastan Level 8** | `phpstan analyse --configuration=backend/phpstan.neon` | **0 Errors** (60/60 files) |
| **Pest Full Backend Suite** | `pest --configuration=backend/phpunit.xml` | **16 / 16 Passed** (128 assertions: Arch, Security, `NOBYPASSRLS` FORCE RLS, B2B, Signed Stripe, Brevo v3 + XSS) |
| **Next.js Production Build** | `npm run build --prefix frontend` | **Passed** (40 routes, 0 TS/CSS errors) |
| **Playwright Full-Stack E2E** | `npx --prefix frontend playwright test` | **5 / 5 Passed** (Storefront, RTL/Dark, Multi-Tenant Switching, Admin/Billing/B2B, Merchant Onboarding, 23-route Sweep + Mobile) |

---

## Seeded Demo Tenants & Accounts

| Tenant Slug | Plan | Role | Email | Password |
|---|---|---|---|---|
| `mercato` | **Growth Pro** (B2B + Analytics enabled) | Store Admin / Owner | `admin@mercato.io` | `adminpassword123` |
| `mercato` | Growth Pro | Customer / B2B Buyer (Acme Corp) | `customer@mercato.io` | `password123` |
| `novatech` | **Starter Free** (Isolated tenant #2) | Store Admin | `admin@novatech.io` | `adminpassword123` |

---

## Quick Start

### 1. Local Development
```bash
# Backend setup (PostgreSQL 16+)
cp backend/.env.example backend/.env
cd backend && composer install && php artisan key:generate
php artisan migrate --force && php artisan db:rls && php artisan db:seed --force

# Frontend setup
cd ../frontend && npm ci

# Run both servers (from monorepo root)
npm run dev:backend   # http://127.0.0.1:8000/api/v1
npm run dev:frontend  # http://127.0.0.1:3000
```

### 2. Docker Compose (Full Stack)
```bash
docker compose up --build
```

### 3. Production Environment (Railway / Vercel + Brevo)
Set these environment variables on the Laravel API service:
- `DATABASE_URL` (PostgreSQL connection URL)
- `APP_KEY` (`base64:...`), `APP_ENV=production`, `APP_DEBUG=false`
- `JWT_SECRET` (64+ char secret)
- `FRONTEND_URL` & `ALLOWED_ORIGINS` (your deployed frontend URL)
- `BREVO_API_KEY`, `BREVO_SENDER_EMAIL`, `BREVO_SENDER_NAME=Mercato`
- Optional: `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`

Set on the Next.js Frontend service:
- `BACKEND_API_URL` (your deployed Laravel API origin, e.g. `https://mercato-api.up.railway.app`)
