/**
 * Pages where the user is in the middle of something that needs full attention
 * (paying, chatting, signing in): no floating assistant, no event banner there.
 */
export function isFocusRoute(pathname: string): boolean {
  return (
    pathname.startsWith("/chat") ||
    /^\/transactions\/[^/]+\/payment(\/|$)/.test(pathname) ||
    pathname.startsWith("/login") ||
    pathname.startsWith("/register") ||
    pathname.startsWith("/verify-otp") ||
    pathname.startsWith("/admin")
  );
}
