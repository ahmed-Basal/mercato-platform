import { serverGet } from "@/shared/api/server";
import { BrandItem, ProductItem } from "@/entities/types";
import { HomeView } from "@/features/catalog/HomeView";

export const dynamic = "force-dynamic";

export default async function HomePage() {
  const [productsRes, brandsRes] = await Promise.all([
    serverGet<{ data: ProductItem[]; paginationResult: { total: number; numberOfPages: number } }>(
      "products?limit=12&page=1"
    ),
    serverGet<{ data: BrandItem[] }>("brands"),
  ]);

  return (
    <HomeView
      initialProducts={productsRes?.data ?? []}
      initialTotal={productsRes?.paginationResult?.total ?? 0}
      initialBrands={brandsRes?.data ?? []}
    />
  );
}
