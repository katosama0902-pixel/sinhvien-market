import { describe, expect, it } from "vitest";
import type { MarketplaceBanner } from "@/lib/api/marketplace";
import type { FeaturedEvent } from "@/lib/api/residence-finance";
import { eventCountdown, formatEventTime } from "@/lib/event-time";
import { buildHomeSlides, safeBannerHref } from "@/lib/home-slides";

const NOW = new Date(2026, 11, 13, 9, 0, 0);

const fest: FeaturedEvent = {
  id: 26,
  title: "School Fest 2026 – Đêm hội sinh viên KTX",
  body: "Đêm hội cuối năm.",
  eventAt: "2026-12-23 18:00:00",
  location: "Sân khấu trung tâm KTX",
  endsAt: "2026-12-24 23:00:00",
  bannerUrl: "/api/residence/featured-events/banner?id=26&v=1",
};

const banner: MarketplaceBanner = {
  id: 3,
  title: "Mùa tựu trường",
  imageUrl: "/banners/image?id=3",
  link: "/products",
  isActive: true,
  displayOrder: 1,
  createdAt: "2026-12-01 08:00:00",
};

describe("event time helpers", () => {
  it("formats the time of an event", () => {
    expect(formatEventTime("2026-12-23 18:00:00")).toBe("18:00 ngày 23/12");
    expect(formatEventTime(null)).toBeNull();
  });

  it("counts calendar days to the event", () => {
    expect(eventCountdown("2026-12-23 18:00:00", NOW)).toBe("còn 10 ngày");
    expect(eventCountdown("2026-12-14 08:00:00", NOW)).toBe("ngày mai");
    expect(eventCountdown("2026-12-13 20:00:00", NOW)).toBe("hôm nay");
    expect(eventCountdown("2026-12-12 20:00:00", NOW)).toBe("đang diễn ra");
  });
});

describe("home page slides", () => {
  it("puts special events with a banner first, then the admin banners", () => {
    const slides = buildHomeSlides([fest], [banner], NOW);

    expect(slides.map((s) => s.key)).toEqual(["event-26", "banner-3"]);
    expect(slides[0]).toMatchObject({
      kind: "event",
      imageUrl: fest.bannerUrl,
      href: "/residence/announcements#event-26",
      badge: "Sự kiện đặc biệt · còn 10 ngày",
      subtitle: "18:00 ngày 23/12 · Sân khấu trung tâm KTX",
      cta: "Xem sự kiện",
    });
    expect(slides[1]).toMatchObject({ kind: "banner", href: "/products", badge: "Nổi bật trên SinhVienMarket" });
  });

  it("leaves events without a banner image out of the slider", () => {
    const slides = buildHomeSlides([{ ...fest, bannerUrl: null }], [banner], NOW);

    expect(slides.map((s) => s.kind)).toEqual(["banner"]);
  });

  it("shows event slides even when there is no admin banner", () => {
    expect(buildHomeSlides([fest], [], NOW)).toHaveLength(1);
    expect(buildHomeSlides([], [], NOW)).toEqual([]);
  });

  it("drops the missing parts of an event subtitle", () => {
    const [slide] = buildHomeSlides([{ ...fest, eventAt: null, location: null }], [], NOW);

    expect(slide.subtitle).toBeNull();
    expect(slide.badge).toBe("Sự kiện đặc biệt");
  });

  it("never follows unsafe banner links", () => {
    expect(safeBannerHref("javascript:alert(1)")).toBe("/products");
    expect(safeBannerHref("//evil.example")).toBe("/products");
    expect(safeBannerHref("https://hutech.edu.vn")).toBe("https://hutech.edu.vn");
    expect(safeBannerHref("/residence/announcements")).toBe("/residence/announcements");
  });
});
