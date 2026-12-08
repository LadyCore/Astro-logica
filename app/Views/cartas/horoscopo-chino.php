<?php
/** @var array{birth_year:string,birth_date:string} $form */
/** @var bool $submitted */
/** @var string|null $queryDate */
/** @var array<string, mixed>|null $result */
/** @var string|null $error */
/** @var bool $apiReady */
/** @var callable(string, array=): string $t */

$h = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$birthYear = (string) ($form['birth_year'] ?? '');
$birthDate = (string) ($form['birth_date'] ?? '');
?>
<section class="feature-page chinese-page">
  <header class="feature-hero">
    <p class="hoy-date"><?= $h($t('chinese.eyebrow')) ?></p>
    <h1 class="hoy-title"><?= $h($t('chinese.title')) ?></h1>
    <p class="hoy-sub"><?= $h($t('chinese.sub')) ?></p>
  </header>

  <?php if (!$apiReady): ?>
    <p class="feature-banner is-warn"><?= $h($t('api.missing')) ?></p>
  <?php endif; ?>
  <?php if ($error): ?>
    <p class="feature-banner is-error"><?= $h($error) ?></p>
  <?php endif; ?>

  <form class="astro-form chinese-form" method="post" action="/horoscopo-chino">
    <h2><?= $h($t('chinese.form_title')) ?></h2>
    <p class="form-hint"><?= $h($t('chinese.form_hint')) ?></p>

    <div class="astro-form-grid chinese-form-grid">
      <div class="astro-field-row chinese-field-row">
        <label class="astro-field">
          <span><?= $h($t('chinese.birth_year')) ?></span>
          <input
            type="number"
            name="birth_year"
            min="1900"
            max="2100"
            inputmode="numeric"
            placeholder="1990"
            value="<?= $h($birthYear) ?>"
          >
        </label>
        <label class="astro-field">
          <span><?= $h($t('chinese.birth_date')) ?></span>
          <input
            type="date"
            name="birth_date"
            min="1900-01-01"
            max="2100-12-31"
            value="<?= $h($birthDate) ?>"
          >
        </label>
      </div>
    </div>
    <p class="form-note"><?= $h($t('chinese.convention_note')) ?></p>
    <button type="submit" class="astro-submit"><?= $h($t('chinese.submit')) ?></button>
  </form>

  <?php if (is_array($result)): ?>
    <?php
      $animalSlug = (string) ($result['animal_slug'] ?? 'dragon');
      $animalLabel = (string) ($result['animal'] ?? '');
      $elementLabel = (string) ($result['element'] ?? '');
      $polarity = (string) ($result['polarity'] ?? '');
      $ganZhi = (string) ($result['gan_zhi'] ?? '');
    ?>
    <div class="chinese-result" id="chinese-result">
      <div class="chinese-result-art">
        <?php
          $artClass = 'chinese-animal-art chinese-animal-art--result';
          require dirname(__DIR__) . '/partials/chinese-animal-art.php';
        ?>
      </div>
      <div class="chinese-result-copy">
        <p class="hoy-date"><?= $h($t('chinese.result_eyebrow')) ?></p>
        <h2><?= $h($t('chinese.result_title', ['animal' => $animalLabel])) ?></h2>
        <p class="chinese-meta">
          <?php
            $bits = [];
            if ($elementLabel !== '') {
                $bits[] = $t('chinese.element_line', ['element' => $elementLabel]);
            }
            if ($polarity !== '') {
                $bits[] = $polarity;
            }
            if ($ganZhi !== '') {
                $bits[] = $ganZhi;
            }
            echo $h(implode(' · ', $bits));
          ?>
        </p>
        <?php if ($queryDate): ?>
          <p class="chinese-query-date"><?= $h($t('chinese.query_date', ['date' => $queryDate])) ?></p>
        <?php endif; ?>
        <p class="chinese-blurb"><?= $h((string) ($result['blurb'] ?? '')) ?></p>
        <?php if (!empty($result['element_blurb'])): ?>
          <p class="chinese-element-blurb"><?= $h((string) $result['element_blurb']) ?></p>
        <?php endif; ?>
        <p class="chinese-footnote"><?= $h($t('chinese.footnote')) ?></p>
      </div>
    </div>
  <?php endif; ?>
</section>
