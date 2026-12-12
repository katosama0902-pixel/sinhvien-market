/**
 * The admin / KTX-staff login lives at a private path (ADMIN_LOGIN_PATH, see
 * proxy.ts) that the browser bundle must not contain. When staff open that page we
 * remember the address for this tab only, so "back to login" links and expired
 * admin sessions can return there; otherwise they fall back to the student login.
 */
const KEY = "svm_admin_entry";

export function rememberAdminEntry(path: string): void {
  try {
    window.sessionStorage.setItem(KEY, path);
  } catch {
    /* storage disabled */
  }
}

export function adminEntryPath(): string {
  try {
    return window.sessionStorage.getItem(KEY) || "/login";
  } catch {
    return "/login";
  }
}
