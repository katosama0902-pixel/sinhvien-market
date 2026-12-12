import { NextResponse, type NextRequest } from "next/server";

/**
 * Login entry points.
 *
 * - The old portal chooser (/login-role) is gone: everyone lands on the student
 *   login (/login); old bookmarks are redirected there.
 * - The admin / KTX-staff login is not linked anywhere. It is served only at the
 *   secret path in ADMIN_LOGIN_PATH (e.g. "/noi-bo-3f9k2"), which internal staff
 *   receive privately; /admin-login itself then answers 404. When the variable is
 *   not set (local development, mock mode, automated tests) /admin-login works as
 *   before.
 *
 * The secret path only hides the form. The API still checks the account's role on
 * every admin request, so knowing the path gives no extra rights.
 */

const ADMIN_PAGE = "/admin-login";

function secretAdminPath(): string | null {
  const raw = (process.env.ADMIN_LOGIN_PATH ?? "").trim();
  if (!raw) return null;
  const path = raw.startsWith("/") ? raw : `/${raw}`;
  const clean = path.replace(/\/+$/, "");
  return clean && clean !== ADMIN_PAGE ? clean : null;
}

export function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;

  if (pathname === "/login-role") {
    const url = request.nextUrl.clone();
    url.pathname = "/login";
    return NextResponse.redirect(url, 308);
  }

  const secret = secretAdminPath();
  if (!secret) return NextResponse.next();

  if (pathname === secret) {
    const url = request.nextUrl.clone();
    url.pathname = ADMIN_PAGE;
    // Keep the secret URL in the address bar; tell search engines to stay away.
    const response = NextResponse.rewrite(url);
    response.headers.set("X-Robots-Tag", "noindex, nofollow");
    response.headers.set("Cache-Control", "no-store");
    return response;
  }

  if (pathname === ADMIN_PAGE) {
    const url = request.nextUrl.clone();
    url.pathname = "/_khong-ton-tai";
    return NextResponse.rewrite(url, { status: 404 });
  }

  return NextResponse.next();
}

export const config = {
  // Page routes only: skip API proxying, Next internals and image endpoints.
  matcher: [
    "/((?!api/|_next/|favicon.ico|products/image|users/avatar|banners/image|giveaways/image|transactions/proof).*)",
  ],
};
