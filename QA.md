# Frontend MVP verification

Verified on 14 September 2026 with the production Next.js build on Windows.

## Completed checks

- `npm run lint`: passed with zero lint warnings.
- `npm run build`: passed; Next.js 16.3.5 and TypeScript compilation succeeded.
- `npm run test:e2e` with `PLAYWRIGHT_CHANNEL=msedge`: **5 test groups passed** against the unchanged Laravel API, using an isolated SQLite integration database.
- Real API flows: catalog search, category filtering, pagination, empty results, product detail, variant/addon prices, registration, login, logout, invalid credentials, expired session, origin rejection and the existing `per_page` validation contract.
- Session checks: production cookie is HttpOnly/Secure/SameSite=Lax; no token in browser-readable cookies, localStorage or the adapter's login response; cookie is removed on logout.
- Automated axe checks reported no WCAG A/AA violations on home, catalog, product, login, register and authenticated profile; dark catalog checked too.
- Public pages had no browser console errors or page/runtime errors during the successful navigation checks. The invalid-credential test deliberately receives Laravel's HTTP 422 response.
- No horizontal overflow at 320, 375, 768, 1024 or 1440 CSS pixels on the five public pages.
- Keyboard skip link, mobile menu, theme persistence and reduced-motion behavior passed. Catalog text enlargement was checked at 100%, 125%, 150% and 200%.
- Desktop homepage screenshot visually inspected for spacing, typography and layout. QA products are clearly labeled and exist only in the isolated database; no test content is bundled into the storefront.
- `git diff --name-only` remained empty for tracked files; the only new application directory is `frontend/`.

## What this does not establish

This is not a physical low-end phone benchmark, an actual browser-zoom audit on every route, a screen-reader certification, or a Safari/Firefox validation. Real photography and the production media host still need deployment verification. Core Web Vitals have not been measured against production traffic.

Next.js printed a server-side `destination stream closed early` diagnostic when the test rapidly navigated/reloaded during a streamed response. It did not surface as a browser error or affect assertions. Node's test-runner color-environment warning is also unrelated to the UI.

See README.md for production environment settings, cookie lifetime, trusted ingress/rate-limit considerations, and deliberate cart/checkout limitations.
