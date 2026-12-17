<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';
        if ($isPgsql) {
            DB::statement("SELECT set_config('app.rls_bypass', 'on', false)");
        }

        try {
            $this->seedAll();
        } finally {
            if ($isPgsql) {
                DB::statement("SELECT set_config('app.rls_bypass', 'off', false)");
            }
        }
    }

    private function seedAll(): void
    {
        $now = Carbon::now();

        // Idempotent guard: clear existing records in FK-safe order
        $tables = [
            'stripe_webhook_events',
            'audit_logs',
            'notifications',
            'coupon_redemptions',
            'refresh_tokens',
            'inventory_reservations',
            'cart_items',
            'carts',
            'order_items',
            'orders',
            'reviews',
            'wishlist_items',
            'addresses',
            'api_permissions',
            'api_keys',
            'product_variants',
            'products',
            'subcategories',
            'categories',
            'brands',
            'coupons',
            'organization_members',
            'organizations',
            'tenant_memberships',
            'subscriptions',
            'tenants',
            'plans',
            'users',
        ];
        foreach ($tables as $tbl) {
            DB::table($tbl)->delete();
        }

        // 1. SaaS Plans (Free, Pro, Enterprise)
        $freePlanId = (string) Str::ulid();
        $proPlanId = (string) Str::ulid();
        $entPlanId = (string) Str::ulid();

        DB::table('plans')->insert([
            [
                'id' => $freePlanId,
                'code' => 'free',
                'name' => 'Starter Free',
                'description' => 'Launch your first storefront with pooled PostgreSQL RLS isolation and essential commerce tools.',
                'price_monthly_cents' => 0,
                'price_yearly_cents' => 0,
                'max_products' => 25,
                'max_staff' => 2,
                'max_organizations' => 1,
                'max_orders_per_month' => 100,
                'custom_domain_enabled' => false,
                'b2b_enabled' => false,
                'analytics_enabled' => false,
                'rate_limit_rps' => 20,
                'features' => json_encode([
                    'Up to 25 products',
                    '2 team seats',
                    '100 orders/month',
                    'PostgreSQL FORCE RLS isolation',
                    'Stripe Checkout & COD',
                ]),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => $proPlanId,
                'code' => 'pro',
                'name' => 'Growth Pro',
                'description' => 'Scale multi-store commerce with B2B organization workspaces, approval workflows, and live analytics.',
                'price_monthly_cents' => 4900,
                'price_yearly_cents' => 47000,
                'max_products' => 500,
                'max_staff' => 15,
                'max_organizations' => 25,
                'max_orders_per_month' => 5000,
                'custom_domain_enabled' => true,
                'b2b_enabled' => true,
                'analytics_enabled' => true,
                'rate_limit_rps' => 100,
                'features' => json_encode([
                    'Up to 500 products',
                    '15 team seats',
                    '25 B2B client organizations with budgets & approvals',
                    '5,000 orders/month',
                    'Custom domain & real-time analytics',
                    'Stripe Billing Portal & Webhooks',
                ]),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => $entPlanId,
                'code' => 'enterprise',
                'name' => 'Enterprise Bridge',
                'description' => 'Dedicated database silo bridge option, unlimited B2B workspaces, and priority SLA.',
                'price_monthly_cents' => 19900,
                'price_yearly_cents' => 190000,
                'max_products' => 50000,
                'max_staff' => 500,
                'max_organizations' => 1000,
                'max_orders_per_month' => 500000,
                'custom_domain_enabled' => true,
                'b2b_enabled' => true,
                'analytics_enabled' => true,
                'rate_limit_rps' => 500,
                'features' => json_encode([
                    '50,000+ products & 500 staff seats',
                    'Bridge/Silo database isolation option',
                    '1,000 B2B organizations & PO invoicing',
                    'Dedicated rate limits (500 RPS)',
                    'Full audit trails & SLA',
                ]),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        // 2. Two Isolated Multi-Tenant Storefronts
        $mercatoId = (string) Str::ulid();
        $novaTechId = (string) Str::ulid();

        DB::table('tenants')->insert([
            [
                'id' => $mercatoId,
                'name' => 'Mercato Flagship',
                'slug' => 'mercato',
                'tagline' => 'Curated Hardware & Editorial Commerce',
                'description' => 'Flagship multi-tenant storefront powered by Mercato Commerce SaaS.',
                'primary_color' => '#B44B2A',
                'currency' => 'USD',
                'isolation_tier' => 'pool',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => $novaTechId,
                'name' => 'NovaTech Studio',
                'slug' => 'novatech',
                'tagline' => 'Precision Creator Accessories',
                'description' => 'Independent second tenant storefront for strict multi-tenant RLS isolation.',
                'primary_color' => '#1E40AF',
                'currency' => 'USD',
                'isolation_tier' => 'pool',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        DB::table('subscriptions')->insert([
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'plan_id' => $proPlanId,
                'status' => 'active',
                'billing_interval' => 'monthly',
                'current_period_start' => $now->copy()->subDays(5),
                'current_period_end' => $now->copy()->addDays(25),
                'cancel_at_period_end' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $novaTechId,
                'plan_id' => $freePlanId,
                'status' => 'active',
                'billing_interval' => 'monthly',
                'current_period_start' => $now->copy()->subDays(2),
                'current_period_end' => $now->copy()->addDays(28),
                'cancel_at_period_end' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        // 3. Seeded Demo Accounts
        $adminId = (string) Str::ulid();
        $managerId = (string) Str::ulid();
        $customerId = (string) Str::ulid();
        $novaOwnerId = (string) Str::ulid();

        DB::table('users')->insert([
            [
                'id' => $adminId,
                'name' => 'Admin User',
                'slug' => 'admin-user',
                'email' => 'admin@mercato.io',
                'phone' => '+201001112233',
                'password' => Hash::make('adminpassword123'),
                'role' => 'admin',
                'active' => true,
                'is_email_verified' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => $managerId,
                'name' => 'Manager User',
                'slug' => 'manager-user',
                'email' => 'manager@mercato.io',
                'phone' => '+201004445566',
                'password' => Hash::make('managerpassword123'),
                'role' => 'manager',
                'active' => true,
                'is_email_verified' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => $customerId,
                'name' => 'Ahmed Saad',
                'slug' => 'ahmed-saad',
                'email' => 'ahmed@mercato.io',
                'phone' => '01012345678',
                'password' => Hash::make('userpassword123'),
                'role' => 'user',
                'active' => true,
                'is_email_verified' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => $novaOwnerId,
                'name' => 'NovaTech Owner',
                'slug' => 'novatech-owner',
                'email' => 'owner@novatech.io',
                'phone' => '+201009998877',
                'password' => Hash::make('novapassword123'),
                'role' => 'admin',
                'active' => true,
                'is_email_verified' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        DB::table('tenant_memberships')->insert([
            ['id' => (string) Str::ulid(), 'tenant_id' => $mercatoId, 'user_id' => $adminId, 'role' => 'owner', 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::ulid(), 'tenant_id' => $mercatoId, 'user_id' => $managerId, 'role' => 'manager', 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::ulid(), 'tenant_id' => $mercatoId, 'user_id' => $customerId, 'role' => 'customer', 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::ulid(), 'tenant_id' => $novaTechId, 'user_id' => $novaOwnerId, 'role' => 'owner', 'created_at' => $now, 'updated_at' => $now],
        ]);

        // 4. B2B Organization Workspace (Acme Corp Egypt) inside Mercato Flagship
        $acmeOrgId = (string) Str::ulid();
        DB::table('organizations')->insert([
            'id' => $acmeOrgId,
            'tenant_id' => $mercatoId,
            'name' => 'Acme Corp Egypt',
            'slug' => 'acme-corp',
            'tax_id' => 'EG-304-882-910',
            'billing_email' => 'procurement@acmecorp.eg',
            'monthly_budget_cents' => 500000,
            'spent_this_month_cents' => 109900,
            'approval_threshold_cents' => 50000,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('organization_members')->insert([
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'organization_id' => $acmeOrgId,
                'user_id' => $customerId,
                'role' => 'org_owner',
                'spending_limit_cents' => 250000,
                'created_at' => $now,
            ],
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'organization_id' => $acmeOrgId,
                'user_id' => $adminId,
                'role' => 'approver',
                'spending_limit_cents' => 500000,
                'created_at' => $now,
            ],
        ]);

        // Saved Addresses for Customer
        DB::table('addresses')->insert([
            [
                'id' => (string) Str::ulid(),
                'user_id' => $customerId,
                'alias' => 'Home',
                'details' => '14 Nile Corniche, Zamalek',
                'phone' => '01012345678',
                'city' => 'Cairo',
                'postal_code' => '11211',
                'is_default' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => (string) Str::ulid(),
                'user_id' => $customerId,
                'alias' => 'Office',
                'details' => 'Smart Village Bldg B4, 6th of October',
                'phone' => '01098765432',
                'city' => 'Giza',
                'postal_code' => '12577',
                'is_default' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        // 5. Categories, Subcategories, Brands (Tenant 1: Mercato)
        $categoryDefs = [
            ['name' => 'Electronics', 'slug' => 'electronics', 'image' => 'categories/mc-cat-electronics.jpg'],
            ['name' => 'Mobiles & Tablets', 'slug' => 'mobiles', 'image' => 'categories/mc-cat-mobiles.jpg'],
            ['name' => 'Laptops & Computers', 'slug' => 'laptops', 'image' => 'categories/mc-cat-laptops.jpg'],
            ['name' => 'Fashion & Bags', 'slug' => 'fashion', 'image' => 'categories/mc-cat-fashion.jpg'],
            ['name' => 'Men Clothes', 'slug' => 'men-clothes', 'image' => 'categories/mc-cat-menswear.jpg'],
            ['name' => 'Jewelry & Luxury', 'slug' => 'jewelry', 'image' => 'categories/mc-cat-jewelry.jpg'],
            ['name' => 'Gaming & Consoles', 'slug' => 'gaming', 'image' => 'categories/mc-cat-gaming.jpg'],
        ];
        $catIds = [];
        foreach ($categoryDefs as $c) {
            $id = (string) Str::ulid();
            $catIds[$c['slug']] = $id;
            DB::table('categories')->insert([
                'id' => $id,
                'tenant_id' => $mercatoId,
                'name' => $c['name'],
                'slug' => $c['slug'],
                'image' => $c['image'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $subDefs = [
            ['name' => 'Audio & Headphones', 'slug' => 'audio-headphones', 'description' => 'Studio monitors, noise-canceling headphones, and wireless earbuds', 'image' => 'subcategories/mc-sub-audio.jpg', 'cat' => 'electronics'],
            ['name' => 'Storage & Drives', 'slug' => 'storage-drives', 'description' => 'High-speed portable SSDs, external hard drives, and flash storage', 'image' => 'subcategories/mc-sub-storage.jpg', 'cat' => 'electronics'],
            ['name' => 'Smartphones', 'slug' => 'smartphones', 'description' => 'Latest 5G flagship smartphones with advanced AI and cameras', 'image' => 'subcategories/mc-sub-phones.jpg', 'cat' => 'mobiles'],
            ['name' => 'Mobile Accessories', 'slug' => 'mobile-accessories', 'description' => 'Fast wireless chargers, protective cases, and premium cables', 'image' => 'subcategories/mc-sub-phones.jpg', 'cat' => 'mobiles'],
            ['name' => 'Ultrabooks & MacBooks', 'slug' => 'ultrabooks-macbooks', 'description' => 'Thin, lightweight productivity laptops with all-day battery life', 'image' => 'subcategories/mc-sub-laptops.jpg', 'cat' => 'laptops'],
            ['name' => 'Workstation & Desktops', 'slug' => 'workstation-desktops', 'description' => 'High-performance workstations for creators and developers', 'image' => 'subcategories/mc-sub-laptops.jpg', 'cat' => 'laptops'],
            ['name' => 'Backpacks & Luggage', 'slug' => 'backpacks-luggage', 'description' => 'Durable travel backpacks, waterproof laptop bags, and luggage', 'image' => 'subcategories/mc-sub-bags.jpg', 'cat' => 'fashion'],
            ['name' => 'Men T-Shirts & Tops', 'slug' => 'men-tshirts-tops', 'description' => 'Premium breathable cotton t-shirts, casual polos, and tees', 'image' => 'subcategories/mc-sub-tees.jpg', 'cat' => 'men-clothes'],
            ['name' => 'Men Jackets & Outerwear', 'slug' => 'men-jackets-outerwear', 'description' => 'Windproof winter jackets, thermal parkas, and outdoor coats', 'image' => 'subcategories/mc-sub-jackets.jpg', 'cat' => 'men-clothes'],
            ['name' => 'Fine Rings & Diamonds', 'slug' => 'fine-rings-diamonds', 'description' => 'Solid 18K gold diamond rings, micropave wedding bands', 'image' => 'subcategories/mc-sub-rings.jpg', 'cat' => 'jewelry'],
            ['name' => 'Gaming Gear & Peripherals', 'slug' => 'gaming-gear-peripherals', 'description' => 'Mechanical keyboards, ergonomic gaming mice, and pro headsets', 'image' => 'subcategories/mc-sub-gaming.jpg', 'cat' => 'gaming'],
        ];
        $subIds = [];
        foreach ($subDefs as $s) {
            $id = (string) Str::ulid();
            $subIds[$s['slug']] = $id;
            DB::table('subcategories')->insert([
                'id' => $id,
                'tenant_id' => $mercatoId,
                'name' => $s['name'],
                'slug' => $s['slug'],
                'description' => $s['description'],
                'image' => $s['image'],
                'category_id' => $catIds[$s['cat']],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $brandDefs = [
            ['name' => 'Apple', 'slug' => 'apple', 'image' => 'brands/mc-brand-apple.svg'],
            ['name' => 'Samsung', 'slug' => 'samsung', 'image' => 'brands/mc-brand-samsung.svg'],
            ['name' => 'Sony', 'slug' => 'sony', 'image' => 'brands/mc-brand-sony.svg'],
            ['name' => 'Nike', 'slug' => 'nike', 'image' => 'brands/mc-brand-nike.svg'],
            ['name' => 'Western Digital', 'slug' => 'western-digital', 'image' => 'brands/mc-brand-wd.svg'],
            ['name' => 'Dell', 'slug' => 'dell', 'image' => 'brands/mc-brand-dell.svg'],
            ['name' => 'Tiffany & Co.', 'slug' => 'tiffany-co', 'image' => 'brands/mc-brand-tiffany.svg'],
            ['name' => 'Razer', 'slug' => 'razer', 'image' => 'brands/mc-brand-razer.svg'],
        ];
        $brandIds = [];
        foreach ($brandDefs as $b) {
            $id = (string) Str::ulid();
            $brandIds[$b['slug']] = $id;
            DB::table('brands')->insert([
                'id' => $id,
                'tenant_id' => $mercatoId,
                'name' => $b['name'],
                'slug' => $b['slug'],
                'image' => $b['image'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // 6. Products + Variants (Tenant 1: Mercato)
        $catalog = [
            [
                'title' => 'Apple MacBook Air 13.6-Inch M2 Chip 256GB SSD',
                'slug' => 'apple-macbook-air-13-6-inch-m2-chip',
                'description' => 'The redesigned MacBook Air is more portable than ever and weighs just 2.7 pounds. Supercharged by the M2 chip with up to 18 hours of battery life and a Liquid Retina display.',
                'quantity' => 45, 'sold' => 28, 'price' => 1199, 'price_after_discount' => 1099,
                'colors' => ['Midnight', 'Space Gray', 'Silver', 'Starlight'],
                'image_cover' => 'products/mc-macbook-air-m2.jpg', 'images' => ['products/mc-macbook-air-m2.jpg'],
                'cat' => 'laptops', 'sub' => 'ultrabooks-macbooks', 'brand' => 'apple',
                'ratings_average' => 5.0, 'ratings_quantity' => 1,
                'variants' => [
                    ['sku' => 'MBA-M2-MID-256', 'color' => 'Midnight', 'storage' => '256GB', 'price' => 1099, 'quantity' => 20],
                    ['sku' => 'MBA-M2-MID-512', 'color' => 'Midnight', 'storage' => '512GB', 'price' => 1299, 'quantity' => 15],
                    ['sku' => 'MBA-M2-SLV-512', 'color' => 'Silver', 'storage' => '512GB', 'price' => 1299, 'quantity' => 10],
                ],
            ],
            [
                'title' => 'Apple iPhone 15 Pro Max 256GB Natural Titanium',
                'slug' => 'apple-iphone-15-pro-max-256gb',
                'description' => 'Forged in aerospace-grade titanium with A17 Pro chip, 48MP Main camera with 5x optical zoom, and customizable Action Button.',
                'quantity' => 50, 'sold' => 62, 'price' => 1199, 'price_after_discount' => 1149,
                'colors' => ['Natural Titanium', 'Blue Titanium', 'White Titanium', 'Black Titanium'],
                'image_cover' => 'products/mc-iphone-15-pro-max.jpg', 'images' => ['products/mc-iphone-15-pro-max.jpg'],
                'cat' => 'mobiles', 'sub' => 'smartphones', 'brand' => 'apple',
                'ratings_average' => 5.0, 'ratings_quantity' => 1,
                'variants' => [
                    ['sku' => 'IP15PM-NAT-256', 'color' => 'Natural Titanium', 'storage' => '256GB', 'price' => 1149, 'quantity' => 25],
                    ['sku' => 'IP15PM-NAT-512', 'color' => 'Natural Titanium', 'storage' => '512GB', 'price' => 1349, 'quantity' => 15],
                    ['sku' => 'IP15PM-BLK-1TB', 'color' => 'Black Titanium', 'storage' => '1TB', 'price' => 1549, 'quantity' => 10],
                ],
            ],
            [
                'title' => 'Samsung Galaxy S24 Ultra 5G AI Smartphone 512GB',
                'slug' => 'samsung-galaxy-s24-ultra-5g-ai',
                'description' => 'Unleash creativity with Galaxy AI, 200MP Quad Telephoto camera system, built-in S Pen, and Snapdragon 8 Gen 3.',
                'quantity' => 35, 'sold' => 41, 'price' => 1299, 'price_after_discount' => 1199,
                'colors' => ['Titanium Black', 'Titanium Gray', 'Titanium Violet'],
                'image_cover' => 'products/mc-galaxy-s24-ultra.jpg', 'images' => ['products/mc-galaxy-s24-ultra.jpg'],
                'cat' => 'mobiles', 'sub' => 'smartphones', 'brand' => 'samsung',
                'ratings_average' => 4.8, 'ratings_quantity' => 1,
                'variants' => [
                    ['sku' => 'S24U-BLK-256', 'color' => 'Titanium Black', 'storage' => '256GB', 'price' => 1099, 'quantity' => 15],
                    ['sku' => 'S24U-GRY-512', 'color' => 'Titanium Gray', 'storage' => '512GB', 'price' => 1199, 'quantity' => 20],
                ],
            ],
            [
                'title' => 'Sony WH-1000XM5 Wireless Noise-Cancelling Headphones',
                'slug' => 'sony-wh-1000xm5-wireless-noise-cancelling',
                'description' => 'Two processors and eight microphones deliver industry-leading active noise cancellation with 30-hour battery life.',
                'quantity' => 80, 'sold' => 55, 'price' => 399, 'price_after_discount' => 349,
                'colors' => ['Black', 'Silver', 'Midnight Blue'],
                'image_cover' => 'products/mc-sony-wh1000xm5.jpg', 'images' => ['products/mc-sony-wh1000xm5.jpg'],
                'cat' => 'electronics', 'sub' => 'audio-headphones', 'brand' => 'sony',
                'ratings_average' => 4.9, 'ratings_quantity' => 0,
            ],
            [
                'title' => 'WD 2TB Elements Portable High-Speed USB 3.0 Drive',
                'slug' => 'wd-2tb-elements-portable-usb-3-0',
                'description' => 'Universal USB 3.0 high-capacity portable storage engineered for shock tolerance and long-term reliability.',
                'quantity' => 110, 'sold' => 76, 'price' => 89, 'price_after_discount' => 79,
                'colors' => ['Matte Black'],
                'image_cover' => 'products/mc-wd-2tb-drive.jpg', 'images' => ['products/mc-wd-2tb-drive.jpg'],
                'cat' => 'electronics', 'sub' => 'storage-drives', 'brand' => 'western-digital',
                'ratings_average' => 4.7, 'ratings_quantity' => 0,
                'variants' => [
                    ['sku' => 'WD-ELM-1TB', 'color' => 'Matte Black', 'storage' => '1TB', 'price' => 59, 'quantity' => 50],
                    ['sku' => 'WD-ELM-2TB', 'color' => 'Matte Black', 'storage' => '2TB', 'price' => 79, 'quantity' => 40],
                    ['sku' => 'WD-ELM-4TB', 'color' => 'Matte Black', 'storage' => '4TB', 'price' => 129, 'quantity' => 20],
                ],
            ],
            [
                'title' => 'Nike Elite Pro All-Weather Travel & Laptop Backpack',
                'slug' => 'nike-elite-pro-all-weather-backpack',
                'description' => 'Water-resistant coating with breathable shoulder straps and dedicated 16-inch padded laptop compartment.',
                'quantity' => 65, 'sold' => 39, 'price' => 85, 'price_after_discount' => 72,
                'colors' => ['Navy Blue', 'Stealth Black', 'Olive Drab'],
                'image_cover' => 'products/mc-nike-backpack.jpg', 'images' => ['products/mc-nike-backpack.jpg'],
                'cat' => 'fashion', 'sub' => 'backpacks-luggage', 'brand' => 'nike',
                'ratings_average' => 4.6, 'ratings_quantity' => 0,
            ],
            [
                'title' => 'Nike Dri-FIT Slim Premium Cotton Athletic T-Shirt',
                'slug' => 'nike-dri-fit-slim-premium-cotton-tshirt',
                'description' => 'Soft combed cotton blend engineered with moisture-wicking Dri-FIT technology for everyday comfort.',
                'quantity' => 140, 'sold' => 95, 'price' => 35, 'price_after_discount' => 28,
                'colors' => ['Black', 'White', 'Heather Gray'],
                'image_cover' => 'products/mc-nike-tshirt.jpg', 'images' => ['products/mc-nike-tshirt.jpg'],
                'cat' => 'men-clothes', 'sub' => 'men-tshirts-tops', 'brand' => 'nike',
                'ratings_average' => 4.5, 'ratings_quantity' => 0,
                'variants' => [
                    ['sku' => 'NK-TEE-BLK-M', 'color' => 'Black', 'size' => 'M', 'price' => 28, 'quantity' => 40],
                    ['sku' => 'NK-TEE-BLK-L', 'color' => 'Black', 'size' => 'L', 'price' => 28, 'quantity' => 50],
                    ['sku' => 'NK-TEE-WHT-L', 'color' => 'White', 'size' => 'L', 'price' => 28, 'quantity' => 30],
                    ['sku' => 'NK-TEE-GRY-XL', 'color' => 'Heather Gray', 'size' => 'XL', 'price' => 30, 'quantity' => 20],
                ],
            ],
            [
                'title' => 'Nike Storm-FIT All-Weather Windproof Puffer Jacket',
                'slug' => 'nike-storm-fit-windproof-puffer-jacket',
                'description' => 'Heavyweight Storm-FIT windproof and water-resistant shell with detachable hood and thermal fleece pockets.',
                'quantity' => 4, 'sold' => 29, 'price' => 165, 'price_after_discount' => 139,
                'colors' => ['Army Green', 'Midnight Navy', 'Black'],
                'image_cover' => 'products/mc-nike-puffer-jacket.jpg', 'images' => ['products/mc-nike-puffer-jacket.jpg'],
                'cat' => 'men-clothes', 'sub' => 'men-jackets-outerwear', 'brand' => 'nike',
                'ratings_average' => 4.8, 'ratings_quantity' => 0,
                'variants' => [
                    ['sku' => 'NK-JKT-GRN-M', 'color' => 'Army Green', 'size' => 'M', 'price' => 139, 'quantity' => 2],
                    ['sku' => 'NK-JKT-BLK-L', 'color' => 'Black', 'size' => 'L', 'price' => 139, 'quantity' => 2],
                ],
            ],
            [
                'title' => 'Tiffany 18K Solid Gold Petite Micropave Diamond Ring',
                'slug' => 'tiffany-18k-solid-gold-micropave-diamond-ring',
                'description' => 'Handcrafted in certified 18-karat solid yellow gold with delicate micropave conflict-free natural diamonds.',
                'quantity' => 3, 'sold' => 14, 'price' => 1850, 'price_after_discount' => 1690,
                'colors' => ['Yellow Gold', 'Rose Gold', 'Platinum White'],
                'image_cover' => 'products/mc-tiffany-diamond-ring.jpg', 'images' => ['products/mc-tiffany-diamond-ring.jpg'],
                'cat' => 'jewelry', 'sub' => 'fine-rings-diamonds', 'brand' => 'tiffany-co',
                'ratings_average' => 4.9, 'ratings_quantity' => 0,
            ],
            [
                'title' => 'Razer BlackWidow V4 Pro Mechanical RGB Gaming Keyboard',
                'slug' => 'razer-blackwidow-v4-pro-keyboard',
                'description' => 'Full battlestation keyboard with Razer Green mechanical switches, magnetic plush wrist rest, and Chroma RGB.',
                'quantity' => 55, 'sold' => 38, 'price' => 229, 'price_after_discount' => 199,
                'colors' => ['Classic Black'],
                'image_cover' => 'products/mc-razer-keyboard.jpg', 'images' => ['products/mc-razer-keyboard.jpg'],
                'cat' => 'gaming', 'sub' => 'gaming-gear-peripherals', 'brand' => 'razer',
                'ratings_average' => 4.7, 'ratings_quantity' => 0,
            ],
        ];

        $seededProducts = [];
        foreach ($catalog as $p) {
            $pid = (string) Str::ulid();
            DB::table('products')->insert([
                'id' => $pid,
                'tenant_id' => $mercatoId,
                'title' => $p['title'],
                'slug' => $p['slug'],
                'description' => $p['description'],
                'quantity' => $p['quantity'],
                'sold' => $p['sold'],
                'price' => $p['price'],
                'price_after_discount' => $p['price_after_discount'],
                'colors' => json_encode($p['colors']),
                'image_cover' => $p['image_cover'],
                'images' => json_encode($p['images']),
                'category_id' => $catIds[$p['cat']] ?? null,
                'sub_category_id' => $subIds[$p['sub']] ?? null,
                'brand_id' => $brandIds[$p['brand']] ?? null,
                'ratings_average' => $p['ratings_average'],
                'ratings_quantity' => $p['ratings_quantity'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if (! empty($p['variants'])) {
                foreach ($p['variants'] as $v) {
                    DB::table('product_variants')->insert([
                        'id' => (string) Str::ulid(),
                        'tenant_id' => $mercatoId,
                        'product_id' => $pid,
                        'sku' => $v['sku'],
                        'color' => $v['color'] ?? null,
                        'size' => $v['size'] ?? null,
                        'storage' => $v['storage'] ?? null,
                        'price' => $v['price'] ?? null,
                        'quantity' => $v['quantity'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            $seededProducts[] = ['id' => $pid, 'title' => $p['title'], 'image_cover' => $p['image_cover']];
        }

        // 7. Isolated Catalog for Tenant 2 (NovaTech Studio)
        $ntCatId = (string) Str::ulid();
        $ntBrandId = (string) Str::ulid();
        DB::table('categories')->insert([
            'id' => $ntCatId,
            'tenant_id' => $novaTechId,
            'name' => 'Studio Docks & Audio',
            'slug' => 'studio-docks',
            'image' => 'categories/mc-cat-electronics.jpg',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('brands')->insert([
            'id' => $ntBrandId,
            'tenant_id' => $novaTechId,
            'name' => 'NovaTech Labs',
            'slug' => 'novatech-labs',
            'image' => 'brands/mc-brand-apple.svg',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('products')->insert([
            'id' => (string) Str::ulid(),
            'tenant_id' => $novaTechId,
            'title' => 'NovaTech Quantum Thunderbolt 5 Dock',
            'slug' => 'novatech-quantum-thunderbolt-5-dock',
            'description' => 'Exclusive isolated Tenant 2 hardware product — 140W PD, dual 8K output, 10GbE.',
            'quantity' => 25,
            'sold' => 5,
            'price' => 349,
            'price_after_discount' => 299,
            'colors' => json_encode(['Anodized Slate']),
            'image_cover' => 'products/mc-wd-2tb-drive.jpg',
            'images' => json_encode(['products/mc-wd-2tb-drive.jpg']),
            'category_id' => $ntCatId,
            'brand_id' => $ntBrandId,
            'ratings_average' => 4.9,
            'ratings_quantity' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('coupons')->insert([
            'id' => (string) Str::ulid(),
            'tenant_id' => $novaTechId,
            'name' => 'NOVA15',
            'expire' => $now->copy()->addDays(90),
            'discount' => 15,
            'discount_type' => 'percentage',
            'max_uses' => 100,
            'used_count' => 0,
            'per_user_limit' => 2,
            'min_order_amount' => 50,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 8. Historical Orders (Tenant 1, including a B2B Org Order)
        $order1Id = (string) Str::ulid();
        $order2Id = (string) Str::ulid();
        DB::table('orders')->insert([
            [
                'id' => $order1Id,
                'tenant_id' => $mercatoId,
                'order_number' => 'MC-2026-1001',
                'user_id' => $customerId,
                'organization_id' => $acmeOrgId,
                'po_number' => 'PO-ACME-2026-001',
                'approval_status' => 'approved',
                'approved_by_id' => $adminId,
                'approved_at' => $now->copy()->subDays(10),
                'customer_name' => 'Ahmed Saad',
                'customer_email' => 'ahmed@mercato.io',
                'shipping_details' => '14 Nile Corniche, Zamalek',
                'shipping_phone' => '01012345678',
                'shipping_city' => 'Cairo',
                'shipping_postal_code' => '11211',
                'tax_price' => 0,
                'shipping_price' => 0,
                'discount_amount' => 0,
                'total_order_price' => 1099,
                'total_order_cents' => 109900,
                'currency' => 'USD',
                'payment_method_type' => 'card',
                'status' => 'delivered',
                'is_paid' => true,
                'paid_at' => $now->copy()->subDays(10),
                'is_delivered' => true,
                'delivered_at' => $now->copy()->subDays(7),
                'carrier' => 'DHL Express',
                'tracking_number' => 'DHL-88492011',
                'created_at' => $now->copy()->subDays(10),
                'updated_at' => $now->copy()->subDays(7),
            ],
            [
                'id' => $order2Id,
                'tenant_id' => $mercatoId,
                'order_number' => 'MC-2026-1002',
                'user_id' => $customerId,
                'organization_id' => null,
                'po_number' => null,
                'approval_status' => 'not_required',
                'approved_by_id' => null,
                'approved_at' => null,
                'customer_name' => 'Ahmed Saad',
                'customer_email' => 'ahmed@mercato.io',
                'shipping_details' => '14 Nile Corniche, Zamalek',
                'shipping_phone' => '01012345678',
                'shipping_city' => 'Cairo',
                'shipping_postal_code' => '11211',
                'tax_price' => 0,
                'shipping_price' => 0,
                'discount_amount' => 35,
                'total_order_price' => 314,
                'total_order_cents' => 31400,
                'currency' => 'USD',
                'payment_method_type' => 'cash',
                'status' => 'shipped',
                'is_paid' => false,
                'paid_at' => null,
                'is_delivered' => false,
                'delivered_at' => null,
                'carrier' => 'Aramex',
                'tracking_number' => 'ARX-55019283',
                'created_at' => $now->copy()->subDays(3),
                'updated_at' => $now->copy()->subDays(2),
            ],
        ]);

        DB::table('order_items')->insert([
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'order_id' => $order1Id,
                'product_id' => $seededProducts[0]['id'],
                'product_title' => $seededProducts[0]['title'],
                'product_image' => $seededProducts[0]['image_cover'],
                'quantity' => 1,
                'color' => 'Midnight',
                'storage' => '256GB',
                'price' => 1099,
                'created_at' => $now->copy()->subDays(10),
                'updated_at' => $now->copy()->subDays(10),
            ],
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'order_id' => $order2Id,
                'product_id' => $seededProducts[3]['id'],
                'product_title' => $seededProducts[3]['title'],
                'product_image' => $seededProducts[3]['image_cover'],
                'quantity' => 1,
                'color' => 'Black',
                'storage' => null,
                'price' => 349,
                'created_at' => $now->copy()->subDays(3),
                'updated_at' => $now->copy()->subDays(3),
            ],
        ]);

        // 9. Sample Reviews, Coupons, Notifications & Audit Log (Tenant 1)
        DB::table('reviews')->insert([
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'title' => 'Outstanding performance and editorial build quality!',
                'ratings' => 5.0,
                'is_verified_purchase' => true,
                'user_id' => $customerId,
                'product_id' => $seededProducts[0]['id'],
                'created_at' => $now->copy()->subDays(6),
                'updated_at' => $now->copy()->subDays(6),
            ],
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'title' => 'Very fast shipping, authentic hardware and great price.',
                'ratings' => 5.0,
                'is_verified_purchase' => false,
                'user_id' => $adminId,
                'product_id' => $seededProducts[1]['id'],
                'created_at' => $now->copy()->subDays(4),
                'updated_at' => $now->copy()->subDays(4),
            ],
        ]);

        DB::table('coupons')->insert([
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'name' => 'DISCOUNT10',
                'expire' => $now->copy()->addDays(60),
                'discount' => 10,
                'discount_type' => 'percentage',
                'max_uses' => 500,
                'used_count' => 0,
                'per_user_limit' => 5,
                'min_order_amount' => 20,
                'max_discount_amount' => null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'name' => 'WELCOME20',
                'expire' => $now->copy()->addDays(90),
                'discount' => 20,
                'discount_type' => 'percentage',
                'max_uses' => 200,
                'used_count' => 0,
                'per_user_limit' => 2,
                'min_order_amount' => 50,
                'max_discount_amount' => 200,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'name' => 'FLAT25',
                'expire' => $now->copy()->addDays(120),
                'discount' => 25,
                'discount_type' => 'fixed',
                'max_uses' => 100,
                'used_count' => 0,
                'per_user_limit' => 1,
                'min_order_amount' => 100,
                'max_discount_amount' => null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        DB::table('notifications')->insert([
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'user_id' => $customerId,
                'type' => 'order_delivered',
                'title' => 'Order Delivered',
                'message' => 'Your order MC-2026-1001 has been delivered via DHL Express.',
                'link' => "/orders/{$order1Id}",
                'is_read' => false,
                'created_at' => $now->copy()->subDays(1),
            ],
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'user_id' => $adminId,
                'type' => 'low_stock',
                'title' => 'Low Stock Alert',
                'message' => '2 products are running low on stock (<= 5 units).',
                'link' => '/dashboard/products',
                'is_read' => false,
                'created_at' => $now->copy()->subHours(2),
            ],
        ]);

        DB::table('audit_logs')->insert([
            [
                'id' => (string) Str::ulid(),
                'tenant_id' => $mercatoId,
                'actor_id' => $adminId,
                'actor_email' => 'admin@mercato.io',
                'action' => 'tenant.seeded',
                'entity_type' => 'tenant',
                'entity_id' => $mercatoId,
                'metadata' => json_encode(['plan' => 'pro', 'isolationTier' => 'pool']),
                'created_at' => $now,
            ],
        ]);
    }
}
