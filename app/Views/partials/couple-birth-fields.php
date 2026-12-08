<?php
/** @var array{a: array<string, mixed>, b: array<string, mixed>} $couple */
/** @var callable(string, array=): string $t */
$t = $t ?? static fn (string $key, array $replace = []): string => $key;
$h = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$renderPerson = static function (string $prefix, array $form, string $heading) use ($t, $h): void {
    ?>
    <fieldset class="astro-person-block">
      <legend><?= $h($heading) ?></legend>
      <div class="astro-form-grid">
        <label class="astro-field">
          <span><?= $h($t('form.name')) ?></span>
          <input type="text" name="<?= $h($prefix) ?>name" value="<?= $h($form['name'] ?? '') ?>" required autocomplete="name">
        </label>

        <div class="astro-field-row">
          <label class="astro-field">
            <span><?= $h($t('form.year')) ?></span>
            <input type="number" name="<?= $h($prefix) ?>year" min="1900" max="2100" value="<?= $h($form['year'] ?? '') ?>" required>
          </label>
          <label class="astro-field">
            <span><?= $h($t('form.month')) ?></span>
            <input type="number" name="<?= $h($prefix) ?>month" min="1" max="12" value="<?= $h($form['month'] ?? '') ?>" required>
          </label>
          <label class="astro-field">
            <span><?= $h($t('form.day')) ?></span>
            <input type="number" name="<?= $h($prefix) ?>day" min="1" max="31" value="<?= $h($form['day'] ?? '') ?>" required>
          </label>
        </div>

        <div class="astro-field-row">
          <label class="astro-field">
            <span><?= $h($t('form.hour')) ?></span>
            <input type="number" name="<?= $h($prefix) ?>hour" min="0" max="23" value="<?= $h($form['hour'] ?? '') ?>" required>
          </label>
          <label class="astro-field">
            <span><?= $h($t('form.minute')) ?></span>
            <input type="number" name="<?= $h($prefix) ?>minute" min="0" max="59" value="<?= $h($form['minute'] ?? '') ?>" required>
          </label>
          <label class="astro-field astro-field-check">
            <span><?= $h($t('form.time_known')) ?></span>
            <input type="hidden" name="<?= $h($prefix) ?>time_known" value="0">
            <input type="checkbox" name="<?= $h($prefix) ?>time_known" value="1" <?= !empty($form['time_known']) ? 'checked' : '' ?>>
          </label>
        </div>

        <label class="astro-field">
          <span><?= $h($t('form.city')) ?></span>
          <input type="text" name="<?= $h($prefix) ?>city" value="<?= $h($form['city'] ?? '') ?>" required>
        </label>

        <div class="astro-field-row">
          <label class="astro-field">
            <span><?= $h($t('form.lat')) ?></span>
            <input type="number" step="any" name="<?= $h($prefix) ?>lat" value="<?= $h($form['lat'] ?? '') ?>" required>
          </label>
          <label class="astro-field">
            <span><?= $h($t('form.lng')) ?></span>
            <input type="number" step="any" name="<?= $h($prefix) ?>lng" value="<?= $h($form['lng'] ?? '') ?>" required>
          </label>
        </div>

        <label class="astro-field">
          <span><?= $h($t('form.tz')) ?></span>
          <input type="text" name="<?= $h($prefix) ?>tz_str" value="<?= $h($form['tz_str'] ?? '') ?>" required>
        </label>
      </div>
    </fieldset>
    <?php
};

$renderPerson('a_', $couple['a'] ?? [], $t('form.person_a'));
$renderPerson('b_', $couple['b'] ?? [], $t('form.person_b'));
