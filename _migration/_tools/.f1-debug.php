<?php
if (!defined('ABSPATH')) { exit; }

$title = 'Калькулятор вкладов онлайн — расчёт процентов по вкладу';
$desc  = 'Калькулятор вкладов онлайн — точный расчёт процентов по вкладу с капитализацией и пополнениями. Без регистрации, бесплатно. Результат сразу на экране.';
echo 'input title len: ', mb_strlen($title), ' desc len: ', mb_strlen($desc), PHP_EOL;

$html = '<html><head><title>' . $title . '</title><meta name="description" content="' . $desc . '"></head>'
    . '<body><main><h1>Калькулятор вкладов</h1><p>Калькулятор вкладов считает доход по вкладу за минуту.</p></main></body></html>';

$p = calcdoc_seo_parse($html);
echo 'parsed title len: ', mb_strlen((string) $p['title']), ' -> ', (string) $p['title'], PHP_EOL;
echo 'parsed desc len: ', mb_strlen((string) $p['description']), PHP_EOL;
echo 'words: ', (int) $p['words'], ' h1: ', count((array) $p['h1s']), ' links: ', count((array) $p['links']), PHP_EOL;
echo 'density: ', calcdoc_seo_density((string) $p['text'], 'калькулятор вкладов'), PHP_EOL;
echo 'has_key: ', calcdoc_seo_has_key((string) $p['text'], 'калькулятор вкладов') ? 'yes' : 'no', PHP_EOL;
echo 'tokens: ', implode('|', array_slice(calcdoc_seo_tokens((string) $p['text']), 0, 12)), PHP_EOL;
echo 'keytokens: ', implode('|', calcdoc_seo_tokens('калькулятор вкладов')), PHP_EOL;

foreach (calcdoc_seo_criteria() as $k => $c) {
    echo 'crit ', $k, ' w=', $c['w'], PHP_EOL;
}
echo 'sum w: ', array_sum(array_column(calcdoc_seo_criteria(), 'w')), PHP_EOL;
