<?php
/**
 * p7-prodcmp.php — сравнить меты ПРОДА с до-деплойным базлайном (ПАКЕТ 7).
 *
 * Вход: <prod-metas.json>, <base.json> (metas-012824.json)
 * Выход: по каждой записи — совпали ли _cd_head_html / _cd_main_html / _cd_body_html
 *        (sha256 + длина), плюс значение _cd_og_image на проде.
 */

declare(strict_types=1);

$prod = json_decode((string) file_get_contents($argv[1]), true);
$base = json_decode((string) file_get_contents($argv[2]), true);

$lines = array();
$same = 0;
$diff = 0;

foreach ($base['posts'] as $id => $b) {
    if (!isset($prod['posts'][$id])) {
        $lines[] = sprintf("%-6s ОТСУТСТВУЕТ на проде (slug=%s)", $id, $b['slug'] ?? '?');
        $diff++;
        continue;
    }
    $p = $prod['posts'][$id];

    $cmp = array();
    foreach (array('_cd_head_html', '_cd_main_html', '_cd_body_html') as $k) {
        $bh = (string) ($b[$k] ?? '');
        $ph = (string) ($p[$k] ?? '');
        $cmp[$k] = array(
            'same' => hash('sha256', $bh) === hash('sha256', $ph),
            'len_base' => strlen($bh),
            'len_prod' => strlen($ph),
        );
    }

    $allSame = $cmp['_cd_head_html']['same'] && $cmp['_cd_main_html']['same'] && $cmp['_cd_body_html']['same'];
    $allSame ? $same++ : $diff++;

    $og = (string) ($p['_cd_og_image'] ?? '');

    $lines[] = sprintf(
        "%-6s %-14s %-34s head=%s(%d/%d) main=%s(%d/%d) body=%s  og_image_meta=%s",
        $id,
        (string) $p['post_type'],
        (string) $p['slug'],
        $cmp['_cd_head_html']['same'] ? '=' : '≠',
        $cmp['_cd_head_html']['len_base'],
        $cmp['_cd_head_html']['len_prod'],
        $cmp['_cd_main_html']['same'] ? '=' : '≠',
        $cmp['_cd_main_html']['len_base'],
        $cmp['_cd_main_html']['len_prod'],
        $cmp['_cd_body_html']['same'] ? '=' : '≠',
        $og === '' ? '(пусто)' : $og
    );
}

$lines[] = str_repeat('-', 60);
$lines[] = sprintf('записей базлайна: %d; полностью совпали: %d; изменились: %d', count($base['posts']), $same, $diff);
$lines[] = 'raw_pages базлайна: ' . implode(', ', array_keys($base['raw_pages']));

/* og_image в raw-страницах прода */
$lines[] = '--- raw_pages прода (og_image из опции) ---';
foreach ((array) ($prod['raw_pages'] ?? array()) as $k => $v) {
    $lines[] = sprintf('  %-18s len_head=%d og_image=%s', $k, (int) $v['len_head'], (string) $v['og_image']);
}

file_put_contents($argv[3] ?? (__DIR__ . '/p7-prodcmp.out.txt'), implode("\n", $lines) . "\n");
echo implode("\n", array_slice($lines, -8)) . "\n";
