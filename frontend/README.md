# The Master Bakery storefront

A standalone Next.js customer frontend for the existing Laravel `/api/v1` API. All application changes are contained in `frontend/`. There are no Laravel source changes, production fixtures, mock endpoints, or fallback product data.

## Start locally

Requirements: Node.js 22.20+ and npm; a running Laravel API with its normal migrations, roles, and public storage configured.

```powershell
cd frontend
npm ci
Copy-Item .env.example .env.local
# Set LARAVEL_API_URL and MEDIA_ORIGINS to your actual Laravel deployment.
npm run dev
```

Open `http://localhost:3000`. The defaults expect Laravel at `http://127.0.0.1:8000/api/v1`. No browser CORS change is needed: Next.js talks to Laravel on the server. An unavailable API produces a visible error; an empty catalog produces an empty state.

For local images from a private/loopback Laravel host, set `ALLOW_LOCAL_MEDIA=true` **only in local development** and list the actual media origins in `MEDIA_ORIGINS`. In production leave it false. Missing or inaccessible photos use a clearly labeled, dimensionally stable placeholder. Image URLs are used exactly as returned by Laravel, so its public storage URL must be reachable from the Next.js host. Restart/rebuild after changing media configuration.

## Architecture

- `src/app`: App Router pages, route loading/error boundaries, metadata and a narrow same-origin API adapter.
- `src/features/auth`: native, accessible forms and account/session lifecycle.
- `src/features/catalog`: URL-based search/filter/pagination and local variant/addon selection.
- `src/components`: shared Button, Input, Modal (native dialog), Toast, Skeleton, ProductCard, ProductGallery, Pagination, EmptyState, ErrorState and LoadingState, plus the site shell.
- `src/lib/contracts.ts`: TypeScript descriptions of the existing Laravel resources.
- `src/lib/api.ts`: typed fetch abstraction and structured Laravel validation errors.
- `src/lib/server-api.ts`: server-only upstream transport with a timeout.
- TanStack Query owns server state and cancellation. Zustand owns transient UI feedback only. Selection state is scoped to the product page; filter state lives in the URL.

Installed stable versions are pinned in `package.json` and `package-lock.json`, including Next.js 16.3.5, React 19.3, Tailwind 4, TanStack Query 5 and Zustand 5.

## Pages and API mapping

| Page | Existing Laravel endpoints | Behavior |
| --- | --- | --- |
| `/` | `GET /products?featured=1&per_page=4` | Compact editorial storefront, actual featured products |
| `/products` | `GET /categories`, `GET /products` | Search (max 100), category, 12 per page, URL state, loading/empty/error states |
| `/products/[slug]` | `GET /products/{slug}` | Ordered images, description, active variants/addons, server prices and stock |
| `/login` | `POST /auth/login` | Validation errors, submit lock, preserved input |
| `/register` | `POST /auth/register` | Name/email/optional phone/password confirmation |
| `/profile` | `GET /auth/me`, `POST /auth/logout` | Server-side access check, client revalidation, logout cleanup |

The frontend uses `/api/store/*` as its own adapter. Public payloads and validation statuses are forwarded from the existing API. On login/register, the adapter stores `data.token` in an HttpOnly cookie and sends only `data.user` to the browser. **The Laravel contract itself is unchanged.** No cart, order, or admin mutations are exposed by the adapter.

## Session security and deployment

- Deploy this as a Node.js Next.js application, not a static export. Use HTTPS and set `APP_ORIGIN` to the exact public origin, with no trailing slash.
- `LARAVEL_API_URL` is server-only. Use an internal trusted endpoint or HTTPS in production.
- Production tokens use a host-only `__Host-master_session` cookie: HttpOnly, Secure, SameSite=Lax, Path=/. Tokens never enter localStorage, Zustand, query data, or browser-readable responses.
- POST requests require matching Origin, non-cross-site Fetch Metadata, and JSON. Only explicit catalog/auth routes are allowed. Responses are private/no-store. Raw upstream server errors are not exposed.
- The cookie lifetime defaults to 24 hours and can be shortened with `SESSION_MAX_AGE_SECONDS`; keep it no longer than Laravel's configured token expiration. Laravel remains the authority on token validity.
- `/profile` checks the token server-side and revalidates after mount, tab focus and reconnection. Invalid sessions redirect to sign-in; logout clears query state and navigates fully to discard client route state. Cross-tab account changes are broadcast.
- An offline browser cannot clear an HttpOnly cookie itself, so logout asks the customer to reconnect instead of falsely reporting success. When the adapter is reachable but Laravel logout fails, the local cookie is cleared and the lack of confirmed server revocation is reported.
- Configure ingress rate limiting and review real client IP forwarding with your infrastructure: by default Laravel sees the Next.js server IP. This adapter deliberately does not trust arbitrary browser-supplied forwarding headers. Laravel's IP-based registration limits may be shared by customers behind that proxy until the trusted ingress is configured.
- The baseline CSP forbids framing, plugins and off-origin forms; a stricter nonce-based script policy is a deployment follow-up. Never put credentials in a `NEXT_PUBLIC_*` environment variable.

## Performance and accessibility

Server-rendered catalog content and route-level splitting; no web-font downloads, animation packages, icon library, polling, or infinite growing list. Search submits deliberately rather than requesting every keystroke. Query caching is bounded, auth mutations never retry automatically, and network errors offer explicit recovery.

`next/image` reserves image dimensions, generates responsive WebP sizes, lazy-loads below-the-fold images and preloads only leading/product-detail images. System fonts avoid font layout shifts. Skeletons use static fills with no animation overhead.

Semantic landmarks, skip link, native controls, field-associated errors, focus outlines, touch-sized buttons, named navigation, error/status announcements, radio-group selection and native dialog focus behavior. Device/light/dark themes are available in the footer; only the theme preference uses localStorage. The theme is applied before paint. Non-essential transitions are removed with `prefers-reduced-motion`. Zoom is never disabled.

## Quality checks

```powershell
npm run lint
npm run build
npx playwright install chromium
npm run test:e2e
```

The E2E suite starts the **unchanged Laravel API** on port 8011 and the production frontend on port 3000. It creates an isolated SQLite database at `.runtime/e2e.sqlite`, with explicitly labeled QA rows. A guard prevents the fixture script from using another database. It never seeds the real application database or intercepts API responses. PHP and the existing backend `vendor/` installation are required. These ports must be free.

To use an installed Edge browser instead of the Playwright download:

```powershell
$env:PLAYWRIGHT_CHANNEL = 'msedge'
npm run test:e2e
```

The suite covers real catalog queries, selection pricing, auth success/validation/logout, cookie flags, expired sessions, origin protection, accessibility scans, runtime/console errors, target widths, keyboard navigation, reduced motion, theme persistence and text enlargement. Test artifacts are ignored by Git.

## Deliberate MVP limits

- Cart and checkout are future work. Product selection is ready to submit variant/addon IDs and quantities later; it never represents a confirmed order price. The ordering button explains its unavailable state.
- Profile editing, password recovery, address management, order history and social authentication have no UI in this scope.
- Prices use IDR by default (`NEXT_PUBLIC_CURRENCY`). Product resources have no currency field; keep this aligned with the backend currency configuration.
- Customer-facing text is English. Indonesian localization can be added without changing the API layer.
- Real catalog content, photography, policies and contact details must be supplied by the business; no claims, testimonials or store contact details have been invented.
- Automated browser checks are not a full assistive-technology or physical-device audit, nor a measured Core Web Vitals guarantee. Safari/Firefox and actual low-end phone/network testing remain deployment QA.
