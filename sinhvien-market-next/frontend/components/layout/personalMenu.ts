import {
  Bell,
  Bookmark,
  ClipboardList,
  Coins,
  Gift,
  Grid,
  Heart,
  Home,
  type LucideIcon,
  MessageCircle,
  PlusCircle,
  Receipt,
  ShoppingBag,
  UserCheck,
  Wrench,
} from "lucide-react";
import type { AuthUser } from "@/lib/api/types";

/**
 * The student's personal menu, grouped by what the student is doing. The header
 * dropdown, the mobile menu and the profile sidebar all render this one list, so
 * the three never drift apart again.
 */
export interface PersonalMenuItem {
  href: string;
  label: string;
  icon: LucideIcon;
}

export interface PersonalMenuGroup {
  id: "account" | "trade" | "dorm" | "explore";
  title: string;
  items: PersonalMenuItem[];
}

export function personalMenuGroups(user: AuthUser): PersonalMenuGroup[] {
  const roles = user.roles ?? [];
  const dorm: PersonalMenuItem[] = [
    { href: "/residence", label: "Hồ sơ lưu trú", icon: Home },
  ];
  if (roles.includes("dorm_manager")) {
    dorm.push({ href: "/admin/residence", label: "Xét duyệt KTX", icon: ClipboardList });
  }
  if (roles.includes("service_staff")) {
    dorm.push({ href: "/residence/services", label: "Xử lý yêu cầu KTX", icon: Wrench });
  }
  return [
    {
      id: "account",
      title: "Tài khoản",
      items: [
        { href: "/profile", label: "Hồ sơ cá nhân", icon: UserCheck },
        { href: "/dashboard", label: "Bảng điều khiển", icon: Grid },
        { href: "/notifications", label: "Thông báo", icon: Bell },
        { href: "/rewards", label: "Xu & điểm thưởng", icon: Coins },
      ],
    },
    {
      id: "trade",
      title: "Mua bán",
      items: [
        { href: "/my-listings", label: "Tin đăng của tôi", icon: ShoppingBag },
        { href: "/products/create", label: "Đăng bán", icon: PlusCircle },
        { href: "/transactions", label: "Đơn hàng & giao dịch", icon: Receipt },
        { href: "/requests", label: "Nhu cầu đã lưu", icon: Bookmark },
        { href: "/wishlist", label: "Yêu thích", icon: Heart },
        { href: "/chat", label: "Tin nhắn", icon: MessageCircle },
      ],
    },
    { id: "dorm", title: "Ký túc xá", items: dorm },
    {
      id: "explore",
      title: "Khám phá",
      items: [
        { href: "/products", label: "Khám phá sản phẩm", icon: ShoppingBag },
        { href: "/#giveaway", label: "Sự kiện Giveaway", icon: Gift },
      ],
    },
  ];
}
