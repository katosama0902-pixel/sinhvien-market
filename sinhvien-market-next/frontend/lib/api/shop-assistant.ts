import { apiRequest } from "./client";
import { USE_MOCK } from "@/lib/config";

/** Seller's public trust signals only: the API never sends address, building, room, phone or email. */
export interface ShopAssistantSeller {
  id: number;
  name: string;
  verified: boolean;
  rating: number;
  ratingCount: number;
  soldCount: number;
  memberSince: string | null;
}

export interface ShopAssistantItem {
  id: number;
  title: string;
  price: number | null;
  condition: "new" | "like_new" | "used" | "worn";
  categoryName: string;
  imageUrl: string | null;
  url: string;
  /** "Giá tương tự" / "Nhỉnh hơn ~N%" on comparison items, null on main picks. */
  label: string | null;
  deltaPercent: number | null;
  seller: ShopAssistantSeller;
}

export interface ShopAssistantAnswer {
  reply: string;
  query: string;
  budget: { amount: number; mode: "max" | "around" } | null;
  /** "semantic" = Gemini embedding + BM25, "keyword_fallback" = BM25 only. */
  mode: "semantic" | "keyword_fallback" | null;
  picks: ShopAssistantItem[];
  similar: ShopAssistantItem[];
}

export async function askShopAssistant(message: string): Promise<ShopAssistantAnswer> {
  if (USE_MOCK) {
    return {
      reply: "Chế độ demo offline: trợ lý tìm đồ cần backend PHP để tra sản phẩm thật.",
      query: message,
      budget: null,
      mode: null,
      picks: [],
      similar: [],
    };
  }
  return apiRequest<ShopAssistantAnswer>("/assistant/shop", { method: "POST", body: { message } });
}
