<?php
/**
 * Разведка №2: где лежат карточки (в обоих мета-полях?) и непрерывны ли они.
 */
$pid = 8;
$re  = '#<a class="card" href="/blog/([a-z0-9-]+)/">.*?</a>#s';

foreach (array('_cd_main_html', '_cd_body_html') as $key) {
    $html = (string) get_post_meta($pid, $key, true);
    preg_match_all($re, $html, $m, PREG_OFFSET_CAPTURE);
    echo $key . ' len=' . strlen($html) . ' cards=' . count($m[0]) . PHP_EOL;

    if (!$m[0]) {
        continue;
    }

    $first = $m[0][0][1];
    $last  = $m[0][count($m[0]) - 1];
    $end   = $last[1] + strlen($last[0]);
    $between = substr($html, $first, $end - $first);

    /* Между карточками допустимы только переводы строк и пробелы. */
    $rest = preg_replace($re, '', $between);
    echo '  между карточками мусора: ' . strlen(trim($rest)) . PHP_EOL;
    echo '  до первой карточки: ' . json_encode(substr($html, max(0, $first - 60), 60), JSON_UNESCAPED_UNICODE) . PHP_EOL;
    echo '  после последней: ' . json_encode(substr($html, $end, 60), JSON_UNESCAPED_UNICODE) . PHP_EOL;
    echo '  main-обёртка: ' . (strpos($html, '<main') !== false ? 'есть' : 'нет') . PHP_EOL;
}
