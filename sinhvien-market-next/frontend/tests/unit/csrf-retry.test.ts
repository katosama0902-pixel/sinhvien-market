import { afterEach, describe, expect, it, vi } from "vitest";
import { apiRequest, resetCsrfToken } from "@/lib/api/client";
import { ApiError } from "@/lib/api/types";

function json(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

const csrfError = {
  success: false,
  error: { code: "INVALID_CSRF", message: "Token bảo mật không hợp lệ hoặc đã hết hạn." },
};

describe("CSRF token after the PHP session changed", () => {
  afterEach(() => {
    vi.unstubAllGlobals();
    resetCsrfToken();
  });

  it("fetches a new token and resends the request once", async () => {
    const tokens = ["old-token", "new-token"];
    const sentTokens: (string | null)[] = [];
    const fetchMock = vi.fn(async (url: string, init?: RequestInit) => {
      if (url.endsWith("/auth/csrf")) {
        return json(200, { success: true, data: { token: tokens.shift() } });
      }
      const sent = new Headers(init?.headers).get("X-CSRF-Token");
      sentTokens.push(sent);
      return sent === "new-token"
        ? json(200, { success: true, data: { ok: true } })
        : json(403, csrfError);
    });
    vi.stubGlobal("fetch", fetchMock);

    await expect(
      apiRequest<{ ok: boolean }>("/auth/login", { method: "POST", body: { email: "a@b.c" } }),
    ).resolves.toEqual({ ok: true });
    expect(sentTokens).toEqual(["old-token", "new-token"]);
  });

  it("gives up after one retry so a real CSRF failure still surfaces", async () => {
    let posts = 0;
    vi.stubGlobal(
      "fetch",
      vi.fn(async (url: string) => {
        if (url.endsWith("/auth/csrf")) return json(200, { success: true, data: { token: "t" } });
        posts += 1;
        return json(403, csrfError);
      }),
    );

    await expect(apiRequest("/auth/login", { method: "POST", body: {} })).rejects.toMatchObject({
      code: "INVALID_CSRF",
    } satisfies Partial<ApiError>);
    expect(posts).toBe(2);
  });
});
