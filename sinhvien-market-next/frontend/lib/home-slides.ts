import type { MarketplaceBanner } from "@/lib/api/marketplace";
import type { FeaturedEvent } from "@/lib/api/residence-finance";
import { eventCountdown, formatEventTime } from "@/lib/event-time";

/** One slide of the home page slider: a special event or an admin banner. */
export interface HomeSlide {
  key: string;
  kind: "event" | "banner";
  title: string;
  imageUrl: string | null;
  href: string;
  badge: string;
  /** Events only: "18:00 ngày 23/12 · Sân khấu trung tâm KTX". */
  subtitle: string | null;
  cta: string;
}

/**
 * Banner links saved before validation existed are re-checked at render time: only http(s)
 * and internal paths are followed; anything else (javascript:, data:, //host) falls back.
 */
export function safeBannerHref(link: string | null | undefined): string {
  const value = (link ?? "").trim();
  if (value.startsWith("/") && !value.startsWith("//") && !value.includes("\\")) return value;
  return /^https?:\/\/[^\s/]+/i.test(value) ? value : "/products";
}

/**
 * Special events that have a banner image come first (they are time-limited promotions),
 * then the admin banners in their own order. Events without an image stay in the top strip only.
 * The clock is read only when there is an event to count down to: Next.js prerenders the home
 * page with no events, and must not see `new Date()` there.
 */
export function buildHomeSlides(
  events: FeaturedEvent[],
  banners: MarketplaceBanner[],
  now?: Date,
): HomeSlide[] {
  const eventSlides: HomeSlide[] = events
    .filter((event) => Boolean(event.bannerUrl))
    .map((event) => {
      const countdown = eventCountdown(event.eventAt, now ?? new Date());
      const subtitle = [formatEventTime(event.eventAt), event.location].filter(Boolean).join(" · ");
      return {
        key: `event-${event.id}`,
        kind: "event",
        title: event.title,
        imageUrl: event.bannerUrl,
        href: `/residence/announcements#event-${event.id}`,
        badge: countdown ? `Sự kiện đặc biệt · ${countdown}` : "Sự kiện đặc biệt",
        subtitle: subtitle || null,
        cta: "Xem sự kiện",
      };
    });
  const bannerSlides: HomeSlide[] = banners.map((banner) => ({
    key: `banner-${banner.id}`,
    kind: "banner",
    title: banner.title,
    imageUrl: banner.imageUrl ?? null,
    href: safeBannerHref(banner.link),
    badge: "Nổi bật trên SinhVienMarket",
    subtitle: null,
    cta: "Khám phá ngay",
  }));
  return [...eventSlides, ...bannerSlides];
}
