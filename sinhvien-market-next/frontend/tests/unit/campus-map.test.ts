import { describe, expect, it } from "vitest";
import { walkingDirectionsUrl } from "@/lib/api/campus";

describe("walkingDirectionsUrl", () => {
  it("opens Google Maps walking directions to the place only", () => {
    const url = new URL(walkingDirectionsUrl(10.85, 106.78));
    expect(url.origin + url.pathname).toBe("https://www.google.com/maps/dir/");
    expect(url.searchParams.get("api")).toBe("1");
    expect(url.searchParams.get("destination")).toBe("10.850000,106.780000");
    expect(url.searchParams.get("travelmode")).toBe("walking");
  });

  it("never puts the user's own position in the link", () => {
    const url = new URL(walkingDirectionsUrl(10.8514, 106.7782));
    expect(url.searchParams.has("origin")).toBe(false);
    expect([...url.searchParams.keys()].sort()).toEqual(["api", "destination", "travelmode"]);
  });
});
