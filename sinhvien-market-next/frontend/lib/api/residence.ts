import { USE_MOCK } from "@/lib/config";
import { ApiError, type AuthUser } from "./types";
import { apiRequest } from "./client";
import { getOwnProfile } from "./profile";

export interface StudentDormProfile {
  userId: number;
  name: string;
  email: string;
  phone: string;
  studentNumber: string;
  university: string;
  faculty: string;
  program: string;
  academicYear: string;
  dateOfBirth: string | null;
  emergencyContactName: string;
  emergencyContactPhone: string;
}

export interface ResidenceApplication {
  id: number;
  contractId?: number | null;
  applicationNumber: string;
  studentName: string;
  studentEmail: string;
  studentNumber: string;
  university: string;
  startDate: string;
  endDate: string;
  preferredRoomType: "any" | "standard" | "private" | "accessible";
  note: string | null;
  status: "submitted" | "under_review" | "approved" | "rejected" | "withdrawn";
  decisionNote: string | null;
  createdAt: string;
  contractNumber: string | null;
  contractStatus: "pending_assignment" | "active" | "expired" | "terminated" | null;
}

export interface ResidenceContract {
  id: number;
  contractNumber: string;
  applicationNumber: string;
  studentName: string;
  studentNumber: string;
  startDate: string;
  endDate: string;
  status: "pending_assignment" | "active" | "expired" | "terminated";
}

export interface AssignableResidenceRole {
  key: "dorm_manager" | "service_staff" | "tenant";
  name: string;
}

interface MockResidenceStore {
  profiles: Record<string, StudentDormProfile>;
  applications: ResidenceApplication[];
}

const STORAGE_KEY = "svm_mock_residence_v1";

function readStore(): MockResidenceStore {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    const value = raw ? (JSON.parse(raw) as Partial<MockResidenceStore>) : {};
    return { profiles: value.profiles ?? {}, applications: value.applications ?? [] };
  } catch {
    throw new ApiError("UNKNOWN", "Không đọc được dữ liệu lưu trú xem thử.", {
      status: 500,
    });
  }
}

function writeStore(store: MockResidenceStore): void {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(store));
  } catch {
    throw new ApiError("UNKNOWN", "Không lưu được dữ liệu lưu trú xem thử.", {
      status: 500,
    });
  }
}

export async function getStudentDormProfile(
  user: AuthUser,
): Promise<StudentDormProfile> {
  if (!USE_MOCK) return apiRequest<StudentDormProfile>("/student/profile");
  const store = readStore();
  if (store.profiles[String(user.id)]) return store.profiles[String(user.id)];
  const profile = await getOwnProfile(user);
  return {
    userId: user.id,
    name: profile.name,
    email: profile.email,
    phone: profile.phone,
    studentNumber: profile.studentId,
    university: profile.university,
    faculty: "",
    program: "",
    academicYear: "",
    dateOfBirth: null,
    emergencyContactName: "",
    emergencyContactPhone: "",
  };
}

export async function updateStudentDormProfile(
  user: AuthUser,
  input: Omit<StudentDormProfile, "userId" | "email">,
): Promise<StudentDormProfile> {
  if (!USE_MOCK) {
    return apiRequest<StudentDormProfile>("/student/profile", {
      method: "PUT",
      body: input,
    });
  }
  const profile: StudentDormProfile = {
    ...input,
    userId: user.id,
    email: user.email,
  };
  const store = readStore();
  store.profiles[String(user.id)] = profile;
  writeStore(store);
  return profile;
}

export async function getResidenceApplications(
  user?: AuthUser,
): Promise<ResidenceApplication[]> {
  if (!USE_MOCK) return apiRequest<ResidenceApplication[]>("/residence/applications");
  if (!user) return [];
  return readStore().applications.filter((application) =>
    application.studentEmail === user.email,
  );
}

export async function submitResidenceApplication(
  input: Pick<
    ResidenceApplication,
    "startDate" | "endDate" | "preferredRoomType" | "note"
  >,
  user: AuthUser,
): Promise<ResidenceApplication> {
  if (!USE_MOCK) {
    return apiRequest<ResidenceApplication>("/residence/applications", {
      method: "POST",
      body: input,
    });
  }
  const profile = await getStudentDormProfile(user);
  if (!profile.studentNumber.trim() || !profile.university.trim()) {
    throw new ApiError(
      "PROFILE_INCOMPLETE",
      "Vui lòng cập nhật mã số sinh viên và trường học trước khi đăng ký lưu trú.",
      { status: 409 },
    );
  }
  const store = readStore();
  const pendingOne = store.applications.find(
    (application) =>
      application.studentEmail === user.email &&
      ["submitted", "under_review"].includes(application.status),
  );
  if (
    pendingOne &&
    !(pendingOne.startDate <= input.endDate && pendingOne.endDate >= input.startDate)
  ) {
    throw new ApiError(
      "PENDING_APPLICATION",
      `Bạn đang có hồ sơ ${pendingOne.applicationNumber} chờ xét duyệt. Mỗi lần chỉ gửi một hồ sơ.`,
      { status: 409 },
    );
  }
  const overlaps = store.applications.some(
    (application) =>
      application.studentEmail === user.email &&
      ["submitted", "under_review", "approved"].includes(application.status) &&
      application.startDate <= input.endDate &&
      application.endDate >= input.startDate,
  );
  if (overlaps) {
    throw new ApiError("APPLICATION_OVERLAP", "Thời gian đăng ký bị trùng.", {
      status: 409,
    });
  }
  const application: ResidenceApplication = {
    ...input,
    id: Date.now(),
    applicationNumber: `KTX-DEMO-${Date.now()}`,
    studentName: profile.name,
    studentEmail: profile.email,
    studentNumber: profile.studentNumber,
    university: profile.university,
    status: "submitted",
    decisionNote: null,
    createdAt: new Date().toISOString(),
    contractNumber: null,
    contractStatus: null,
  };
  store.applications = [application, ...store.applications];
  writeStore(store);
  return application;
}

export async function getResidenceContracts(
  user?: AuthUser,
): Promise<ResidenceContract[]> {
  if (!USE_MOCK) return apiRequest<ResidenceContract[]>("/residence/contracts");
  if (!user) return [];
  return readStore().applications
    .filter(
      (application) =>
        application.studentEmail === user.email && application.contractNumber,
    )
    .map((application) => ({
      id: application.id,
      contractNumber: application.contractNumber as string,
      applicationNumber: application.applicationNumber,
      studentName: application.studentName,
      studentNumber: application.studentNumber,
      startDate: application.startDate,
      endDate: application.endDate,
      status: application.contractStatus ?? "pending_assignment",
    }));
}

export interface ResidenceStayStatus {
  currentContract: {
    id: number;
    contractNumber: string;
    startDate: string;
    endDate: string;
    status: "pending_assignment" | "active";
  } | null;
  pendingApplication: {
    applicationNumber: string;
    startDate: string;
    endDate: string;
    status: "submitted" | "under_review";
  } | null;
  /** First day an extension may start (day after the current stay ends). */
  extensionFrom: string | null;
}

/** Current stay + pending application, so the form can offer a safe extension. */
export async function getResidenceStayStatus(
  user?: AuthUser,
): Promise<ResidenceStayStatus> {
  if (!USE_MOCK) return apiRequest<ResidenceStayStatus>("/residence/stay-status");
  const mine = user
    ? readStore().applications.filter((a) => a.studentEmail === user.email)
    : [];
  const granted = mine
    .filter((a) => a.status === "approved")
    .sort((a, b) => b.endDate.localeCompare(a.endDate))[0];
  const pending = mine.find(
    (a) => a.status === "submitted" || a.status === "under_review",
  );
  let extensionFrom: string | null = null;
  if (granted) {
    const d = new Date(`${granted.endDate}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() + 1);
    extensionFrom = d.toISOString().slice(0, 10);
  }
  return {
    currentContract: granted
      ? {
          id: granted.id,
          contractNumber: granted.contractNumber ?? granted.applicationNumber,
          startDate: granted.startDate,
          endDate: granted.endDate,
          status: "pending_assignment",
        }
      : null,
    pendingApplication: pending
      ? {
          applicationNumber: pending.applicationNumber,
          startDate: pending.startDate,
          endDate: pending.endDate,
          status: pending.status as "submitted" | "under_review",
        }
      : null,
    extensionFrom,
  };
}

export interface ResidenceContractDetail {
  id: number;
  contractNumber: string;
  startDate: string;
  endDate: string;
  status: ResidenceContract["status"];
  createdAt: string;
  applicationNumber: string;
  preferredRoomType: ResidenceApplication["preferredRoomType"];
  applicationNote: string | null;
  appliedAt: string;
  reviewedAt: string | null;
  decisionNote: string | null;
  reviewerName: string | null;
  studentName: string;
  studentEmail: string;
  studentPhone: string | null;
  studentNumber: string | null;
  university: string | null;
  allocations: Array<{
    startDate: string;
    endDate: string;
    status: "active" | "transferred" | "completed" | "cancelled";
    buildingCode: string;
    buildingName: string;
    buildingAddress: string | null;
    floorNumber: number;
    roomNumber: string;
    roomType: string;
    bedNumber: string;
  }>;
  invoices: Array<{
    invoiceNumber: string;
    description: string;
    issuedAt: string;
    dueDate: string;
    totalAmount: string | number;
    status: "open" | "partial" | "paid" | "void";
  }>;
}

/** Read-only contract for the student who signed it. */
export async function getResidenceContractDetail(
  id: number,
  user?: AuthUser,
): Promise<ResidenceContractDetail> {
  if (!USE_MOCK) {
    return apiRequest<ResidenceContractDetail>(`/residence/contracts/${id}`);
  }
  const contract = (await getResidenceContracts(user)).find((c) => c.id === id);
  if (!contract) {
    throw new ApiError("NOT_FOUND", "Không tìm thấy hợp đồng lưu trú của bạn.", {
      status: 404,
    });
  }
  return {
    ...contract,
    createdAt: contract.startDate,
    preferredRoomType: "any",
    applicationNote: null,
    appliedAt: contract.startDate,
    reviewedAt: null,
    decisionNote: null,
    reviewerName: null,
    studentEmail: user?.email ?? "",
    studentPhone: null,
    university: null,
    allocations: [],
    invoices: [],
  };
}

export async function getAdminResidenceApplications(): Promise<
  ResidenceApplication[]
> {
  if (!USE_MOCK) {
    return apiRequest<ResidenceApplication[]>("/admin/residence/applications");
  }
  return readStore().applications;
}

export async function reviewResidenceApplication(
  id: number,
  decision: "under_review" | "approve" | "reject",
  note: string,
): Promise<ResidenceApplication> {
  if (!USE_MOCK) {
    return apiRequest<ResidenceApplication>(
      `/admin/residence/applications/${id}/review`,
      { method: "POST", body: { decision, note } },
    );
  }
  const store = readStore();
  const current = store.applications.find((application) => application.id === id);
  if (!current) {
    throw new ApiError("NOT_FOUND", "Không tìm thấy hồ sơ lưu trú.", {
      status: 404,
    });
  }
  if (!["submitted", "under_review"].includes(current.status)) {
    throw new ApiError("INVALID_STATE_TRANSITION", "Hồ sơ đã được xử lý.", {
      status: 409,
    });
  }
  const updated: ResidenceApplication = {
    ...current,
    status:
      decision === "approve"
        ? "approved"
        : decision === "reject"
          ? "rejected"
          : "under_review",
    decisionNote: note || null,
    contractNumber:
      decision === "approve"
        ? `HD-DEMO-${current.id}`
        : current.contractNumber,
    contractStatus:
      decision === "approve"
        ? "pending_assignment"
        : current.contractStatus,
  };
  store.applications = store.applications.map((application) =>
    application.id === id ? updated : application,
  );
  writeStore(store);
  return updated;
}

export async function getAssignableResidenceRoles(): Promise<
  AssignableResidenceRole[]
> {
  if (!USE_MOCK) {
    return apiRequest<AssignableResidenceRole[]>("/admin/roles");
  }
  return [
    { key: "dorm_manager", name: "Ban quản lý KTX" },
    { key: "service_staff", name: "Nhân viên dịch vụ" },
    { key: "tenant", name: "Đối tác / người thuê mặt bằng" },
  ];
}

export async function assignResidenceRole(
  userId: number,
  roleKey: AssignableResidenceRole["key"],
): Promise<void> {
  if (!USE_MOCK) {
    await apiRequest<{ userId: number; roleKey: string }>(
      `/admin/users/${userId}/roles`,
      { method: "POST", body: { roleKey } },
    );
  }
}
