<?php
/**
 * Sobre Astro-lógica — Euge bio + portrait + public reviews.
 *
 * @var list<array{id:string, stars:int, text:string, name:string, created_at:int}> $reviews
 * @var string|null $flash
 * @var string $flashKind
 * @var int $maxText
 * @var int $maxName
 * @var callable(string, array=): string $t
 * @var string $lang
 */

$reviews = is_array($reviews ?? null) ? $reviews : [];
$flash = is_string($flash ?? null) ? $flash : null;
$flashKind = (string) ($flashKind ?? '');
$maxText = (int) ($maxText ?? 500);
$maxName = (int) ($maxName ?? 80);
$isEs = ($lang ?? 'es') !== 'en';

$starsLabel = static function (int $stars): string {
    $stars = max(1, min(5, $stars));
    return str_repeat('★', $stars) . str_repeat('☆', 5 - $stars);
};

$formatDate = static function (int $ts) use ($isEs): string {
    if ($ts <= 0) {
        return '';
    }
    try {
        $dt = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('America/Argentina/Buenos_Aires'));
        if ($isEs) {
            $fmt = new IntlDateFormatter(
                'es_AR',
                IntlDateFormatter::MEDIUM,
                IntlDateFormatter::NONE,
                'America/Argentina/Buenos_Aires',
                IntlDateFormatter::GREGORIAN,
                "d 'de' MMMM yyyy"
            );
            return $fmt->format($dt) ?: $dt->format('d/m/Y');
        }
        return $dt->format('M j, Y');
    } catch (Throwable) {
        return '';
    }
};

$bioParagraphs = [
    $t('sobre.bio.p1'),
    $t('sobre.bio.p2'),
    $t('sobre.bio.p3'),
    $t('sobre.bio.p4'),
    $t('sobre.bio.p5'),
    $t('sobre.bio.p6'),
];
?>
<section class="sobre-page">
  <header class="feature-hero sobre-hero">
    <p class="hoy-date"><?= htmlspecialchars($t('sobre.eyebrow'), ENT_QUOTES, 'UTF-8') ?></p>
    <h1 class="hoy-title"><?= htmlspecialchars($t('sobre.title'), ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="hoy-sub"><?= htmlspecialchars($t('sobre.lead'), ENT_QUOTES, 'UTF-8') ?></p>
  </header>

  <article class="sobre-about">
    <figure class="sobre-portrait">
      <img
        src="/assets/img/euge-portrait.jpg"
        alt="<?= htmlspecialchars($t('sobre.portrait_alt'), ENT_QUOTES, 'UTF-8') ?>"
        width="640"
        height="800"
        loading="eager"
        decoding="async"
      >
    </figure>
    <div class="sobre-bio">
      <?php foreach ($bioParagraphs as $paragraph): ?>
        <p class="sobre-about-body"><?= htmlspecialchars($paragraph, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endforeach; ?>
      <p class="sobre-about-closing"><?= htmlspecialchars($t('sobre.bio.closing'), ENT_QUOTES, 'UTF-8') ?></p>
      <p class="sobre-contact">
        <?= htmlspecialchars($t('sobre.contact'), ENT_QUOTES, 'UTF-8') ?>
        <a class="text-link" href="mailto:<?= htmlspecialchars(\App\Support\SiteDiscoverability::EMAIL, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(\App\Support\SiteDiscoverability::EMAIL, ENT_QUOTES, 'UTF-8') ?></a>
      </p>
    </div>
  </article>

  <section class="sobre-reviews" aria-labelledby="sobre-reviews-heading">
    <header class="sobre-reviews-header">
      <h2 id="sobre-reviews-heading" class="sobre-section-title"><?= htmlspecialchars($t('sobre.reviews_title'), ENT_QUOTES, 'UTF-8') ?></h2>
      <p class="sobre-reviews-lead"><?= htmlspecialchars($t('sobre.reviews_lead'), ENT_QUOTES, 'UTF-8') ?></p>
    </header>

    <?php if ($flash): ?>
      <p class="sobre-flash is-<?= htmlspecialchars($flashKind !== '' ? $flashKind : 'info', ENT_QUOTES, 'UTF-8') ?>">
        <?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?>
      </p>
    <?php endif; ?>

    <form class="sobre-review-form" method="post" action="/sobre" novalidate>
      <fieldset class="sobre-stars-fieldset">
        <legend><?= htmlspecialchars($t('sobre.review.stars'), ENT_QUOTES, 'UTF-8') ?></legend>
        <div class="sobre-stars" role="radiogroup" aria-label="<?= htmlspecialchars($t('sobre.review.stars'), ENT_QUOTES, 'UTF-8') ?>">
          <?php for ($i = 5; $i >= 1; $i--): ?>
            <input
              type="radio"
              name="stars"
              id="sobre-star-<?= $i ?>"
              value="<?= $i ?>"
              <?= $i === 5 ? 'checked' : '' ?>
              required
            >
            <label for="sobre-star-<?= $i ?>" title="<?= $i ?>">
              <span aria-hidden="true">★</span>
              <span class="visually-hidden"><?= $i ?></span>
            </label>
          <?php endfor; ?>
        </div>
      </fieldset>

      <label class="sobre-field">
        <span><?= htmlspecialchars($t('sobre.review.text'), ENT_QUOTES, 'UTF-8') ?></span>
        <textarea
          name="text"
          rows="4"
          maxlength="<?= (int) $maxText ?>"
          required
          placeholder="<?= htmlspecialchars($t('sobre.review.text_ph'), ENT_QUOTES, 'UTF-8') ?>"
        ></textarea>
      </label>

      <label class="sobre-field">
        <span><?= htmlspecialchars($t('sobre.review.name'), ENT_QUOTES, 'UTF-8') ?></span>
        <input
          type="text"
          name="name"
          maxlength="<?= (int) $maxName ?>"
          placeholder="<?= htmlspecialchars($t('sobre.review.name_ph'), ENT_QUOTES, 'UTF-8') ?>"
          autocomplete="nickname"
        >
      </label>

      <button type="submit" class="astro-submit sobre-submit">
        <?= htmlspecialchars($t('sobre.review.submit'), ENT_QUOTES, 'UTF-8') ?>
      </button>
    </form>

    <div class="sobre-review-list">
      <?php if ($reviews === []): ?>
        <p class="sobre-reviews-empty"><?= htmlspecialchars($t('sobre.reviews_empty'), ENT_QUOTES, 'UTF-8') ?></p>
      <?php else: ?>
        <?php foreach ($reviews as $review): ?>
          <?php
            $stars = (int) ($review['stars'] ?? 0);
            $text = (string) ($review['text'] ?? '');
            $name = (string) ($review['name'] ?? 'Anónimo');
            $when = $formatDate((int) ($review['created_at'] ?? 0));
          ?>
          <article class="sobre-review">
            <header class="sobre-review-meta">
              <span class="sobre-review-stars" aria-label="<?= htmlspecialchars($t('sobre.review.stars_of', ['count' => (string) $stars]), ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($starsLabel($stars), ENT_QUOTES, 'UTF-8') ?>
              </span>
              <span class="sobre-review-name"><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></span>
              <?php if ($when !== ''): ?>
                <time class="sobre-review-date" datetime="<?= htmlspecialchars(gmdate('c', (int) ($review['created_at'] ?? 0)), ENT_QUOTES, 'UTF-8') ?>">
                  <?= htmlspecialchars($when, ENT_QUOTES, 'UTF-8') ?>
                </time>
              <?php endif; ?>
            </header>
            <p class="sobre-review-text"><?= htmlspecialchars($text, ENT_QUOTES, 'UTF-8') ?></p>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </section>
</section>
