"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import Link from "next/link";
import { BookOpenCheck, LoaderCircle, Send, X } from "lucide-react";
import type { AuthUser } from "@/lib/api/types";
import { ASSISTANT_OPEN_EVENT, announceAssistantOpen } from "@/components/assistant/ShopAssistantFab";
import { askDormRulesAssistant, type DormRulesAnswer } from "@/lib/api/residence-operations";

interface Turn {
  question: string;
  answer?: DormRulesAnswer;
  error?: string;
}

const QUICK = ["Mấy giờ đóng cổng?", "Có được nấu ăn trong phòng không?", "Khách được ở lại qua đêm không?"];

/**
 * "Trợ lý nội quy": floating button at the bottom-right of every student page (except
 * payment and chat, see isFocusRoute). Answers come only from the published dorm rules,
 * each with its legal basis; nothing is invented.
 */
export function RulesAssistantFab({ user }: { user: AuthUser | null }) {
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
      if ((event as CustomEvent<{ name: string }>).detail?.name !== "rules") setOpen(false);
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

  async function ask(text: string) {
    const q = text.trim();
    if (!q || busy) return;
    setBusy(true);
    setQuestion("");
    setTurns((current) => [...current, { question: q }]);
    try {
      const answer = await askDormRulesAssistant(q);
      setTurns((current) => current.map((t, i) => (i === current.length - 1 ? { ...t, answer } : t)));
    } catch (cause) {
      const error = cause instanceof Error ? cause.message : "Không tra cứu được nội quy.";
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
          aria-label="Trợ lý nội quy KTX"
          data-testid="rules-assistant-panel"
          className="fixed right-4 bottom-44 z-50 flex max-h-[min(560px,calc(100vh-12rem))] w-[min(380px,calc(100vw-2rem))] flex-col overflow-hidden rounded-2xl border border-emerald-200 bg-surface shadow-2xl dark:border-emerald-900"
        >
          <header className="flex items-center justify-between gap-2 bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-3 text-white">
            <p className="flex items-center gap-2 text-sm font-extrabold">
              <BookOpenCheck className="h-4 w-4" />
              Trợ lý nội quy KTX
            </p>
            <button
              type="button"
              aria-label="Đóng trợ lý nội quy"
              className="cursor-pointer rounded-full p-1 transition hover:bg-white/20"
              onClick={() => setOpen(false)}
            >
              <X className="h-4 w-4" />
            </button>
          </header>

          {!user ? (
            <div className="space-y-3 p-4 text-sm text-muted">
              <p>Đăng nhập để hỏi nhanh về giờ giấc, khách thăm, thiết bị điện, tạm trú… Câu trả lời trích từ nội quy KTX kèm căn cứ pháp lý.</p>
              <Link
                href="/login"
                className="inline-flex rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700"
              >
                Đăng nhập
              </Link>
            </div>
          ) : (
            <>
              <div ref={listRef} className="flex-1 space-y-3 overflow-y-auto p-4 text-sm">
                {turns.length === 0 && (
                  <div className="space-y-2">
                    <p className="text-muted">
                      Hỏi về nội quy KTX. Câu trả lời chỉ lấy từ nội quy đang áp dụng, có ghi căn cứ (Thông tư 27/2011/TT-BGDĐT, luật liên quan).
                    </p>
                    <div className="flex flex-wrap gap-1.5">
                      {QUICK.map((q) => (
                        <button
                          key={q}
                          type="button"
                          className="cursor-pointer rounded-full border border-emerald-200 px-3 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 dark:border-emerald-900 dark:text-emerald-300 dark:hover:bg-emerald-950/40"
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
                    <p className="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-sm bg-emerald-600 px-3 py-2 text-white">
                      {turn.question}
                    </p>
                    {turn.answer ? (
                      <div data-testid="rules-assistant-answer" className="max-w-[95%] rounded-2xl rounded-bl-sm bg-surface-2 px-3 py-2 text-fg">
                        <p className="whitespace-pre-line leading-6">{turn.answer.answer}</p>
                        {turn.answer.sources.length > 0 && (
                          <p className="mt-2 text-[11px] font-semibold text-muted">
                            Nguồn: {turn.answer.sources.map((s) => s.title).join(" · ")}
                          </p>
                        )}
                      </div>
                    ) : turn.error ? (
                      <p role="alert" className="text-xs font-semibold text-rose-600">{turn.error}</p>
                    ) : (
                      <LoaderCircle className="h-4 w-4 animate-spin text-emerald-600" />
                    )}
                  </div>
                ))}
              </div>
              <form onSubmit={submit} className="flex gap-2 border-t border-border p-3">
                <input
                  value={question}
                  onChange={(event) => setQuestion(event.target.value)}
                  maxLength={500}
                  placeholder="VD: Có được nuôi mèo không?"
                  aria-label="Câu hỏi về nội quy"
                  className="min-w-0 flex-1 rounded-xl border border-border bg-bg px-3 py-2 text-sm outline-none focus:border-emerald-500"
                />
                <button
                  type="submit"
                  disabled={busy || !question.trim()}
                  aria-label="Gửi câu hỏi"
                  className="cursor-pointer rounded-xl bg-emerald-600 px-3 text-white transition hover:bg-emerald-700 disabled:opacity-50"
                >
                  {busy ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <Send className="h-4 w-4" />}
                </button>
              </form>
              <Link href="/residence/assistant" className="border-t border-border px-4 py-2 text-center text-[11px] font-semibold text-emerald-700 hover:underline dark:text-emerald-300">
                Mở trang trợ lý nội quy đầy đủ
              </Link>
            </>
          )}
        </section>
      )}
      <button
        type="button"
        data-testid="rules-assistant-fab"
        aria-label={open ? "Đóng trợ lý nội quy" : "Mở trợ lý nội quy"}
        aria-expanded={open}
        title="Trợ lý nội quy"
        onClick={() => {
          if (!open) announceAssistantOpen("rules");
          setOpen((value) => !value);
        }}
        className="group fixed right-5 bottom-5 z-50 flex h-14 cursor-pointer items-center gap-2 rounded-full bg-gradient-to-br from-emerald-500 to-teal-600 px-4 text-white shadow-xl shadow-emerald-600/30 transition hover:scale-105"
      >
        {open ? <X className="h-6 w-6" /> : <BookOpenCheck className="h-6 w-6" />}
        <span className="hidden text-sm font-extrabold sm:inline">Trợ lý nội quy</span>
      </button>
    </>
  );
}
