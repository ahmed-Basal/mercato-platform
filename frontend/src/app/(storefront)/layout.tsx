import { StoreNavbar } from "@/features/layout/StoreNavbar";
import { StoreFooter } from "@/features/layout/StoreFooter";

export default function StorefrontLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  return (
    <div className="min-h-screen flex flex-col bg-canvas text-ink">
      <StoreNavbar />
      <div className="flex-1">{children}</div>
      <StoreFooter />
    </div>
  );
}
