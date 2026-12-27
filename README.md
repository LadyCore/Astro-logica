# Astro-lógica

Premium PHP astrology web app. Public **Cielo del día (Hoy)** page with FreeAstroAPI-backed `AstroService` (mock fallback without API key).

## Visual direction

Dark cosmic UI, gold accents, mystic-woman illustration on the left, content on the right. Tagline: **Con los Pies en la Tierra y el Corazón en las Estrellas**.

## Quick start

```bash
cd astro-logica
cp .env.example .env
php -S 127.0.0.1:8080 -t public public/router.php
```

Open http://127.0.0.1:8080/hoy

## Env / API key

Copy `.env.example` → `.env` (gitignored) and set **server-side only**:

```bash
FREE_ASTRO_API_KEY=tu_api_key_aqui
```

| Variable | Purpose |
| --- | --- |
| `FREE_ASTRO_API_KEY` | Preferred FreeAstroAPI key (sent as `x-api-key`) |
| `FREEASTROAPI_KEY` / `FREEASTRO_API_KEY` | Aliases |
| `FREEASTROAPI_BASE_URL` | Default `https://api.freeastroapi.com` |

Never put the key in browser / `NEXT_PUBLIC_*` / client JS. Docs map: https://www.freeastroapi.com/llms.txt — Cielo del día uses `POST /api/v1/ephemeris/calculate`. Empty key → local mock + **Datos demo · sin API key**.

## Chat pack (Mercado Pago Checkout Pro)

When the **1 free** chat query for a person is used up, the answer stays readable. The dismissible page popup offering a **+3 pack** via Mercado Pago opens only when the person tries to send another question (not buried in the chat transcript). The buyer pays in Checkout Pro; a webhook (and the return URL as backup) credits the same name-scoped paid store. After the paid pack is exhausted, another popup invites a review on **Sobre Astro-lógica**. No bank-transfer codes in the buyer UI.

| Variable | Purpose |
| --- | --- |
| `MP_ACCESS_TOKEN` | Mercado Pago access token (test or production). Required for checkout. |
| `MP_PUBLIC_KEY` | Public key (optional; reserved if the front needs it later) |
| `MP_WEBHOOK_SECRET` | Optional secret to validate `x-signature` on webhooks |
| `UNLOCK_TOKEN` | Emergency admin key for `/admin/desbloquear` (never commit the real value) |
| `PACK_CONTACT_EMAIL` | Default `astro.logica.uge@gmail.com` (support copy only) |
| `FEEDBACK_TO_EMAIL` | Inbox for visitor bug/suggestion form (default = `PACK_CONTACT_EMAIL`) |
| `MAIL_DRIVER` / `MAIL_MAILER` | `mail` (PHP `mail()`), `smtp`, or `log` (local file sink) |
| `MAIL_HOST` / `MAIL_PORT` / `MAIL_USERNAME` / `MAIL_PASSWORD` / `MAIL_ENCRYPTION` | Hostinger SMTP when `MAIL_DRIVER=smtp` (e.g. `smtp.hostinger.com`, `465`+`ssl` or `587`+`tls`) |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | From header for feedback emails |
| `PACK_PRICE_USD` | Required anchor (default `1.25`). Charged ARS = `round(dólar oficial × USD)` |
| `PACK_PRICE_ARS` | Optional fallback only if FX fetch + cache both fail (default `2050`) |
| `PACK_FX_CACHE_SECONDS` | FX cache TTL for dolarapi.com oficial (default `1800` = 30 min) |
| `PACK_CURRENCY` | Default `ARS` |
| `PACK_QUERIES` | Queries granted per paid pack (default `3`) |

If `MP_ACCESS_TOKEN` is missing, the chat and the **Productos** page show **pago no disponible** instead of crashing.

Paid packs are listed at `/productos` (nav **Productos**): chat pack +3 and one extra personalized-horoscope calculation, both at the same USD 1.25 / live official ARS price. Checkout still goes through `/api/chat/pack` and `/api/horoscope/pack`.

## Productos dropdown

**Productos** is a dropdown with **Productos** (`/productos`) and **Linktree**. There is no separate Productos y servicios button, no reading-combos catalog, and no separate tarot-spread page. Tarot already lives on Linktree. Euge maintains Linktree contents herself. Do not present the Linktree item as tarot-only.

The public Linktree URL is `LINKTREE_URL=https://linktr.ee/astrologica.witch` (no share-tracking query). Do not point this slot at Mercado Libre. The dropdown is only that access point; it does not list Linktree contents.

Pinterest is stored as the clean profile URL `PINTEREST_URL=https://www.pinterest.com/astrologicauge/` (no `invite_code` or `sender` query). Keep that URL prepared in config. Do not show Pinterest in the dropdown or anywhere else on the public site until Euge asks.

The current `/productos` pack purchase is independent of these outbound links.

**Buyer flow:** free quota exhausted → **Pagar con Mercado Pago** → Checkout Pro → return to `/pago/resultado` → webhook / return credits `PACK_QUERIES` for that birth-form name.

**Webhook URL (set in MP dashboard or via Preference `notification_url`):**

```text
https://TU-DOMINIO/api/mercadopago/webhook
```

**Emergency admin (only if auto-credit failed):**

```text
https://TU-DOMINIO/admin/desbloquear
```

1. Open that URL (or `/admin/desbloquear?token=YOUR_UNLOCK_TOKEN` once).
2. Sign in with `UNLOCK_TOKEN` if asked.
3. Type the person name as on the chart → **Activar** → +pack queries.

Legacy `/desbloquear` redirects here. Payments/quotas live as JSON under `storage/cache/` (Hostinger-friendly). Public reviews for `/sobre` persist under `storage/cache/reviews/` (also Hostinger-friendly; keep that directory writable).

### Sandbox test (Mercado Pago)

1. Create a [Mercado Pago test application](https://www.mercadopago.com.ar/developers/panel/app) and copy the **test** Access Token into `MP_ACCESS_TOKEN`.
2. Set `APP_ENV=local` and `APP_URL` to a public HTTPS URL (tunnel) so webhooks can reach you. Checkout Pro always opens `init_point` (Mercado Pago docs: do not use `sandbox_init_point`).
3. In the MP panel, point the webhook to `https://TU-TUNEL/api/mercadopago/webhook` (topic Payments).
4. Exhaust the 1 free chat query → pay with a [test card](https://www.mercadopago.com.ar/developers/es/docs/checkout-pro/additional-info/test-cards) → confirm `/pago/resultado` and that chat remaining increases after refresh.

## PDF chart reports (natal / solar / transits / synastry / composite)

Carta Astral, Revolución Solar, Tránsitos, Sinastría, and Carta compuesta download PDFs stamped onto Canva templates (FPDI + TCPDF). Chart wheels come from FreeAstroAPI as SVG and are embedded via `App\Support\ChartSvgEmbedder`.

### Runtime deps (required on every VM / tunnel)

At least **one** embed backend must be present or PDF download fails loudly (no blank-chart placeholder). Chart pages themselves must still render.

Shared hosts such as Hostinger often disable `exec`, `shell_exec`, `passthru`, `proc_open`, and `system`. Rasterizers that spawn `python3` or `rsvg-convert` are skipped there. php-xml (`ImageSVG`) and Imagick do not need a shell.

| Backend | Package | Role |
| --- | --- | --- |
| **php-xml** (`xml_parser_create`) | `php-xml` / `php8.x-xml` | TCPDF `ImageSVG` fallback — **install this on every host** |
| `rsvg-convert` | `librsvg2-bin` | Preferred SVG→PNG rasterizer (needs `exec`) |
| `pymupdf` | `pip install pymupdf` | Optional sharper rasterizer (needs `exec`) |
| Imagick | `php-imagick` | Optional rasterizer (no shell) |

Also: writable `storage/cache`, Composer deps (`composer install`), and Canva templates under `storage/templates/`.

```bash
# Debian/Ubuntu (new tunnel / cloud agent image)
sudo apt-get install -y php-cli php-curl php-mbstring php-xml librsvg2-bin
composer install
pip install pymupdf   # optional

# Verify before serving
php scripts/doctor-pdf.php
php scripts/smoke-chart-exec-disabled.php
```

`composer.json` requires `ext-xml`. If `doctor-pdf.php` exits 1, fix packages and restart PHP / the tunnel process.

### Templates + downloads

| Report | Template | Config | POST |
| --- | --- | --- | --- |
| Carta natal | `storage/templates/reporte-cn.pdf` | `config/natal_report.php` | `/carta-astral/pdf` |
| Revolución solar | `storage/templates/revolucion-solar.pdf` | `config/solar_report.php` | `/revolucion-solar/pdf` |
| Tránsitos | `storage/templates/transitos.pdf` | `config/transit_report.php` | `/transitos/pdf` |
| Sinastría | `storage/templates/sinastria.pdf` | `config/synastry_report.php` | `/sinastria/pdf` |
| Carta compuesta | `storage/templates/carta-compuesta.pdf` | `config/composite_report.php` | `/carta-compuesta/pdf` |

Shared embedder: `app/Support/ChartSvgEmbedder.php`. Services: `NatalReportPdfService`, `SolarReportPdfService`, `TransitReportPdfService`, `RelationshipReportPdfService`.

## Architecture

Controllers / Services / Models / Views. Daily sky ≠ natal chart. Natal UI uses `AstroService::getNatalChart()`.

### AstroService

Path: `app/Services/AstroService.php` (`App\Services`).

```php
$astro = new \App\Services\AstroService($config); // from controllers
// or: new \App\Services\AstroService($apiKey);

$sky = $astro->getDailySky();           // DailySky model (mock if no key)
$raw = $astro->getDailySkyRaw();        // array JSON / error shape
$chart = $astro->getNatalChart([...]);  // NatalChart (requires API key)
$ingresses = $astro->getSolarIngresses(); // Sun sign ingresses for Inicio
```

Inicio uses the Sun's real tropical ingress (hour included), not a fixed month-day table. Verified FreeAstroAPI instants live in `config/solar_ingress.php` (Aquarius 2024 through Aquarius 2037). Live `GET /api/v1/sky-events` refreshes known ingresses and can fill later years into `storage/cache/`. If a moment is not bracketed by verified ingresses, the home page does not invent a season. Smoke: `php scripts/smoke-solar-season.php`.

The home season block embeds Euge’s Spotify show `https://open.spotify.com/show/15wEyrB3EtGu9RKdWaVQ0M` (no share-tracking query). The player uses the show, not a single episode, so new episodes stay at the top. Override with `SPOTIFY_SHOW_URL`.


Natal psychological reports from FreeAstroAPI (when wired) must use `App\Support\PsychologicalReportPdfBranding` / `config/psychological_report.php`: PDF footer **Astro-lógica**, `include_profile_branding_logo=false`. Local Canva PDFs (`NatalReportPdfService`) are separate. Smoke: `php scripts/smoke-psychological-report-branding.php`.

## Natal gift popup

After a successful **Carta Astral** calculation, a winner sees a page popup (not inside the chat panel) asking for an email so the full natal reading PDF can be sent later. The popup appears while any FreeAstroAPI report credit remains for a full natal psychological report. The site checks `GET /api/v1/natal/report-credits` before awarding the gift. The popup is hidden only when remaining credits are 0, or the credit check fails; then no new gift win is locked. When a real winner saves an email, the site shows thanks, then keeps checking until the full English natal report is ready. It then emails the FreeAstroAPI PDF, including the natal wheel, plus the winner’s address to `astro.logica.uge@gmail.com`. The handoff is not markdown-only text. The thanks message is not delivery. The report is not emailed to the winner. A report that finishes after the claim request is still mailed. Preview mode does not generate a report or spend a credit. If the PDF is not ready or mail fails, the saved report stays and the handoff is retried. Later page loads also continue unfinished deliveries. `php scripts/retry-natal-gift-delivery.php` remains a manual backup. An existing report job is polled and its PDF is downloaded with GET; that does not start a new natal calculation or spend another credit.

Winner rules (calendar month in `America/Argentina/Buenos_Aires`):

1. The very first natal calculation on the site wins.
2. After that, the first natal calculation of each month wins.
3. One later natal calculation that month wins at random. After the monthly first win, each later calculation has an even chance to take the gift while it is still open. The first later calculation does not win automatically, and any later calculation can still win. The first later calculation that wins keeps the gift; nobody replaces that winner, so only one later visitor sees the popup.

If a winner closes the popup without leaving an email, a second page popup asks **¿Estás seguro de que querés perder tu premio?** **Sí** declines: both popups close, the natal chart stays visible, and if no email was saved that win is released so the next eligible natal calculation can win it. **No** returns to the email form. A saved email keeps the prize.

Ledger: JSON under `storage/cache/natal-gift/` (Hostinger-friendly; keep the directory writable). Smoke: `php scripts/smoke-natal-gift.php`.

### Preview without spending the credit

Set `NATAL_GIFT_PREVIEW=1` in `.env` and restart PHP. Every successful natal calculation then shows the popup, with a preview note. Preview claims go to `storage/cache/natal-gift/preview.json` and do **not** mark the real first winner. Saving a preview email does not generate a report.

`NATAL_GIFT_DELIVERY_DRY_RUN=1` writes the handoff under `storage/cache/natal-gift/outbox/` and does not call the report API or send mail. The handoff uses the same `MAIL_DRIVER` / SMTP settings as visitor feedback.

Turn preview off: set `NATAL_GIFT_PREVIEW=0` (or remove the variable) and restart PHP. Production should keep preview off.
