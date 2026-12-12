"use client";

import { ExternalLink, Info, ScanSearch } from "lucide-react";
import type { PriceAdvice, PriceImageScan } from "@/lib/api/user-flows";

const vnd = (value: number) => `${value.toLocaleString("vi-VN")}đ`;

export const CONDITION_LABEL: Record<PriceImageScan["condition"], string> = {
  new: "Mới",
  like_new: "Như mới",
  used: "Đã sử dụng",
  worn: "Cũ, có hư hại",
};

const SCAN_CONFIDENCE: Record<PriceImageScan["confidence"], string> = {
  high: "độ tin cậy cao",
  medium: "độ tin cậy trung bình",
  low: "ảnh chưa rõ, chỉ để tham khảo",
};

/** What Gemini saw in the seller's photo before any price was given. */
export function PriceImageScanCard({
  scan,
  sellerCondition,
  conditionUsed,
}: {
  scan: PriceImageScan;
  sellerCondition?: string;
  conditionUsed?: string;
}) {
  const name = [scan.item, scan.brand, scan.model].filter(Boolean).join(" · ");
  return (
    <div data-testid="price-image-scan" className="rounded-xl border border-primary/20 bg-surface p-3 text-xs leading-5">
      <p className="flex items-center gap-1.5 font-bold text-fg">
        <ScanSearch className="h-4 w-4 text-primary" />
        AI quét ảnh: {name}
      </p>
      <p className="mt-1 text-muted">
        Tình trạng nhìn thấy: <b className="text-fg">{CONDITION_LABEL[scan.condition]}</b> ({SCAN_CONFIDENCE[scan.confidence]})
        {scan.summary ? ` — ${scan.summary}` : ""}
      </p>
      {!scan.matchesTitle && (
        <p data-testid="price-image-mismatch" className="mt-1 font-semibold text-rose-600">
          Ảnh có vẻ không phải món trong tiêu đề — hãy kiểm tra lại ảnh hoặc tiêu đề.
        </p>
      )}
      {scan.defects.length > 0 && (
        <p className="mt-1 text-muted">Dấu vết thấy được: {scan.defects.join(", ")}.</p>
      )}
      {scan.adjusted && conditionUsed && (
        <p data-testid="price-condition-adjusted" className="mt-1 font-semibold text-amber-700 dark:text-amber-300">
          Bạn chọn “{CONDITION_LABEL[sellerCondition as PriceImageScan["condition"]] ?? sellerCondition}” nhưng ảnh cho thấy “
          {CONDITION_LABEL[conditionUsed as PriceImageScan["condition"]] ?? conditionUsed}”: giá được tính theo tình trạng thực tế.
        </p>
      )}
    </div>
  );
}

/**
 * Market price outside the platform, the web pages behind it and the
 * "Định giá … – Nguồn: …" line, so users see where every number comes from.
 */
export function PriceSourcesBlock({ advice }: { advice: PriceAdvice }) {
  const market = advice.market;
  const estimate = market?.method === "ai_estimate";
  return (
    <div className="space-y-2">
      {(advice.platformRange || market) && (
        <dl className="grid gap-2 text-xs sm:grid-cols-2">
          {advice.platformRange && (
            <div className="rounded-xl bg-surface p-3">
              <dt className="text-muted">Trên SinhVienMarket ({advice.platformRange.count} món tương tự)</dt>
              <dd className="font-bold text-fg">
                {vnd(advice.platformRange.low)} – {vnd(advice.platformRange.high)}
              </dd>
            </div>
          )}
          {market && (
            <div data-testid="price-market" className="rounded-xl bg-surface p-3">
              <dt className="text-muted">
                Thị trường ngoài {estimate ? "(AI Gemini ước tính)" : "(tra qua Google Search)"}
              </dt>
              <dd className="font-bold text-fg">
                {market.usedLow !== null && market.usedHigh !== null
                  ? `Đồ cũ ${vnd(market.usedLow)} – ${vnd(market.usedHigh)}`
                  : "Chưa rõ giá đồ cũ"}
                {market.newPrice !== null ? ` · mua mới ~${vnd(market.newPrice)}` : ""}
              </dd>
              {market.note && <p className="mt-1 text-muted">{market.note}</p>}
            </div>
          )}
        </dl>
      )}
      {market && market.sources.length > 0 && (
        <ul className="flex flex-wrap gap-1.5 text-[11px]" aria-label="Nguồn tham khảo bên ngoài">
          {market.sources.map((source) => (
            <li key={source.url}>
              <a
                href={source.url}
                target="_blank"
                rel="noopener noreferrer nofollow"
                className="inline-flex items-center gap-1 rounded-full border border-border bg-surface px-2 py-0.5 text-muted hover:text-primary"
              >
                {source.title}
                <ExternalLink className="h-3 w-3" />
              </a>
            </li>
          ))}
        </ul>
      )}
      {advice.attribution && (
        <p data-testid="price-attribution" className="flex gap-1.5 text-[11px] font-semibold leading-5 text-fg">
          <Info className="mt-0.5 h-3.5 w-3.5 shrink-0 text-primary" />
          {advice.attribution}
        </p>
      )}
      {estimate && (
        <p className="text-[11px] leading-5 text-muted">
          Khóa AI hiện tại chưa được tra Google trực tiếp nên giá thị trường là ước tính của Gemini, đã được giảm tỉ trọng
          khi kết hợp với dữ liệu trên sàn.
        </p>
      )}
      {(advice.notes ?? []).map((note) => (
        <p key={note} className="text-[11px] leading-5 text-amber-700 dark:text-amber-300">
          {note}
        </p>
      ))}
    </div>
  );
}
