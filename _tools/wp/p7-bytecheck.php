<?php
/**
 * p7-bytecheck.php — байт-в-байт сверка <title>, meta description и og:* (ПАКЕТ 7).
 *
 * Три источника: живой прод (p7-live.json), до-деплойный базлайн
 * (_backups/2026-12-04-pool3b/metas-012824.json, ОТЧЁТ-115), локальная копия
 * страниц в репозитории (p7-local-map.json). Сравнение строгое (===),
 * в отчёт идут sha1-префикс и длина каждого значения.
 *
 * Запуск: php p7-bytecheck.php <live.json> <base.json> <map.json> <root> <out.txt>
 */

declare(strict_types=1);

require __DIR__ . '/p7-head-lib.php';

$liveP = (string) ($argv[1] ?? '');
$baseP = (string) ($argv[2] ?? '');
$mapP  = (string) ($argv[3] ?? '');
$root  = rtrim((string) ($argv[4] ?? ''), "/\\");
$outP  = (string) ($argv[5] ?? '');

$live = json_decode((string) file_get_contents($liveP), true);
$base = json_decode((string) file_get_contents($baseP), true);
$map  = json_decode((string) file_get_contents($mapP), true);

$lines = array();
$ok = 0;
$bad = 0;
$badLines = 0;

foreach ($live as $r) {
    $url = (string) $r['url'];
    $L = array(
        'title' => (string) $r['title'],
        'description' => (string) $r['description'],
        'og' => (array) $r['og'],
    );

    $bl = bc_base_lookup($url, $base);
    $B = $bl['has'] ? bc_parse($bl['html']) : null;

    $rel = (string) ($map[$url] ?? '');
    $Loc = ($rel !== '' && is_file($root . '/' . $rel))
        ? bc_parse((string) file_get_contents($root . '/' . $rel), true)
        : null;

    $lines[] = str_repeat('=', 96);
    $lines[] = 'URL: ' . $url . '  status=' . $r['status'] . '  bytes=' . $r['bytes'];
    $lines[] = 'базлайн: ' . $bl['src'] . '   локальная копия: ' . ($rel === '' ? '(нет)' : $rel);
    $lines[] = sprintf("%-15s | %-19s | %-19s | %-19s | %s", 'поле', 'прод', 'базлайн', 'локально', 'итог');

    $keys = array('title', 'description');
    foreach (array_keys($L['og']) as $k) {
        $keys[] = 'og:' . $k;
    }
    if ($B !== null) {
        foreach (array_keys($B['og']) as $k) {
            if (!in_array('og:' . $k, $keys, true)) {
                $keys[] = 'og:' . $k;
            }
        }
    }

    $pageOk = true;

    foreach ($keys as $key) {
        $slot = $key === 'title' || $key === 'description' ? $key : substr($key, 3);

        $lv = $key === 'title' || $key === 'description' ? $L[$key] : (string) ($L['og'][$slot] ?? '');
        $bv = $B === null ? null : ($key === 'title' || $key === 'description' ? $B[$key] : (string) ($B['og'][$slot] ?? ''));
        $vv = $Loc === null ? null : ($key === 'title' || $key === 'description' ? $Loc[$key] : (string) ($Loc['og'][$slot] ?? ''));

        $verdict = array();
        if ($bv !== null) {
            $verdict[] = ($bv === $lv) ? 'базлайн=' : 'БАЗЛАЙН≠';
        }
        if ($vv !== null) {
            $verdict[] = ($vv === $lv) ? 'локально=' : 'ЛОКАЛЬНО≠';
        }

        $lineOk = !in_array('БАЗЛАЙН≠', $verdict, true) && !in_array('ЛОКАЛЬНО≠', $verdict, true);
        if (!$lineOk) {
            $pageOk = false;
            $badLines++;
        }

        $fmt = static function (?string $v): string {
            return $v === null ? '—' : sha1($v) . '/' . strlen($v);
        };

        $lines[] = sprintf(
            "%-15s | %-19s | %-19s | %-19s | %s",
            $key,
            substr($fmt($lv), 0, 19),
            substr($fmt($bv), 0, 19),
            substr($fmt($vv), 0, 19),
            implode(' ', $verdict)
        );

        if (!$lineOk) {
            $lines[] = '    прод    : ' . $lv;
            if ($bv !== null && $bv !== $lv) {
                $lines[] = '    базлайн : ' . $bv;
            }
            if ($vv !== null && $vv !== $lv) {
                $lines[] = '    локально: ' . $vv;
            }
        }
    }

    $lines[] = 'ИТОГ: ' . ($pageOk ? 'OK — все поля байт-в-байт' : 'ЕСТЬ РАСХОЖДЕНИЯ');
    $pageOk ? $ok++ : $bad++;
}

$lines[] = str_repeat('=', 96);
$lines[] = sprintf('страниц: %d; полностью совпали: %d; с расхождениями: %d; строк расхождений: %d', count($live), $ok, $bad, $badLines);

file_put_contents($outP, implode("\n", $lines) . "\n");
printf("страниц %d; OK %d; расхождения %d; строк %d -> %s\n", count($live), $ok, $bad, $badLines, $outP);
