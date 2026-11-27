<?php
/* _game-test/pgen-verdict.php — вердикт по партиям трекера pSEO.

   Что делает:
     • печатает состояние трекера (партии и их URL со статусами);
     • с ключом --check прогоняет настоящую проверку «Проверить (GSC)» —
       URL Inspection API (Google) — по каждой партии;
     • печатает счётчик страниц в индексе Яндекса (seo_ya_index_count).

   Запуск: php -d extension=pdo_sqlite _game-test/pgen-verdict.php [--check]
   Ничего не публикует; меняет только статусы трекера в content/seo/gsc.sqlite
   (перед прогоном делается копия — см. pgen-verdict.ps1). */

declare(strict_types=1);

require __DIR__ . '/../admin-panel-x7k2/inc/config.php';
require __DIR__ . '/../admin-panel-x7k2/inc/pgen.php';
require __DIR__ . '/../admin-panel-x7k2/inc/seo-batches.php';
require __DIR__ . '/../admin-panel-x7k2/inc/seo-yandex.php';

if (function_exists('set_time_limit')) { @set_time_limit(300); }

function line(string $s = ''): void { echo $s . "\n"; }

function dump_batches(): void {
    $batches = seo_batch_list();
    if (count($batches) === 0) { line('  партий нет'); return; }
    foreach ($batches as $b) {
        line(sprintf('  #%d  %s  cluster=%s  status=%s  source=%s  в индексе=%d/%d  проверено=%s',
            (int)$b['id'], (string)$b['name'], (string)$b['cluster'], (string)$b['status'],
            (string)$b['source'], (int)$b['indexed'], (int)$b['total'], (string)$b['checked_at']));
        foreach (seo_batch_units((int)$b['id']) as $u) {
            $srcLbl = function_exists('seo_batch_source_label') ? seo_batch_source_label($u) : '';
            line(sprintf('      %-11s %-26s %s%s',
                (string)$u['status'], $srcLbl, (string)$u['url'],
                ((string)$u['note'] !== '') ? ('   [' . (string)$u['note'] . ']') : ''));
        }
    }
}

$doCheck = in_array('--check', $argv, true);

line('=== Трекер партий pSEO (content/seo/gsc.sqlite) ===');
dump_batches();

if ($doCheck) {
    line('');
    line('=== Свежая проверка «Проверить (GSC)» — URL Inspection API ===');
    foreach (seo_batch_list() as $b) {
        $res = seo_batch_check((int)$b['id']);
        line(sprintf('  #%d: ok=%s  checked=%d  indexed=%d  not_indexed=%d  errors=%d  method=%s  percent=%s',
            (int)$b['id'], $res['ok'] ? 'да' : 'нет', (int)$res['checked'], (int)$res['indexed'],
            (int)$res['not_indexed'], (int)$res['errors'], (string)$res['method'],
            var_export($res['percent'], true)));
        if ((string)$res['error'] !== '') { line('      error: ' . (string)$res['error']); }
    }
    line('');
    line('=== Трекер после проверки ===');
    dump_batches();
}

line('');
line('=== Яндекс: страниц в индексе (seo_ya_index_count) ===');
line('  indexed_yandex = ' . var_export(seo_ya_index_count(), true));
line('  последние значения indexed_yandex по дням:');
$pdo = seo_gsc_pdo();
foreach ($pdo->query('SELECT date, indexed_yandex FROM seo_daily_stats WHERE indexed_yandex IS NOT NULL ORDER BY date DESC LIMIT 10') as $r) {
    line('      ' . (string)$r['date'] . ' → ' . (string)$r['indexed_yandex']);
}
