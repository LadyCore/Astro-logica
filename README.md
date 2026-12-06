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

## Chat pack (bank transfer, no Mercado Pago)

When the free 3 chat queries for a person are used up, the widget shows transfer instructions, contact email, and a short redeem code. The person transfers offline and emails the code. Euge activates packs on a **simple admin page** (token stays in `.env` — never in the buyer chat UI).

| Variable | Purpose |
| --- | --- |
| `UNLOCK_TOKEN` | Long random secret / admin key (never commit the real value) |
| `BANK_ALIAS` | Alias shown in the chat UI |
| `BANK_CBU` | CBU/CVU shown in the chat UI |
| `BANK_HOLDER` | Account holder name |
| `PACK_CONTACT_EMAIL` | Default `astro.logica.uge@gmail.com` |
| `PACK_PRICE_USD` | Default `1.25` (label only) |
| `PACK_PRICE_ARS` | Optional manual ARS amount to display |
| `PACK_QUERIES` | Queries granted per paid code (default `3`) |

**Admin page (Hostinger / production):**

```text
https://TU-DOMINIO/admin/desbloquear
```

1. Open that URL (or `/admin/desbloquear?token=YOUR_UNLOCK_TOKEN` once).
2. Sign in with `UNLOCK_TOKEN` if asked.
3. Bookmark the permanent link shown on the page.
4. Paste the client code → **Activar** → +pack queries.

Legacy `/desbloquear` redirects to `/admin/desbloquear`. Codes/quotas live as JSON under `storage/cache/` (Hostinger-friendly). Pack UI appears only when `BANK_ALIAS` or `BANK_CBU` is set.

## PDF chart reports (natal / solar / transits)

Carta Astral, Revolución Solar, and Tránsitos download PDFs stamped onto Canva templates (FPDI + TCPDF). Chart wheels come from FreeAstroAPI as SVG and are embedded via `App\Support\ChartSvgEmbedder`.

### Runtime deps (required on every VM / tunnel)

At least **one** embed backend must be present or PDF download fails loudly (no blank-chart placeholder):

| Backend | Package | Role |
| --- | --- | --- |
| **php-xml** (`xml_parser_create`) | `php-xml` / `php8.x-xml` | TCPDF `ImageSVG` fallback — **install this on every host** |
| `rsvg-convert` | `librsvg2-bin` | Preferred SVG→PNG rasterizer |
| `pymupdf` | `pip install pymupdf` | Optional sharper rasterizer |
| Imagick | `php-imagick` | Optional rasterizer |

Also: writable `storage/cache`, Composer deps (`composer install`), and Canva templates under `storage/templates/`.

```bash
# Debian/Ubuntu (new tunnel / cloud agent image)
sudo apt-get install -y php-cli php-curl php-mbstring php-xml librsvg2-bin
composer install
pip install pymupdf   # optional

# Verify before serving
php scripts/doctor-pdf.php
```

`composer.json` requires `ext-xml`. If `doctor-pdf.php` exits 1, fix packages and restart PHP / the tunnel process.

### Templates + downloads

| Report | Template | Config | POST |
| --- | --- | --- | --- |
| Carta natal | `storage/templates/reporte-cn.pdf` | `config/natal_report.php` | `/carta-astral/pdf` |
| Revolución solar | `storage/templates/revolucion-solar.pdf` | `config/solar_report.php` | `/revolucion-solar/pdf` |
| Tránsitos | `storage/templates/transitos.pdf` | `config/transit_report.php` | `/transitos/pdf` |

Shared embedder: `app/Support/ChartSvgEmbedder.php`. Services: `NatalReportPdfService`, `SolarReportPdfService`, `TransitReportPdfService`.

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
```
