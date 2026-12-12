"use client";

/**
 * Extra fields of an event notice: when, where, and whether it is a special event
 * shown as a banner across the student site. The API ignores them for other types.
 */
export function EventNoticeFields({ fieldClass, className = "" }: { fieldClass: string; className?: string }) {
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
    </fieldset>
  );
}

/** Reads the fields above from a submitted form. */
export function eventFieldsFrom(data: FormData) {
  return {
    eventAt: String(data.get("eventAt") ?? "") || undefined,
    location: String(data.get("location") ?? "").trim() || undefined,
    isFeatured: data.get("isFeatured") === "on",
  };
}
