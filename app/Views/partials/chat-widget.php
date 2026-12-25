<?php
/**
 * Floating Hosted AI Chat — only after a chart result is visible.
 * Starts closed: astral FAB only; panel opens solely on FAB tap (never auto-open).
 * Limit / pay / rate prompts use a dismissible page modal (not inside the transcript).
 * After the free answer is readable, the panel also shows a purchase prompt outside the transcript.
 *
 * @var array<string, mixed>|null $form
 * @var array{a: array<string, mixed>, b: array<string, mixed>}|null $couple
 * @var string|null $chartSvg
 * @var string|null $mode
 * @var list<\App\Models\PlanetPosition> $primaryBodies
 * @var list<\App\Models\PlanetPosition> $secondaryBodies
 * @var array|null $summary
 * @var callable(string, array=): string $t
 * @var string $lang
 */

use App\Support\BirthForm;
use App\Support\ChatQuota;

$mode = (string) ($mode ?? 'carta-astral');
$isCoupleMode = in_array($mode, ['sinastria', 'carta-compuesta'], true);
$couple = is_array($couple ?? null) ? $couple : null;

if (empty($chartSvg)) {
    return;
}
if ($isCoupleMode) {
    if ($couple === null || !is_array($couple['a'] ?? null) || !is_array($couple['b'] ?? null)) {
        return;
    }
    // Quota + FreeAstroAPI profile: person A birth data, display name "A + B".
    $form = BirthForm::toBirthPayload($couple['a']);
    $form['name'] = BirthForm::coupleDisplayName($couple);
} elseif (!is_array($form ?? null)) {
    return;
}

$chartType = match ($mode) {
    'revolucion-solar' => 'solar',
    'transitos' => 'transit',
    'sinastria' => 'synastry',
    'carta-compuesta' => 'composite',
    default => 'natal',
};

$profile = BirthForm::toBirthPayload($form);
// Full FreeAstroAPI chat profile (docs): date + time + place/coords/tz.
// When "hora conocida" is set (or hour/minute are present and not explicitly unknown),
// never omit hour/minute and force time_known true — natal/solar/transit alike.
$explicitUnknown = array_key_exists('time_known', $profile)
    && ($profile['time_known'] === false
        || $profile['time_known'] === 0
        || $profile['time_known'] === '0');
$timeKnown = !$explicitUnknown;
$chatProfile = [
    'name' => (string) ($profile['name'] ?? ''),
    'year' => (int) ($profile['year'] ?? 0),
    'month' => (int) ($profile['month'] ?? 0),
    'day' => (int) ($profile['day'] ?? 0),
    'hour' => (int) ($profile['hour'] ?? 12),
    'minute' => (int) ($profile['minute'] ?? 0),
    'time_known' => $timeKnown,
    'city' => (string) ($profile['city'] ?? ''),
    'lat' => (float) ($profile['lat'] ?? 0),
    'lng' => (float) ($profile['lng'] ?? 0),
    'tz_str' => (string) ($profile['tz_str'] ?? ''),
    'house_system' => 'placidus',
    'zodiac_type' => 'tropical',
];
if ($timeKnown) {
    $chatProfile['time_known'] = true;
    $chatProfile['hour'] = (int) $chatProfile['hour'];
    $chatProfile['minute'] = (int) $chatProfile['minute'];
}

/** @param list<\App\Models\PlanetPosition> $bodies */
$serializeBodies = static function (array $bodies): array {
    $out = [];
    foreach ($bodies as $body) {
        if (!($body instanceof \App\Models\PlanetPosition)) {
            continue;
        }
        $out[] = [
            'id' => $body->id,
            'name' => $body->name,
            'sign' => $body->sign,
            'sign_id' => $body->signId,
            'degree' => $body->degreeFormatted(),
            'retrograde' => $body->retrograde,
        ];
    }
    return $out;
};

$primaryBodies = is_array($primaryBodies ?? null) ? $primaryBodies : [];
$secondaryBodies = is_array($secondaryBodies ?? null) ? $secondaryBodies : [];
$placements = array_merge(
    $serializeBodies($primaryBodies),
    $serializeBodies($secondaryBodies),
);

$chatChart = [
    'type' => $chartType,
    'label' => match ($chartType) {
        'solar' => $t('chat.chart.solar'),
        'transit' => $t('chat.chart.transit'),
        'synastry' => $t('chat.chart.synastry'),
        'composite' => $t('chat.chart.composite'),
        default => $t('chat.chart.natal'),
    },
    'placements' => $placements,
];

if ($chartType === 'solar') {
    $chatChart['solar_year'] = (int) ($form['solar_year'] ?? date('Y'));
    $chatChart['return_city'] = (string) ($form['return_city'] ?? $form['current_city'] ?? $form['city'] ?? '');
    $chatChart['return_lat'] = (float) ($form['return_lat'] ?? $form['current_lat'] ?? $form['lat'] ?? 0);
    $chatChart['return_lng'] = (float) ($form['return_lng'] ?? $form['current_lng'] ?? $form['lng'] ?? 0);
}

if ($chartType === 'transit') {
    $chatChart['transit_date'] = (string) ($form['transit_date'] ?? '');
    $chatChart['current_city'] = (string) ($form['current_city'] ?? '');
    $chatChart['current_lat'] = (float) ($form['current_lat'] ?? 0);
    $chatChart['current_lng'] = (float) ($form['current_lng'] ?? 0);
}

if ($isCoupleMode && $couple !== null) {
    $chatChart['person_a'] = [
        'name' => (string) ($couple['a']['name'] ?? ''),
        'year' => (int) ($couple['a']['year'] ?? 0),
        'month' => (int) ($couple['a']['month'] ?? 0),
        'day' => (int) ($couple['a']['day'] ?? 0),
        'city' => (string) ($couple['a']['city'] ?? ''),
    ];
    $chatChart['person_b'] = [
        'name' => (string) ($couple['b']['name'] ?? ''),
        'year' => (int) ($couple['b']['year'] ?? 0),
        'month' => (int) ($couple['b']['month'] ?? 0),
        'day' => (int) ($couple['b']['day'] ?? 0),
        'city' => (string) ($couple['b']['city'] ?? ''),
    ];
}

if ($chartType === 'synastry') {
    $summary = is_array($summary ?? null) ? $summary : ['scores' => [], 'archetype' => null, 'aspects' => []];
    $chatChart['scores'] = is_array($summary['scores'] ?? null) ? $summary['scores'] : [];
    $chatChart['archetype'] = is_array($summary['archetype'] ?? null) ? $summary['archetype'] : null;
    $aspectRows = [];
    foreach (($summary['aspects'] ?? []) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $aspectRows[] = [
            'a_point' => (string) ($row['a_point'] ?? ''),
            'b_point' => (string) ($row['b_point'] ?? ''),
            'aspect' => (string) ($row['aspect'] ?? ''),
            'orb' => (string) ($row['orb'] ?? ''),
            'polarity' => (string) ($row['polarity'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'note' => (string) ($row['note'] ?? ''),
        ];
        if (count($aspectRows) >= 12) {
            break;
        }
    }
    $chatChart['aspects'] = $aspectRows;
}

$quota = ChatQuota::status(null, (string) ($chatProfile['name'] ?? ''));
$welcomeKey = match ($chartType) {
    'solar' => 'chat.welcome.solar',
    'transit' => 'chat.welcome.transit',
    'synastry' => 'chat.welcome.synastry',
    'composite' => 'chat.welcome.composite',
    default => 'chat.welcome.natal',
};
$pack = ChatQuota::packPublicConfig($config ?? []);
$i18nPayload = [
    'open' => $t('chat.open'),
    'title' => $t('chat.title'),
    'sub' => $t('chat.sub'),
    'placeholder' => $t('chat.placeholder'),
    'send' => $t('chat.send'),
    'close' => $t('chat.close'),
    'loading' => $t('chat.loading'),
    'error' => $t('chat.error'),
    'limit' => $t('chat.limit'),
    'limit_paid' => $t('chat.limit_paid'),
    'remaining' => $t('chat.remaining'),
    'welcome' => $t($welcomeKey),
    'notice_close' => $t('chat.notice.close'),
    'pack_title' => $t('chat.pack.title'),
    'pack_lead' => $t('chat.pack.lead'),
    'pack_amount' => $t('chat.pack.amount'),
    'pack_amount_usd' => $t('chat.pack.amount_usd'),
    'pack_fx_note' => $t('chat.pack.fx_note'),
    'pack_cta' => $t('chat.pack.cta'),
    'pack_hint' => $t('chat.pack.hint'),
    'pack_unavailable' => $t('chat.pack.unavailable'),
    'pack_loading' => $t('chat.pack.loading'),
    'pack_error' => $t('chat.pack.error'),
    'pack_support' => $t('chat.pack.support'),
    'rate_title' => $t('chat.rate.title'),
    'rate_lead' => $t('chat.rate.lead'),
    'rate_cta' => $t('chat.rate.cta'),
];
$boot = [
    'endpoint' => '/api/chat',
    'pack_endpoint' => '/api/chat/pack',
    'quota_endpoint' => '/api/chat/quota',
    'sobre_url' => '/sobre',
    'locale' => $lang ?? 'es',
    'profile' => $chatProfile,
    'chart' => $chatChart,
    'person_key' => $quota['person_key'] ?? ChatQuota::normalizePersonKey((string) ($chatProfile['name'] ?? '')),
    'limit' => (int) ($quota['limit'] ?? ChatQuota::FREE_QUERIES),
    'used' => $quota['used'],
    'remaining' => $quota['remaining'],
    'bonus' => (int) ($quota['bonus'] ?? 0),
    'free' => (int) ($quota['free'] ?? ChatQuota::FREE_QUERIES),
    'pack' => $pack,
    'i18n' => $i18nPayload,
];
?>
<div
  id="astro-chat-root"
  class="astro-chat"
  data-boot="<?= htmlspecialchars(json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>"
  hidden
>
  <button
    type="button"
    class="astro-chat-fab"
    id="astro-chat-open"
    aria-expanded="false"
    aria-controls="astro-chat-panel"
    title="<?= htmlspecialchars($t('chat.open'), ENT_QUOTES, 'UTF-8') ?>"
  >
    <span class="astro-chat-fab-glow" aria-hidden="true"></span>
    <svg class="astro-chat-fab-icon" viewBox="0 0 48 48" width="28" height="28" aria-hidden="true" fill="none">
      <path d="M30.5 10.5c-6.2 1.1-10.8 6.6-10.8 13.1 0 7.3 5.9 13.2 13.2 13.2 1.4 0 2.7-.2 4-.6C34.2 40.2 28.5 43 22 43 12.6 43 5 35.4 5 26S12.6 9 22 9c3 0 5.8.8 8.5 2.2z" fill="currentColor" opacity=".92"/>
      <path d="M36 8l.7 2.1L39 11l-2.3.9L36 14l-.7-2.1L33 11l2.3-.9L36 8zM41 16l.5 1.4L43 18l-1.5.6L41 20l-.5-1.4L39 18l1.5-.6L41 16z" fill="currentColor"/>
    </svg>
    <span class="visually-hidden"><?= htmlspecialchars($t('chat.open'), ENT_QUOTES, 'UTF-8') ?></span>
  </button>

  <div class="astro-chat-backdrop" id="astro-chat-backdrop" hidden></div>

  <aside
    class="astro-chat-panel"
    id="astro-chat-panel"
    role="dialog"
    aria-modal="false"
    aria-labelledby="astro-chat-heading"
    hidden
  >
    <header class="astro-chat-header">
      <div>
        <h2 id="astro-chat-heading" class="astro-chat-title"><?= htmlspecialchars($t('chat.title'), ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="astro-chat-sub"><?= htmlspecialchars($t('chat.sub'), ENT_QUOTES, 'UTF-8') ?></p>
      </div>
      <button type="button" class="astro-chat-close" id="astro-chat-close" aria-label="<?= htmlspecialchars($t('chat.close'), ENT_QUOTES, 'UTF-8') ?>">
        <span aria-hidden="true">×</span>
      </button>
    </header>

    <p class="astro-chat-quota" id="astro-chat-quota" aria-live="polite"></p>
    <div class="astro-chat-messages" id="astro-chat-messages" role="log" aria-live="polite"></div>
    <p class="astro-chat-status" id="astro-chat-status" hidden></p>

    <!-- Purchase prompt lives in the panel, outside the transcript -->
    <div class="astro-chat-pack" id="astro-chat-pack" hidden>
      <p class="astro-chat-pack-title" id="astro-chat-pack-title"></p>
      <p class="astro-chat-pack-lead" id="astro-chat-pack-lead"></p>
      <p class="astro-chat-pack-price" id="astro-chat-pack-price"></p>
      <button type="button" class="astro-chat-pack-cta" id="astro-chat-pack-cta"></button>
    </div>

    <form class="astro-chat-form" id="astro-chat-form">
      <label class="visually-hidden" for="astro-chat-input"><?= htmlspecialchars($t('chat.placeholder'), ENT_QUOTES, 'UTF-8') ?></label>
      <textarea
        id="astro-chat-input"
        class="astro-chat-input"
        rows="2"
        maxlength="4000"
        placeholder="<?= htmlspecialchars($t('chat.placeholder'), ENT_QUOTES, 'UTF-8') ?>"
        required
      ></textarea>
      <button type="submit" class="astro-chat-send" id="astro-chat-send">
        <?= htmlspecialchars($t('chat.send'), ENT_QUOTES, 'UTF-8') ?>
      </button>
    </form>
  </aside>
</div>

<!-- Page-level dismissible notice (pay / rate) — outside chat transcript -->
<div id="astro-notice-root" class="astro-notice" hidden>
  <div class="astro-notice-backdrop" id="astro-notice-backdrop" tabindex="-1"></div>
  <div
    class="astro-notice-dialog"
    id="astro-notice-dialog"
    role="dialog"
    aria-modal="true"
    aria-labelledby="astro-notice-title"
  >
    <button
      type="button"
      class="astro-notice-close"
      id="astro-notice-close"
      aria-label="<?= htmlspecialchars($t('chat.notice.close'), ENT_QUOTES, 'UTF-8') ?>"
    >
      <span aria-hidden="true">×</span>
    </button>

    <div class="astro-notice-panel is-pay" id="astro-notice-pay" hidden>
      <h2 class="astro-notice-title" id="astro-notice-title"></h2>
      <p class="astro-notice-lead" id="astro-notice-lead"></p>
      <p class="astro-notice-price" id="astro-notice-price"></p>
      <button type="button" class="astro-notice-cta" id="astro-notice-pack-cta" hidden></button>
      <p class="astro-notice-hint" id="astro-notice-hint"></p>
    </div>

    <div class="astro-notice-panel is-rate" id="astro-notice-rate" hidden>
      <h2 class="astro-notice-title" id="astro-notice-rate-title"></h2>
      <p class="astro-notice-lead" id="astro-notice-rate-lead"></p>
      <a class="astro-notice-cta is-link" id="astro-notice-rate-cta" href="/sobre"></a>
    </div>
  </div>
</div>

<script src="/assets/js/chat.js" defer></script>
