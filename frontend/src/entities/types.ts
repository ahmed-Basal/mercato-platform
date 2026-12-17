export interface PublicStore {
  id: string;
  name: string;
  slug: string;
  tagline?: string | null;
  description?: string | null;
  logoUrl?: string | null;
  primaryColor: string;
  currency: string;
  isolationTier: "pool" | "bridge" | "silo";
  status: string;
  planCode: string;
  planName: string;
  productsCount: number;
  storefrontPath: string;
}

export interface PlanInfo {
  id: string;
  code: string;
  name: string;
  description: string;
  priceMonthlyCents: number;
  priceYearlyCents: number;
  quotas: {
    maxProducts: number;
    maxStaff: number;
    maxOrganizations: number;
    maxOrdersPerMonth: number;
    rateLimitRps: number;
  };
  entitlements: {
    customDomainEnabled: boolean;
    b2bEnabled: boolean;
    analyticsEnabled: boolean;
  };
  features: string[];
}

export interface BillingSummary {
  tenant: {
    id: string;
    name: string;
    slug: string;
    tagline?: string | null;
    primaryColor: string;
    currency: string;
    isolationTier: string;
    status: string;
    rlsEnforced: boolean;
  };
  plan: PlanInfo;
  subscription: {
    id: string;
    status: string;
    billingInterval: string;
    currentPeriodStart?: string | null;
    currentPeriodEnd?: string | null;
    cancelAtPeriodEnd: boolean;
    gracePeriodEndsAt?: string | null;
  } | null;
  usage: {
    products: number;
    staff: number;
    organizations: number;
    ordersThisMonth: number;
  };
  stripeConfigured: boolean;
  availablePlans: PlanInfo[];
}

export interface AuthUser {
  id: string;
  name: string;
  email: string;
  phone?: string | null;
  profileImg?: string | null;
  role: "user" | "manager" | "admin";
  tenantRole?: "owner" | "admin" | "manager" | "staff" | "customer" | null;
  active: boolean;
  isEmailVerified: boolean;
  addresses?: AddressItem[];
  createdAt?: string;
}

export interface AddressItem {
  id: string;
  alias?: string | null;
  details?: string | null;
  phone?: string | null;
  city?: string | null;
  postalCode?: string | null;
  isDefault: boolean;
}

export interface ApiKeyItem {
  id: string;
  name: string;
  keyPrefix: string;
  isActive: boolean;
  expiresAt?: string | null;
  lastUsedAt?: string | null;
  createdAt?: string;
  permissions: { route: string; methods: string[] }[];
  rawKey?: string;
}

export interface CategoryItem {
  id: string;
  name: string;
  slug?: string | null;
  image?: string | null;
  productsCount?: number;
  subcategories?: SubCategoryItem[];
}

export interface SubCategoryItem {
  id: string;
  name: string;
  slug?: string | null;
  description?: string | null;
  image?: string | null;
  categoryId: string;
  categoryName?: string | null;
}

export interface BrandItem {
  id: string;
  name: string;
  slug?: string | null;
  image?: string | null;
  productsCount?: number;
}

export interface ProductVariant {
  id: string;
  sku: string;
  color?: string | null;
  size?: string | null;
  storage?: string | null;
  price?: number | null;
  quantity: number;
  image?: string | null;
}

export interface ReviewItem {
  id: string;
  title?: string | null;
  ratings: number;
  isVerifiedPurchase: boolean;
  productId: string;
  productTitle?: string;
  user: { id: string; name: string; email?: string };
  createdAt: string;
}

export interface ProductItem {
  id: string;
  tenantId: string;
  title: string;
  slug: string;
  description: string;
  quantity: number;
  sold: number;
  price: number;
  priceAfterDiscount?: number | null;
  colors: string[];
  imageCover: string;
  images: string[];
  ratingsAverage: number;
  ratingsQuantity: number;
  categoryId?: string | null;
  category?: { id: string; name: string; slug?: string | null } | null;
  subCategoryId?: string | null;
  subCategory?: { id: string; name: string; slug?: string | null } | null;
  brandId?: string | null;
  brand?: { id: string; name: string; slug?: string | null; image?: string | null } | null;
  variants: ProductVariant[];
  reviews?: ReviewItem[];
  createdAt?: string;
}

export interface CartItem {
  id: string;
  productId: string;
  variantId?: string | null;
  title: string;
  imageCover: string;
  stock: number;
  quantity: number;
  color?: string | null;
  size?: string | null;
  storage?: string | null;
  price: number;
}

export interface CartState {
  id: string | null;
  userId?: string;
  couponId?: string | null;
  totalCartPrice: number;
  totalPriceAfterDiscount?: number | null;
  numOfCartItems: number;
  cartItems: CartItem[];
}

export interface CouponItem {
  id: string;
  name: string;
  expire: string;
  discount: number;
  discountType: "percentage" | "fixed";
  maxUses?: number | null;
  usedCount: number;
  perUserLimit?: number | null;
  minOrderAmount?: number | null;
  maxDiscountAmount?: number | null;
  isActive: boolean;
}

export interface OrderItem {
  id: string;
  productId?: string | null;
  productTitle: string;
  productImage?: string | null;
  quantity: number;
  color?: string | null;
  size?: string | null;
  storage?: string | null;
  price: number;
}

export interface OrderRecord {
  id: string;
  orderNumber: string;
  userId?: string | null;
  organizationId?: string | null;
  poNumber?: string | null;
  approvalStatus: "not_required" | "pending_approval" | "approved" | "rejected";
  customerName?: string | null;
  customerEmail?: string | null;
  shippingAddress: {
    details?: string | null;
    phone?: string | null;
    city?: string | null;
    postalCode?: string | null;
  };
  taxPrice: number;
  shippingPrice: number;
  discountAmount: number;
  totalOrderPrice: number;
  totalOrderCents: number;
  currency: string;
  paymentMethodType: "card" | "cash" | "invoice";
  status: string;
  carrier?: string | null;
  trackingNumber?: string | null;
  isPaid: boolean;
  paidAt?: string | null;
  isDelivered: boolean;
  deliveredAt?: string | null;
  createdAt: string;
  orderItems: OrderItem[];
}

export interface OrganizationMember {
  id: string;
  userId: string;
  name: string;
  email: string;
  role: "org_owner" | "approver" | "buyer";
  spendingLimitCents?: number | null;
}

export interface OrganizationRecord {
  id: string;
  name: string;
  slug: string;
  taxId?: string | null;
  billingEmail?: string | null;
  monthlyBudgetCents: number;
  spentThisMonthCents: number;
  approvalThresholdCents: number;
  isActive: boolean;
  members: OrganizationMember[];
  orders: {
    id: string;
    orderNumber: string;
    poNumber?: string | null;
    customerName?: string | null;
    customerEmail?: string | null;
    approvalStatus: string;
    status: string;
    totalOrderPrice: number;
    totalOrderCents: number;
    createdAt: string;
  }[];
}

export interface NotificationItem {
  id: string;
  type: string;
  title: string;
  message: string;
  link?: string | null;
  isRead: boolean;
  createdAt: string;
}

export interface AuditLogItem {
  id: string;
  actorId?: string | null;
  actorEmail?: string | null;
  action: string;
  entityType: string;
  entityId?: string | null;
  metadata?: Record<string, unknown> | null;
  createdAt: string;
}

export interface DashboardAnalytics {
  kpis: {
    totalRevenue: number;
    totalOrders: number;
    totalProducts: number;
    totalCustomers: number;
    totalOrganizations: number;
    pendingB2bApprovals: number;
    lowStockCount: number;
  };
  ordersByStatus: { status: string; count: number }[];
  topProducts: { id: string; title: string; sold: number; price: number; quantity: number }[];
  lowStockProducts: { id: string; title: string; quantity: number }[];
  recentOrders: {
    id: string;
    orderNumber: string;
    customerName?: string | null;
    totalOrderPrice: number;
    status: string;
    approvalStatus: string;
    isPaid: boolean;
    createdAt: string;
  }[];
}
