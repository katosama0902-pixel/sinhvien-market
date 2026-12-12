"use client";

import { useEffect, useRef, useState } from "react";
import { ImagePlus, Trash2 } from "lucide-react";
import { setResidenceNoticeBanner } from "@/lib/api/residence-finance";
import { compressListingImage } from "@/lib/api/user-flows";

/** Same limits as the API (EventBannerImage.php): wide, at least 800 x 300 px. */
const MIN_WIDTH = 800;
const MIN_HEIGHT = 300;
const MIN_RATIO = 1.3;
export const BANNER_HINT = "Ảnh ngang JPG/PNG/WebP, nên 1600 x 600 px (tối thiểu 800 x 300). Giữ chữ và chi tiết chính ở giữa ảnh.";

/** Checks the size of a chosen banner, then shrinks it to a JPEG data URL (max 1600 px). */
export async function bannerFromFile(file: File): Promise<string> {
  const source = URL.createObjectURL(file);
  try {
    const image = new Image();
    await new Promise<void>((resolve, reject) => {
      image.onload = () => resolve();
      image.onerror = () => reject(new Error("Không đọc được ảnh banner. Hãy chọn ảnh JPG, PNG hoặc WebP."));
      image.src = source;
    });
    if (image.width < MIN_WIDTH || image.height < MIN_HEIGHT) {
      throw new Error(`Ảnh banner cần ít nhất ${MIN_WIDTH} x ${MIN_HEIGHT} px (ảnh đang chọn ${image.width} x ${image.height}).`);
    }
    if (image.width < image.height * MIN_RATIO) {
      throw new Error("Ảnh banner phải là ảnh ngang (nên dùng tỉ lệ 8:3, ví dụ 1600 x 600 px).");
    }
  } finally {
    URL.revokeObjectURL(source);
  }
  return compressListingImage(file, { maxSide: 1600, quality: 0.85 });
}

/**
 * Extra fields of an event notice: when, where, whether it is a special event shown as a
 * banner across the student site, and its banner image. The API ignores them for other types.
 */
export function EventNoticeFields({ fieldClass, className = "" }: { fieldClass: string; className?: string }) {
  const inputRef = useRef<HTMLInputElement>(null);
  const [preview, setPreview] = useState<string | null>(null);
  const [problem, setProblem] = useState("");

  useEffect(() => {
    const form = inputRef.current?.form;
    if (!form) return;
    const clear = () => {
      setPreview(null);
      setProblem("");
    };
    form.addEventListener("reset", clear);
    return () => form.removeEventListener("reset", clear);
  }, []);

  useEffect(() => {
    return () => {
      if (preview) URL.revokeObjectURL(preview);
    };
  }, [preview]);

  return (
    <fieldset className={`grid gap-3 rounded-xl border border-dashed border-violet-300 p-3 sm:grid-cols-2 dark:border-violet-800 ${className}`}>
      <legend className="px-1 text-[11px] font-bold text-violet-700 dark:text-violet-300">Chỉ dùng cho loại “Sự kiện”</legend>
      <label className="text-xs font-bold text-fg">
        Thời gian diễn ra
        <input name="eventAt" type="datetime-local" className={fieldClass} />
      </label>
      <label className="text-xs font-bold text-fg">
        Địa điểm
        <input name="location" maxLength={180} className={fieldClass} placeholder="VD: Sân khấu trung tâm KTX" />
      </label>
      <label className="flex items-center gap-2 text-xs font-bold text-fg sm:col-span-2">
        <input name="isFeatured" type="checkbox" className="h-4 w-4 accent-violet-600" />
        Sự kiện đặc biệt (VD: School Fest): hiện banner trên toàn trang sinh viên, đối tượng phải là tất cả sinh viên
      </label>
      <label className="text-xs font-bold text-fg sm:col-span-2">
        Ảnh banner quảng bá (chỉ cho Sự kiện đặc biệt, không bắt buộc)
        <input
          ref={inputRef}
          name="bannerFile"
          type="file"
          accept="image/jpeg,image/png,image/webp"
          data-testid="event-banner-input"
          className="mt-1 block w-full cursor-pointer text-xs font-medium text-muted file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-violet-100 file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-violet-700 dark:file:bg-violet-500/20 dark:file:text-violet-200"
          onChange={(event) => {
            const file = event.target.files?.[0];
            setProblem("");
            setPreview(file ? URL.createObjectURL(file) : null);
          }}
        />
        <span className="mt-1 block text-[11px] font-medium text-muted">{BANNER_HINT}</span>
      </label>
      {preview && (
        // eslint-disable-next-line @next/next/no-img-element
        <img
          src={preview}
          alt="Xem trước ảnh banner"
          className="aspect-[8/3] w-full rounded-lg object-cover sm:col-span-2"
          onLoad={(event) => {
            const { naturalWidth: w, naturalHeight: h } = event.currentTarget;
            setProblem(
              w < MIN_WIDTH || h < MIN_HEIGHT || w < h * MIN_RATIO
                ? `Ảnh ${w} x ${h} px chưa đạt yêu cầu: cần ảnh ngang, tối thiểu ${MIN_WIDTH} x ${MIN_HEIGHT} px.`
                : "",
            );
          }}
        />
      )}
      {problem && (
        <p role="alert" className="text-xs font-semibold text-rose-600 sm:col-span-2">
          {problem}
        </p>
      )}
    </fieldset>
  );
}

/** Reads the fields above from a submitted form (the banner is shrunk in the browser first). */
export async function eventFieldsFrom(data: FormData) {
  const file = data.get("bannerFile");
  const isFeatured = data.get("isFeatured") === "on";
  const isEvent = data.get("type") === "event";
  const hasFile = file instanceof File && file.size > 0;
  if (hasFile && !(isEvent && isFeatured)) {
    throw new Error("Ảnh banner chỉ dùng cho Sự kiện đặc biệt: chọn loại “Sự kiện” và đánh dấu “Sự kiện đặc biệt”.");
  }
  return {
    eventAt: String(data.get("eventAt") ?? "") || undefined,
    location: String(data.get("location") ?? "").trim() || undefined,
    isFeatured,
    bannerImage: hasFile ? await bannerFromFile(file) : undefined,
  };
}

/** Thumbnail of a special event's banner with buttons to add, replace or remove it. */
export function EventBannerControl({
  noticeId,
  bannerUrl,
  disabled,
  onChanged,
  onError,
}: {
  noticeId: number;
  bannerUrl: string | null | undefined;
  disabled?: boolean;
  onChanged: (message: string) => void | Promise<void>;
  onError: (message: string) => void;
}) {
  const inputRef = useRef<HTMLInputElement>(null);
  const [working, setWorking] = useState(false);

  async function apply(bannerImage: string, message: string) {
    setWorking(true);
    try {
      await setResidenceNoticeBanner(noticeId, bannerImage);
      await onChanged(message);
    } catch (cause) {
      onError(cause instanceof Error ? cause.message : "Không cập nhật được ảnh banner.");
    } finally {
      setWorking(false);
    }
  }

  return (
    <div className="mt-2 flex flex-wrap items-center gap-2" data-testid={`event-banner-control-${noticeId}`}>
      {bannerUrl ? (
        // eslint-disable-next-line @next/next/no-img-element
        <img src={bannerUrl} alt="Ảnh banner sự kiện" className="h-12 w-32 rounded-lg border border-border object-cover" />
      ) : (
        <span className="rounded-lg border border-dashed border-violet-300 px-2 py-1 text-[11px] font-semibold text-violet-700 dark:border-violet-800 dark:text-violet-300">
          Chưa có ảnh banner
        </span>
      )}
      <input
        ref={inputRef}
        type="file"
        accept="image/jpeg,image/png,image/webp"
        className="hidden"
        aria-label="Chọn ảnh banner sự kiện"
        onChange={(event) => {
          const file = event.target.files?.[0];
          event.target.value = "";
          if (!file) return;
          setWorking(true);
          bannerFromFile(file)
            .then((dataUrl) => apply(dataUrl, "Đã cập nhật ảnh banner sự kiện."))
            .catch((cause: unknown) => {
              onError(cause instanceof Error ? cause.message : "Không đọc được ảnh banner.");
              setWorking(false);
            });
        }}
      />
      <button
        type="button"
        disabled={disabled || working}
        onClick={() => inputRef.current?.click()}
        className="inline-flex cursor-pointer items-center gap-1 rounded-xl border border-violet-200 bg-violet-50 px-3 py-1.5 text-xs font-bold text-violet-700 transition hover:bg-violet-100 disabled:opacity-50 dark:border-violet-800 dark:bg-violet-500/10 dark:text-violet-200"
      >
        <ImagePlus className="h-3.5 w-3.5" /> {working ? "Đang tải..." : bannerUrl ? "Đổi ảnh banner" : "Thêm ảnh banner"}
      </button>
      {bannerUrl && (
        <button
          type="button"
          disabled={disabled || working}
          onClick={() => {
            if (window.confirm("Gỡ ảnh banner của sự kiện này?")) void apply("", "Đã gỡ ảnh banner.");
          }}
          className="inline-flex cursor-pointer items-center gap-1 rounded-xl border border-border bg-bg px-3 py-1.5 text-xs font-bold text-muted transition hover:text-fg disabled:opacity-50"
        >
          <Trash2 className="h-3.5 w-3.5" /> Gỡ ảnh
        </button>
      )}
    </div>
  );
}
