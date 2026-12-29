"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import Link from "next/link";
import { BadgeCheck, ImageOff, LoaderCircle, Send, ShieldCheck, ShoppingBag, Star, X } from "lucide-react";
import { UserAvatar } from "@/components/ui/UserAvatar";
import { askShopAssistant, type ShopAssistantAnswer, type ShopAssistantItem } from "@/lib/api/shop-assistant";

/** Opening one assistant panel closes the other (both float at the bottom-right). */
export const ASSISTANT_OPEN_EVENT = "svm:assistant-open";
export function announceAssistantOpen(name: "shop" | "rules"): void {
  window.dispatchEvent(new CustomEvent(ASSISTANT_OPEN_EVENT, { detail: { name } }));
}

interface Turn {
  question: string;
  answer?: ShopAssistantAnswer;
  error?: string;
}

const QUICK = ["Quạt mini dưới 150k", "Nồi cơm điện tầm 300k", "Tai nghe bluetooth dưới 500k", "Giáo trình kinh tế"];

const CONDITION: Record<ShopAssistantItem["condition"], string> = {
  new: "Mới",
  like_new: "Như mới",
  used: "Đã dùng",
  worn: "Cũ",
};

const vnd = (value: number | null) => (value === null ? "Liên hệ" : `${value.toLocaleString("vi-VN")}đ`);

/**
 * "Trợ lý tìm đồ": floating chatbox right above "Trợ lý nội quy". The buyer writes what
 * they need ("quạt mini dưới 150k"); the answer lists matching listings with photo and
 * price, then listings at a similar or slightly higher price, each with the seller's
 * public trust signals (name, verification, rating, sales). The seller's address,
 * building and room are never shown: the API does not send them.
 */
export function ShopAssistantFab() {
  const [open, setOpen] = useState(false);
  const [question, setQuestion] = useState("");
  const [turns, setTurns] = useState<Turn[]>([]);
  const [busy, setBusy] = useState(false);
  const listRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    listRef.current?.scrollTo({ top: listRef.current.scrollHeight, behavior: "smooth" });
  }, [turns]);

  useEffect(() => {
    const onOther = (event: Event) => {
      if ((event as CustomEvent<{ name: string }>).detail?.name !== "shop") setOpen(false);
    };
    window.addEventListener(ASSISTANT_OPEN_EVENT, onOther);
    return () => window.removeEventListener(ASSISTANT_OPEN_EVENT, onOther);
  }, []);

  useEffect(() => {
    if (!open) return;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setOpen(false);
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [open]);

  function toggle() {
    if (!open) announceAssistantOpen("shop");
    setOpen((value) => !value);
  }

  async function ask(text: string) {
    const q = text.trim();
    if (q.length < 2 || busy) return;
    setBusy(true);
    setQuestion("");
    setTurns((current) => [...current, { question: q }]);
    try {
      const answer = await askShopAssistant(q);
      setTurns((current) => current.map((t, i) => (i === current.length - 1 ? { ...t, answer } : t)));
    } catch (cause) {
      const error = cause instanceof Error ? cause.message : "Chưa tìm được, bạn thử lại nhé.";
      setTurns((current) => current.map((t, i) => (i === current.length - 1 ? { ...t, error } : t)));
    } finally {
      setBusy(false);
    }
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void ask(question);
  }

  return (
    <>
      {open && (
        <section
          role="dialog"
          aria-label="Trợ lý tìm đồ"
          data-testid="shop-assistant-panel"
          className="fixed right-4 bottom-44 z-50 flex max-h-[min(620px,calc(100vh-12rem))] w-[min(400px,calc(100vw-2rem))] flex-col overflow-hidden rounded-2xl border border-brand-200 bg-surface shadow-2xl motion-safe:animate-slide-up dark:border-brand-900"
        >
          <header className="flex items-center justify-between gap-2 bg-gradient-to-r from-brand-600 to-flame-500 px-4 py-3 text-white">
            <p className="flex items-center gap-2 text-sm font-extrabold">
              <ShoppingBag className="h-4 w-4" />
              Trợ lý tìm đồ
            </p>
            <button
              type="button"
              aria-label="Đóng trợ lý tìm đồ"
              className="cursor-pointer rounded-full p-1 transition hover:bg-white/20"
              onClick={() => setOpen(false)}
            >
              <X className="h-4 w-4" />
            </button>
          </header>

          <div ref={listRef} className="flex-1 space-y-4 overflow-y-auto p-4 text-sm">
            {turns.length === 0 && (
              <div className="space-y-2">
                <p className="text-muted">
                  Cho mình biết bạn cần món gì và ngân sách bao nhiêu. Mình tìm trên SinhVienMarket, gợi ý thêm món giá tương tự hoặc nhỉnh hơn chút để bạn so sánh.
                </p>
                <div className="flex flex-wrap gap-1.5">
                  {QUICK.map((q) => (
                    <button
                      key={q}
                      type="button"
                      className="cursor-pointer rounded-full border border-brand-200 px-3 py-1 text-xs font-semibold text-brand-700 transition hover:bg-brand-50 dark:border-brand-900 dark:text-brand-300 dark:hover:bg-brand-950/40"
                      onClick={() => void ask(q)}
                    >
                      {q}
                    </button>
                  ))}
                </div>
              </div>
            )}
            {turns.map((turn, index) => (
              <div key={index} className="space-y-2">
                <p className="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-sm bg-brand-600 px-3 py-2 text-white">{turn.question}</p>
                {turn.answer ? (
                  <Answer answer={turn.answer} onClose={() => setOpen(false)} />
                ) : turn.error ? (
                  <p role="alert" className="text-xs font-semibold text-rose-600">{turn.error}</p>
                ) : (
                  <p className="flex items-center gap-2 text-xs text-muted">
                    <LoaderCircle className="h-4 w-4 animate-spin text-brand-600" /> Đang tìm trên sàn…
                  </p>
                )}
              </div>
            ))}
          </div>

          <form onSubmit={submit} className="flex gap-2 border-t border-border p-3">
            <input
              value={question}
              onChange={(event) => setQuestion(event.target.value)}
              maxLength={300}
              placeholder="VD: bàn học gấp gọn dưới 200k"
              aria-label="Món bạn cần tìm"
              className="min-w-0 flex-1 rounded-xl border border-border bg-bg px-3 py-2 text-sm outline-none focus:border-brand-500"
            />
            <button
              type="submit"
              disabled={busy || question.trim().length < 2}
              aria-label="Gửi"
              className="cursor-pointer rounded-xl bg-brand-600 px-3 text-white transition hover:bg-brand-700 disabled:opacity-50"
            >
              {busy ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <Send className="h-4 w-4" />}
            </button>
          </form>
          <p className="flex items-center justify-center gap-1.5 border-t border-border px-4 py-2 text-center text-[11px] text-muted">
            <ShieldCheck className="h-3.5 w-3.5 shrink-0 text-emerald-600" />
            Không hiển thị địa chỉ, phòng của người bán. Hẹn giao dịch qua chat tại điểm hẹn an toàn.
          </p>
        </section>
      )}
      <button
        type="button"
        data-testid="shop-assistant-fab"
        aria-label={open ? "Đóng trợ lý tìm đồ" : "Mở trợ lý tìm đồ"}
        aria-expanded={open}
        title="Trợ lý tìm đồ"
        onClick={toggle}
        className="group fixed right-5 bottom-24 z-50 flex h-14 cursor-pointer items-center gap-2 rounded-full bg-gradient-to-br from-brand-500 to-flame-500 px-4 text-white shadow-xl shadow-brand-600/30 transition hover:scale-105"
      >
        {open ? <X className="h-6 w-6" /> : <ShoppingBag className="h-6 w-6" />}
        <span className="hidden text-sm font-extrabold sm:inline">Trợ lý tìm đồ</span>
      </button>
    </>
  );
}

function Answer({ answer, onClose }: { answer: ShopAssistantAnswer; onClose: () => void }) {
  return (
    <div data-testid="shop-assistant-answer" className="space-y-3">
      <div className="max-w-[95%] rounded-2xl rounded-bl-sm bg-surface-2 px-3 py-2 leading-6 text-fg">
        <p>{answer.reply}</p>
        {answer.mode && (
          <p className="mt-1 text-[11px] font-semibold text-muted">
            {answer.mode === "semantic" ? "Tìm theo nghĩa (Gemini + BM25)" : "Tìm theo từ khóa (BM25)"}
          </p>
        )}
      </div>
      {answer.picks.length > 0 && (
        <ItemGroup title="Phù hợp nhất" items={answer.picks} onClose={onClose} />
      )}
      {answer.similar.length > 0 && (
        <ItemGroup title="Giá tương tự hoặc nhỉnh hơn chút" items={answer.similar} onClose={onClose} />
      )}
    </div>
  );
}

function ItemGroup({ title, items, onClose }: { title: string; items: ShopAssistantItem[]; onClose: () => void }) {
  return (
    <div className="space-y-2">
      <p className="text-[11px] font-extrabold tracking-wide text-muted uppercase">{title}</p>
      <ul className="space-y-2">
        {items.map((item) => (
          <li key={item.id}>
            <ItemCard item={item} onClose={onClose} />
          </li>
        ))}
      </ul>
    </div>
  );
}

function ItemCard({ item, onClose }: { item: ShopAssistantItem; onClose: () => void }) {
  const { seller } = item;
  return (
    <div className="flex gap-3 rounded-xl border border-border bg-bg p-2 transition hover:border-brand-300 dark:hover:border-brand-800">
      <Link href={item.url} onClick={onClose} className="shrink-0" aria-label={`Xem ${item.title}`}>
        {item.imageUrl ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={item.imageUrl} alt={item.title} loading="lazy" className="h-20 w-20 rounded-lg bg-surface-2 object-cover" />
        ) : (
          <span className="flex h-20 w-20 items-center justify-center rounded-lg bg-surface-2 text-muted">
            <ImageOff className="h-5 w-5" />
          </span>
        )}
      </Link>
      <div className="min-w-0 flex-1 space-y-1">
        <Link href={item.url} onClick={onClose} className="line-clamp-2 text-[13px] leading-5 font-bold text-fg hover:text-brand-600">
          {item.title}
        </Link>
        <p className="flex flex-wrap items-center gap-1.5">
          <span className="text-sm font-extrabold text-brand-600 dark:text-brand-400">{vnd(item.price)}</span>
          <span className="rounded-full bg-surface-2 px-2 py-0.5 text-[10px] font-semibold text-muted">{CONDITION[item.condition]}</span>
          {item.label && (
            <span className="rounded-full bg-flame-100 px-2 py-0.5 text-[10px] font-bold text-flame-800 dark:bg-flame-950/60 dark:text-flame-300">
              {item.label}
            </span>
          )}
        </p>
        {/* Seller shown here only (no profile link: the profile page lists the dorm address the seller typed). */}
        <div className="flex items-center gap-1.5 text-[11px] text-muted" data-testid="shop-assistant-seller">
          <UserAvatar userId={seller.id} name={seller.name} size="xs" />
          <span className="truncate font-semibold text-fg">{seller.name}</span>
          {seller.verified && <BadgeCheck className="h-3.5 w-3.5 shrink-0 text-sky-500" aria-label="Sinh viên đã xác minh" />}
          <span className="flex shrink-0 items-center gap-0.5">
            <Star className="h-3 w-3 fill-amber-400 text-amber-400" />
            {seller.ratingCount > 0 ? `${seller.rating.toFixed(1)} (${seller.ratingCount})` : "Mới"}
          </span>
          {seller.soldCount > 0 && <span className="shrink-0">· đã bán {seller.soldCount}</span>}
        </div>
      </div>
    </div>
  );
}
