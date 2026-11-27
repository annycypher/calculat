<?php
/**
 * Проверка правил перезаписи после смены схемы адресов.
 * Запуск: wp.cmd eval-file _migration\_tools\check-rules.php
 * Результат пишется в файл — вывод консоли в этом окружении теряется.
 */

$out = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\rules.txt';

flush_rewrite_rules(false);
update_option('calcdoc_urls_version', CALCDOC_URLS_VERSION);

$rules = (array) get_option('rewrite_rules');
$lines = array();

foreach ($rules as $pattern => $query) {
    $clean = ltrim((string) $pattern, '^');

    if (preg_match('#^(glossary|converters|generators|calculators|units|\(\[\^/\]\+\)\\\.html)#', $clean)) {
        $lines[] = $clean . '  =>  ' . $query;
    }
}

$lines[] = '--- всего правил: ' . count($rules);

$terms = get_terms(array('taxonomy' => 'tool_cat', 'hide_empty' => false));
$lines[] = '--- категории:';

foreach ((array) $terms as $term) {
    if ($term instanceof WP_Term) {
        $lines[] = $term->slug . ' (' . $term->name . ') base=' . calcdoc_tool_cat_base((int) $term->term_id)
            . ' link=' . get_term_link($term);
    }
}

$lines[] = '--- home=' . home_url('/');

file_put_contents($out, implode("\n", $lines) . "\n");
