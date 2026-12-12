"use client";

import { Suspense, useEffect, useState } from "react";
import Link from "next/link";
import { useParams } from "next/navigation";
import {
  ArrowLeft,
  BedDouble,
  FileText,
  Lock,
  Printer,
  Receipt,
  UserRound,
} from "lucide-react";
import { MainShell, useMainShell } from "@/components/layout/MainShell";
import { formatIsoDateVi } from "@/components/residence/KtxPageHeader";
import {
  getResidenceContractDetail,
  type ResidenceContractDetail,
} from "@/lib/api/residence";
import { formatVnd } from "@/lib/validation/admin";

const CONTRACT_STATUS: Record<ResidenceContractDetail["status"], string> = {
  pending_assignment: "Chờ xếp phòng / giường",
  active: "Đang hiệu lực",
  expired: "Đã hết hạn",
  terminated: "Đã chấm dứt",
};
const ALLOCATION_STATUS: Record<string, string> = {
  active: "Đang ở",
  transferred: "Đã chuyển phòng",
  completed: "Đã trả giường",
  cancelled: "Đã hủy",
};
const INVOICE_STATUS: Record<string, string> = {
  open: "Chưa thanh toán",
  partial: "Thanh toán một phần",
  paid: "Đã thanh toán",
};
const ROOM_TYPE: Record<string, string> = {
  any: "Không yêu cầu",
  standard: "Tiêu chuẩn",
  private: "Phòng riêng",
  accessible: "Hỗ trợ tiếp cận",
};

function Row({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className="grid grid-cols-[150px_minmax(0,1fr)] gap-3 border-b border-border/60 py-2 text-sm last:border-b-0">
      <dt className="font-semibold text-muted">{label}</dt>
      <dd className="font-semibold text-fg">{value || "—"}</dd>
    </div>
  );
}

function Section({
  icon,
  title,
  children,
}: {
  icon: React.ReactNode;
  title: string;
  children: React.ReactNode;
}) {
  return (
    <section className="rounded-3xl border border-border bg-surface p-5 shadow-xs sm:p-6 print:border-0 print:shadow-none">
      <h2 className="mb-3 flex items-center gap-2 text-base font-extrabold text-fg">
        {icon}
        {title}
      </h2>
      {children}
    </section>
  );
}

function ContractContent() {
  const params = useParams<{ id: string }>();
  const id = Number(params.id);
  const { user, loadingUser } = useMainShell();
  const [contract, setContract] = useState<ResidenceContractDetail | null>(null);
  const [error, setError] = useState("");

  useEffect(() => {
    if (loadingUser || !user) return;
    if (!Number.isSafeInteger(id) || id <= 0) return;
    let active = true;
    getResidenceContractDetail(id, user)
      .then((result) => {
        if (active) setContract(result);
      })
      .catch((cause: unknown) => {
        if (active) {
          setError(
            cause instanceof Error ? cause.message : "Không tải được hợp đồng.",
          );
        }
      });
    return () => {
      active = false;
    };
  }, [id, user, loadingUser]);

  const invalidId = !Number.isSafeInteger(id) || id <= 0;
  const shownError = invalidId ? "Mã hợp đồng không hợp lệ." : error;

  return (
    <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
      <div className="mb-5 flex flex-wrap items-center justify-between gap-3 print:hidden">
        <Link
          href="/residence"
          className="inline-flex items-center gap-1.5 text-sm font-bold text-muted hover:text-primary"
        >
          <ArrowLeft className="h-4 w-4" />
          Về hồ sơ lưu trú
        </Link>
        {contract && (
          <button
            type="button"
            onClick={() => window.print()}
            className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-border px-3 py-2 text-sm font-bold text-fg hover:bg-surface-2"
          >
            <Printer className="h-4 w-4" />
            In / lưu PDF
          </button>
        )}
      </div>

      {!user && !loadingUser ? (
        <p className="rounded-2xl border border-border bg-surface p-6 text-center text-sm text-muted">
          Vui lòng <Link href="/login" className="font-bold text-primary">đăng nhập</Link> để xem hợp đồng của bạn.
        </p>
      ) : shownError ? (
        <p
          role="alert"
          className="rounded-2xl border border-rose-500/30 bg-rose-500/10 p-6 text-center text-sm font-semibold text-rose-600"
        >
          {shownError}
        </p>
      ) : !contract ? (
        <p className="p-10 text-center text-sm text-muted">Đang tải hợp đồng…</p>
      ) : (
        <div className="space-y-5" data-testid="contract-detail">
          <header className="rounded-3xl border border-emerald-500/25 bg-linear-to-br from-emerald-600 to-teal-600 p-6 text-white shadow-lg print:bg-none print:text-black">
            <p className="text-xs font-extrabold tracking-wider uppercase opacity-80">
              Hợp đồng lưu trú ký túc xá
            </p>
            <h1 className="mt-1 text-2xl font-black">{contract.contractNumber}</h1>
            <p className="mt-1 text-sm opacity-90">
              Hiệu lực {formatIsoDateVi(contract.startDate)} –{" "}
              {formatIsoDateVi(contract.endDate)} ·{" "}
              {CONTRACT_STATUS[contract.status] ?? contract.status}
            </p>
            <p
              data-testid="contract-readonly"
              className="mt-3 inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-bold"
            >
              <Lock className="h-3.5 w-3.5" />
              Chỉ xem — mọi thay đổi do Ban quản lý KTX thực hiện
            </p>
          </header>

          <Section
            icon={<UserRound className="h-4 w-4 text-emerald-600" />}
            title="Bên lưu trú (người ký)"
          >
            <dl>
              <Row label="Họ tên" value={contract.studentName} />
              <Row label="Mã số sinh viên" value={contract.studentNumber} />
              <Row label="Trường" value={contract.university} />
              <Row label="Email" value={contract.studentEmail} />
              <Row label="Điện thoại" value={contract.studentPhone} />
            </dl>
          </Section>

          <Section
            icon={<FileText className="h-4 w-4 text-emerald-600" />}
            title="Thông tin hợp đồng"
          >
            <dl>
              <Row label="Số hợp đồng" value={contract.contractNumber} />
              <Row label="Theo hồ sơ" value={contract.applicationNumber} />
              <Row
                label="Thời hạn"
                value={`${formatIsoDateVi(contract.startDate)} – ${formatIsoDateVi(contract.endDate)}`}
              />
              <Row
                label="Loại phòng đăng ký"
                value={ROOM_TYPE[contract.preferredRoomType] ?? contract.preferredRoomType}
              />
              <Row label="Ngày nộp hồ sơ" value={formatIsoDateVi(contract.appliedAt)} />
              <Row
                label="Ngày duyệt"
                value={contract.reviewedAt ? formatIsoDateVi(contract.reviewedAt) : null}
              />
              <Row label="Cán bộ duyệt" value={contract.reviewerName} />
              <Row label="Ghi chú xét duyệt" value={contract.decisionNote} />
            </dl>
          </Section>

          <Section
            icon={<BedDouble className="h-4 w-4 text-emerald-600" />}
            title="Thông tin lưu trú (phòng / giường)"
          >
            {contract.allocations.length === 0 ? (
              <p className="text-sm text-muted">
                Ban quản lý chưa xếp phòng cho hợp đồng này.
              </p>
            ) : (
              <ul className="space-y-2" data-testid="contract-allocations">
                {contract.allocations.map((a, index) => (
                  <li
                    key={`${a.startDate}-${index}`}
                    className="rounded-2xl border border-border bg-bg p-3 text-sm"
                  >
                    <p className="font-extrabold text-fg">
                      {a.buildingName} ({a.buildingCode}) · Tầng {a.floorNumber} ·
                      Phòng {a.roomNumber} · Giường {a.bedNumber}
                    </p>
                    <p className="mt-0.5 text-xs text-muted">
                      {formatIsoDateVi(a.startDate)} – {formatIsoDateVi(a.endDate)} ·{" "}
                      {ALLOCATION_STATUS[a.status] ?? a.status}
                      {a.buildingAddress ? ` · ${a.buildingAddress}` : ""}
                    </p>
                  </li>
                ))}
              </ul>
            )}
          </Section>

          <Section
            icon={<Receipt className="h-4 w-4 text-emerald-600" />}
            title="Hóa đơn theo hợp đồng"
          >
            {contract.invoices.length === 0 ? (
              <p className="text-sm text-muted">Chưa có hóa đơn.</p>
            ) : (
              <ul className="divide-y divide-border/60 text-sm">
                {contract.invoices.map((inv) => (
                  <li
                    key={inv.invoiceNumber}
                    className="flex flex-wrap items-center justify-between gap-2 py-2"
                  >
                    <span>
                      <span className="font-bold text-fg">{inv.invoiceNumber}</span>{" "}
                      <span className="text-muted">· {inv.description}</span>
                    </span>
                    <span className="font-semibold">
                      {formatVnd(Number(inv.totalAmount))} ·{" "}
                      {INVOICE_STATUS[inv.status] ?? inv.status}
                    </span>
                  </li>
                ))}
              </ul>
            )}
            <Link
              href="/residence/finance"
              className="mt-3 inline-block text-xs font-bold text-primary hover:underline print:hidden"
            >
              Xem & thanh toán ở mục Hóa đơn & Phí →
            </Link>
          </Section>

          <p className="text-center text-xs text-muted">
            Sinh viên có nghĩa vụ chấp hành Nội quy KTX trong suốt thời hạn hợp đồng
            (xem mục{" "}
            <Link href="/residence/announcements" className="font-bold text-primary">
              Thông báo & Nội quy
            </Link>
            ). Muốn điều chỉnh thông tin, vui lòng gửi yêu cầu tới Ban quản lý.
          </p>
        </div>
      )}
    </div>
  );
}

export default function ResidenceContractPage() {
  return (
    <Suspense
      fallback={
        <div className="mx-auto max-w-4xl px-4 py-14 text-center text-muted">
          Đang tải hợp đồng...
        </div>
      }
    >
      <MainShell>
        <ContractContent />
      </MainShell>
    </Suspense>
  );
}
