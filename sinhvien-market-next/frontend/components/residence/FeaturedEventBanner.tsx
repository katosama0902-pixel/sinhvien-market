"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { CalendarDays, MapPin, PartyPopper, X } from "lucide-react";
import { getFeaturedEvents, type FeaturedEvent } from "@/lib/api/residence-finance";

const DISMISS_KEY = "svm_dismissed_events";

/** "dd/mm lúc HH:mm" from "YYYY-MM-DD HH:mm:ss". */
export function formatEventTime(value: string | null): string | null {
  if (!value) return null;
  const match = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(value);
  return match ? `${match[4]}:${match[5]} ngày ${match[3]}/${match[2]}` : null;
}

/** "còn 10 ngày", "hôm nay", "ngày mai", "đang diễn ra" — counted in calendar days. */
export function eventCountdown(value: string | null, now = new Date()): string | null {
  if (!value) return null;
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value);
  if (!match) return null;
  const eventDay = Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
  const today = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate());
  const days = Math.round((eventDay - today) / 86_400_000);
  if (days > 1) return `còn ${days} ngày`;
  if (days === 1) return "ngày mai";
  if (days === 0) return "hôm nay";
  return "đang diễn ra";
}

function readDismissed(): number[] {
  try {
    const parsed: unknown = JSON.parse(window.localStorage.getItem(DISMISS_KEY) ?? "[]");
    return Array.isArray(parsed) ? parsed.filter((id): id is number => typeof id === "number") : [];
  } catch {
    return [];
  }
}

/**
 * Site-wide strip for a special event (e.g. School Fest) published by the dorm managers.
 * Each event can be closed once; it then stays hidden on this browser.
 */
export function FeaturedEventBanner() {
  const [event, setEvent] = useState<FeaturedEvent | null>(null);

  useEffect(() => {
    let active = true;
    getFeaturedEvents()
      .then((events) => {
        if (!active) return;
        const dismissed = readDismissed();
        setEvent(events.find((item) => !dismissed.includes(item.id)) ?? null);
      })
      .catch(() => {
        // A banner is optional: stay silent when the API is unreachable.
      });
    return () => {
      active = false;
    };
  }, []);

  if (!event) return null;
  const when = formatEventTime(event.eventAt);
  const countdown = eventCountdown(event.eventAt);

  return (
    <div
      data-testid="featured-event-banner"
      className="border-b border-fuchsia-200 bg-gradient-to-r from-fuchsia-600 via-violet-600 to-indigo-600 text-white dark:border-fuchsia-900"
    >
      <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2 text-sm">
        <PartyPopper className="h-4 w-4 shrink-0" aria-hidden />
        <span className="font-extrabold">Sự kiện đặc biệt: {event.title}</span>
        {when && (
          <span className="inline-flex items-center gap-1 text-white/90">
            <CalendarDays className="h-3.5 w-3.5" aria-hidden />
            {when}
          </span>
        )}
        {event.location && (
          <span className="inline-flex items-center gap-1 text-white/90">
            <MapPin className="h-3.5 w-3.5" aria-hidden />
            {event.location}
          </span>
        )}
        {countdown && (
          <span className="rounded-full bg-white/20 px-2 py-0.5 text-xs font-bold">{countdown}</span>
        )}
        <Link
          href={`/residence/announcements#event-${event.id}`}
          className="ml-auto rounded-full bg-white px-3 py-1 text-xs font-extrabold text-violet-700 transition hover:bg-violet-50"
        >
          Xem chi tiết
        </Link>
        <button
          type="button"
          aria-label="Ẩn thông báo sự kiện"
          className="cursor-pointer rounded-full p-1 text-white/80 transition hover:bg-white/20 hover:text-white"
          onClick={() => {
            window.localStorage.setItem(DISMISS_KEY, JSON.stringify([...readDismissed(), event.id]));
            setEvent(null);
          }}
        >
          <X className="h-4 w-4" />
        </button>
      </div>
    </div>
  );
}
