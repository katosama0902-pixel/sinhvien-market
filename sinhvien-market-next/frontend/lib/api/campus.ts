import { apiRequest } from "./client";

/** Giao dịch theo bán kính & điểm hẹn an toàn. Real API only (no mock data). */

export type MeetingPointKind = "library" | "canteen" | "gate" | "hall" | "other";

export const MEETING_POINT_KIND_VI: Record<MeetingPointKind, string> = {
  library: "Thư viện",
  canteen: "Căng tin",
  gate: "Cổng bảo vệ",
  hall: "Sảnh nhà học",
  other: "Khác",
};

export interface Coordinates {
  lat: number;
  lng: number;
}

export interface MeetingSuggestion {
  id: number;
  name: string;
  kind: MeetingPointKind;
  note: string | null;
  hasCamera: boolean;
  hasGuard: boolean;
  openNow: boolean;
  openHours: string;
  /** Public campus place: shown on the "Gần tôi" map with a walking-directions link. */
  lat: number;
  lng: number;
  buyerKm: number | null;
  buyerWalkMin: number | null;
  sellerKm: number | null;
  sellerWalkMin: number | null;
  reasons: string[];
}

export interface NearbyItem {
  id: number;
  title: string;
  type: "sale" | "exchange" | "auction";
  price: number | null;
  condition: "new" | "like_new" | "used" | "worn";
  categoryName: string;
  sellerId: number;
  sellerName: string;
  sellerVerified: boolean;
  imageUrl: string | null;
  createdAt: string;
  buildingId: number;
  buildingName: string;
  distanceKm: number;
  walkMinutes: number;
}

/** A dorm building on the map with how many listings it holds (sellers are never placed). */
export interface NearbyBuilding {
  id: number;
  name: string;
  lat: number;
  lng: number;
  itemCount: number;
  distanceKm: number;
  walkMinutes: number;
}

export interface NearbyResult {
  origin: { source: "building" | "device"; label: string; lat: number; lng: number };
  radiusKm: number;
  buildings: NearbyBuilding[];
  items: NearbyItem[];
  /** The 3 best points (side list). */
  meetingPoints: MeetingSuggestion[];
  /** Every active point inside the radius (map). */
  mapPoints: MeetingSuggestion[];
}

/**
 * Walking directions in Google Maps. Only the destination (a public place) is sent; the
 * starting point is left to the user's own Maps app, so their position never goes in a URL.
 */
export function walkingDirectionsUrl(lat: number, lng: number): string {
  const qs = new URLSearchParams({ api: "1", destination: `${lat.toFixed(6)},${lng.toFixed(6)}`, travelmode: "walking" });
  return `https://www.google.com/maps/dir/?${qs.toString()}`;
}

export interface AdminMeetingPoint {
  id: number;
  name: string;
  kind: MeetingPointKind;
  note: string | null;
  hasCamera: boolean;
  hasGuard: boolean;
  openTime: string | null;
  closeTime: string | null;
  openNow: boolean;
  lat: number;
  lng: number;
  active: boolean;
}

export interface CampusBuilding {
  id: number;
  code: string;
  name: string;
  lat: number | null;
  lng: number | null;
}

export function getNearby(radiusKm: number, position?: Coordinates | null): Promise<NearbyResult> {
  const qs = new URLSearchParams({ radiusKm: String(radiusKm) });
  if (position) {
    qs.set("lat", position.lat.toFixed(6));
    qs.set("lng", position.lng.toFixed(6));
  }
  return apiRequest<NearbyResult>(`/marketplace/nearby?${qs.toString()}`);
}

export function getMeetingSuggestions(
  productId: number,
  position?: Coordinates | null,
): Promise<{ buyerLabel: string | null; sellerLabel: string | null; suggestions: MeetingSuggestion[] }> {
  return apiRequest("/marketplace/meeting-suggestions", {
    method: "POST",
    body: position ? { productId, lat: position.lat, lng: position.lng } : { productId },
  });
}

export function getCampusLocations(): Promise<{ buildings: CampusBuilding[]; meetingPoints: AdminMeetingPoint[] }> {
  return apiRequest("/admin/campus/locations");
}

export function saveMeetingPoint(
  input: Omit<AdminMeetingPoint, "id" | "openNow"> & { id?: number },
): Promise<{ id: number }> {
  const { id, ...body } = input;
  return apiRequest(id ? `/admin/campus/meeting-points/${id}` : "/admin/campus/meeting-points", {
    method: id ? "PUT" : "POST",
    body,
  });
}

export function setBuildingLocation(id: number, position: Coordinates | null): Promise<{ id: number }> {
  return apiRequest(`/admin/campus/buildings/${id}/location`, {
    method: "PUT",
    body: position ?? { lat: null, lng: null },
  });
}

/** Browser position, asked only when the user presses the button. */
export function currentPosition(): Promise<Coordinates> {
  return new Promise((resolve, reject) => {
    if (typeof navigator === "undefined" || !navigator.geolocation) {
      reject(new Error("Trình duyệt không hỗ trợ lấy vị trí."));
      return;
    }
    navigator.geolocation.getCurrentPosition(
      (pos) => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
      () => reject(new Error("Không lấy được vị trí. Hãy cho phép trình duyệt truy cập vị trí.")),
      { enableHighAccuracy: false, timeout: 10000, maximumAge: 60000 },
    );
  });
}
