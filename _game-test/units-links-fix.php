<?php
/* units-links-fix.php — перелинковка кластера units (13.10.2026).
   1) у каждой ОПУБЛИКОВАННОЙ подстраницы блок «Смотрите также» пересобирается ровно так же,
      как его отдаст панель: pgen_build_content()['related'] = хаб + обратная пара + ВСЕ
      опубликованные пары своей категории (после правки pgen_neighbors());
   2) на хабе /converters/unit-converter/ появляется блок «Готовые конвертеры пар единиц» —
      все 20 пар по категориям (масса / длина / температура).
   Идемпотентно (повтор — «уже актуально»), каждый изменённый файл копируется в бэкап.
   Запуск:  php _game-test\units-links-fix.php            (только отчёт)
            php _game-test\units-links-fix.php --apply    (записать) */
declare(strict_types=1);

$apply = in_array('--apply', $argv, true);
$root  = dirname(__DIR__);
$inc   = $root . '/admin-panel-x7k2/inc/';
require $inc . 'config.php';
require $inc . 'auth.php';
require $inc . 'ui.php';
require $inc . 'pgen.php';

$backup = $root . '/_backup/2026-10-13-units-links/after';
if ($apply && !is_dir($backup)) { mkdir($backup, 0777, true); }

function eol_of(string $s): string { return (strpos($s, "\r\n") !== false) ? "\r\n" : "\n"; }
function esc_html(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }

/** Блок «Смотрите также» в формате рендера панели (см. pgen.php, вывод $related). */
function links_block(array $related, string $eol): string {
    $out = $eol . '        <span class="eyebrow">Смотрите также</span>' . $eol . '        <div class="seo-links">' . $eol;
    foreach ($related as $r) {
        $out .= '          <a href="' . esc_html((string)$r['url']) . '">' . esc_html((string)$r['title']) . '</a>' . $eol;
    }
    return $out . '        </div>' . $eol;
}

/* ── данные: опубликованные пары по категориям ── */
$pub = array();
foreach (pgen_items() as $it) {
    if ((string)($it['status'] ?? '') !== 'published') { continue; }
    $pair = pgen_pair((string)($it['key'] ?? ''));
    if ($pair === null) { continue; }
    $pub[] = $pair;
}
$byCat = array();
foreach ($pub as $p) { $byCat[(string)$p['category']][] = $p; }
echo 'опубликованных пар: ' . count($pub) . PHP_EOL;
foreach ($byCat as $c => $ps) { echo '  ' . $c . ': ' . count($ps) . PHP_EOL; }

$changed = 0; $skipped = 0; $errors = array();

/* ── 1. подстраницы ── */
foreach ($pub as $pair) {
    $abs = $root . '/' . PGEN_SITE_DIR . '/' . (string)$pair['slug'] . '/index.html';
    if (!is_file($abs)) { $errors[] = 'нет файла: ' . $pair['slug']; continue; }
    $html = (string)file_get_contents($abs);
    $eol  = eol_of($html);
    $f    = pgen_build_content($pair);
    $want = links_block((array)$f['related'], $eol);

    $re = '#\n?\r?\n?        <span class="eyebrow">Смотрите также</span>\r?\n        <div class="seo-links">.*?        </div>\r?\n#s';
    if (!preg_match($re, $html, $m)) { $errors[] = 'не найден блок ссылок: ' . $pair['slug']; continue; }
    $cur = str_replace(array("\r\n", "\r"), "\n", $m[0]);
    $norm = str_replace(array("\r\n", "\r"), "\n", $want);
    if (trim($cur) === trim($norm)) { $skipped++; continue; }

    $new = preg_replace($re, str_replace('\\', '\\\\', $want), $html, 1, $cnt);
    if ($cnt !== 1 || $new === null) { $errors[] = 'не заменилось: ' . $pair['slug']; continue; }
    if ($apply) {
        copy($abs, $backup . '/' . $pair['slug'] . '.index.html.before');
        file_put_contents($abs, $new);
    }
    $changed++;
    echo ($apply ? '  OK  ' : '  ~   ') . $pair['slug'] . ' → ссылок ' . count((array)$f['related']) . PHP_EOL;
}

/* ── 2. хаб ── */
$hubAbs = $root . '/' . PGEN_SITE_DIR . '/index.html';
$hub = (string)file_get_contents($hubAbs);
$eolHub = eol_of($hub);
$anchorHub = '    <!--SLOT:banner-mid-->';
if (strpos($hub, 'Готовые конвертеры пар единиц') !== false) {
    echo '  хаб: блок уже есть' . PHP_EOL;
    $skipped++;
} elseif (strpos($hub, $anchorHub) === false) {
    $errors[] = 'на хабе не найден якорь SLOT:banner-mid';
} else {
    $block  = '        <span class="eyebrow">Переводы единиц по парам</span>' . $eolHub;
    $block .= '        <h2>Готовые конвертеры пар единиц</h2>' . $eolHub;
    $block .= '        <p>Частые пары вынесены в отдельные страницы: на каждой — таблица перевода, формула и пример расчёта. Выберите нужную пару.</p>' . $eolHub;
    $names = array('mass' => 'Масса', 'length' => 'Длина', 'temp' => 'Температура');
    foreach (array('mass', 'length', 'temp') as $cat) {
        if (empty($byCat[$cat])) { continue; }
        $block .= '        <h3>' . $names[$cat] . '</h3>' . $eolHub . '        <div class="seo-links">' . $eolHub;
        foreach ($byCat[$cat] as $p) {
            $block .= '          <a href="' . esc_html(pgen_url($p)) . '">' . esc_html(mb_strtolower(mb_substr((string)$p['title'], 0, 1, 'UTF-8'), 'UTF-8') . mb_substr((string)$p['title'], 1, null, 'UTF-8')) . '</a>' . $eolHub;
        }
        $block .= '        </div>' . $eolHub;
    }
    $block .= PHP_EOL;
    $new = str_replace($anchorHub, $block . $anchorHub, $hub);
    if ($apply) {
        copy($hubAbs, $backup . '/_hub.index.html.before');
        file_put_contents($hubAbs, $new);
    }
    $changed++;
    echo ($apply ? '  OK  ' : '  ~   ') . 'хаб: добавлен блок «Готовые конвертеры пар единиц» (20 ссылок)' . PHP_EOL;
}

echo PHP_EOL . 'итог: ' . ($apply ? 'ЗАПИСАНО' : 'к записи') . ' — файлов ' . $changed . ', уже актуальных ' . $skipped . ', ошибок ' . count($errors) . PHP_EOL;
foreach ($errors as $e) { echo '  ОШИБКА: ' . $e . PHP_EOL; }
if ($changed === 0 && count($errors) === 0) { echo 'нечего менять — перелинковка уже на месте' . PHP_EOL; }
exit(count($errors) > 0 ? 1 : 0);
