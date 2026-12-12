/** Date helpers for special events (dates come from the API as "YYYY-MM-DD HH:mm:ss", Vietnam time). */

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
