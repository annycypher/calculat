<?php
/**
 * apply-banner.php — баннер iso002 на странице «Генератор QR-кода» (tool #74).
 *
 * Вставляет картинку внутрь пары <!--SLOT:banner-top--> ... <!--/SLOT:banner-top-->
 * (под .tool-hero, перед формой) и добавляет page-scoped CSS в _cd_head_html.
 *
 * Защита: снимок мет в ~/backups/qr-banner-2026-11-17, сверка результата
 * с ожидаемой строкой, автоматический откат при расхождении.
 */

$id   = 74;
$body = get_post_meta($id, '_cd_body_html', true);
$head = get_post_meta($id, '_cd_head_html', true);

if (!is_string($body) || $body === '' || !is_string($head) || $head === '') {
    fwrite(STDERR, "FAIL: пустые меты 74 (_cd_body_html / _cd_head_html)\n");
    exit(1);
}

$backup = '/home/n/novidesiru/backups/qr-banner-2026-11-17';
if (!is_dir($backup)) { @mkdir($backup, 0755, true); }
file_put_contents($backup . '/body-before.html', $body);
file_put_contents($backup . '/head-before.html', $head);
file_put_contents('/tmp/qr-banner-body-before.html', $body);
file_put_contents('/tmp/qr-banner-head-before.html', $head);

echo 'before: body ' . strlen($body) . ' B sha=' . substr(hash('sha256', $body), 0, 12)
   . ', head ' . strlen($head) . ' B sha=' . substr(hash('sha256', $head), 0, 12) . "\n";

$block = '<!--SLOT:banner-top-->' . "\n"
       . '    <div class="container qr-banner">' . "\n"
       . '      <img src="/media/uploads/qr-generator-banner.webp" width="1440" height="720"' . "\n"
       . '           alt="Монстрик фотографирует QR-код на телефоне, колибри держит табличку с QR-кодом — генератор QR-кодов CalcDoc" decoding="async" />' . "\n"
       . '    </div>' . "\n"
       . '    <!--/SLOT:banner-top-->';

$css = "\n<style id=\"qr-banner-css\">\n"
     . ".qr-banner{padding:16px 0 0}\n"
     . ".qr-banner img{display:block;width:100%;height:auto;border-radius:16px;border:1px solid var(--border)}\n"
     . ".qr-banner+.section{padding-top:28px}\n"
     . "@media (max-width:600px){.qr-banner{padding-top:8px}.qr-banner img{border-radius:12px}}\n"
     . "</style>\n";

$fail = null;
$changed = 0;
$body_expected = null;
$head_expected = null;

if (strpos($body, 'qr-banner') !== false) {
    echo "body: баннер уже есть, вставку пропускаю\n";
} else {
    $matches = 0;
    $expected = preg_replace_callback(
        '#<!--SLOT:banner-top-->\s*<!--/SLOT:banner-top-->#',
        function () use ($block) { return $block; },
        $body, 1, $matches
    );
    if ($matches !== 1 || !is_string($expected)) {
        fwrite(STDERR, "FAIL: пара SLOT:banner-top найдена не один раз (matches=$matches)\n");
        exit(1);
    }
    update_post_meta($id, '_cd_body_html', wp_slash($expected));
    $body_expected = $expected;
    $changed++;
}

if (strpos($head, 'qr-banner-css') !== false) {
    echo "head: CSS уже есть, пропускаю\n";
} else {
    $head_expected = rtrim($head) . "\n" . $css;
    update_post_meta($id, '_cd_head_html', wp_slash($head_expected));
    $changed++;
}

$body_new = get_post_meta($id, '_cd_body_html', true);
$head_new = get_post_meta($id, '_cd_head_html', true);

if ($body_expected !== null && $body_new !== $body_expected) { $fail = 'body не совпал с ожидаемым'; }
if ($head_expected !== null && $head_new !== $head_expected) { $fail = 'head не совпал с ожидаемым'; }
if ($fail === null && substr_count($body_new, 'qr-generator-banner.webp') !== 1) { $fail = 'в body не ровно одна ссылка на картинку'; }
if ($fail === null && strpos($body_new, '<!--SLOT:banner-top-->') === false) { $fail = 'слот banner-top исчез'; }
if ($fail === null && preg_match('#<!--SLOT:banner-top-->\s*<!--/SLOT:banner-top-->#', $body_new)) { $fail = 'слот banner-top остался пустым'; }
if ($fail === null && strpos($head_new, '.qr-banner') === false) { $fail = 'в head нет CSS .qr-banner'; }
if ($fail === null && !file_exists('/home/n/novidesiru/public_html/media/uploads/qr-generator-banner.webp')) { $fail = 'нет файла картинки на сервере'; }

if ($fail !== null) {
    update_post_meta($id, '_cd_body_html', wp_slash($body));
    update_post_meta($id, '_cd_head_html', wp_slash($head));
    fwrite(STDERR, 'FAIL: ' . $fail . ' — меты восстановлены из снимка' . "\n");
    exit(1);
}

echo 'after: body ' . strlen($body_new) . ' B sha=' . substr(hash('sha256', $body_new), 0, 12)
   . ', head ' . strlen($head_new) . ' B sha=' . substr(hash('sha256', $head_new), 0, 12) . "\n";
echo 'changed=' . $changed . "\nOK\n";