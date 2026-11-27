<?php
/* _game-test/check-pgen-funcs.php — все ли функции, которые вызывает pgen.php, объявлены.
   Ловит опечатки в именах функций, которые php -l не видит. Ничего не пишет.
   Запуск:  php _game-test/check-pgen-funcs.php
*/
declare(strict_types=1);

$inc = dirname(__DIR__) . '/admin-panel-x7k2/inc/';
require $inc . 'config.php';
require $inc . 'auth.php';   // csrf_field, csrf_check, is_admin, flash (как в самом pgen.php)
require $inc . 'ui.php';
require $inc . 'pgen.php';
require $inc . 'seo-batches.php';
require_once $inc . 'seo-gsc.php';   // трекер уже подключил его require_once — второй заход только так
require $inc . 'wordstat.php';

$need = array(
    // новые для П.2/П.3
    'pgen_pairs_total', 'pgen_free_keys', 'pgen_next_preview', 'pgen_priority_enabled', 'pgen_priority_count',
    'pgen_queue', 'pgen_queue_set_priority', 'pgen_drop_unused_drafts', 'pgen_party_from_ready',
    'pgen_cron_index_check', 'pgen_index_check_save', 'pgen_new_party_id', 'pgen_priority_keys',
    'seo_gsc_inspect_url', 'seo_gsc_site', 'seo_gsc_key_load',
    'wordstat_pgen_queue', 'wordstat_pgen_queue_add', 'wordstat_pgen_queue_clear',
    'wordstat_pgen_queue_count', 'wordstat_pgen_slug_key', 'wordstat_pgen_suggest',
    // уже использовались страницей
    'seo_batch_list', 'seo_batch_create', 'seo_batch_delete', 'seo_batch_check', 'seo_batch_units',
    'seo_batch_unit_set', 'seo_batch_source_label', 'seo_batch_status_badge', 'seo_batch_selftest',
    'seo_batch_selftest_last', 'seo_batch_selftest_label', 'deploy_changes_count', 'deploy_changes_add',
    'pgen_items', 'pgen_parties', 'pgen_party_by_id', 'pgen_item_by_id', 'pgen_generate', 'pgen_qa',
    'pgen_qa_drafts', 'pgen_publish_party', 'pgen_can_publish', 'pgen_days_since_last', 'pgen_next_publish_date',
    'pgen_cluster_last_published', 'pgen_badge', 'pgen_url', 'pgen_pair', 'pgen_pairs',
    'badge', 'card_start', 'card_end', 'stat_card', 'panel_page_start', 'panel_page_end',
    'h', 'csrf_field', 'csrf_check', 'is_admin', 'fail', 'flash', 'panel_url', 'log_action',
    'json_read', 'json_write', 'ensure_dir',
    // заведомо несуществующая — контроль, что проверка умеет находить проблемы
    'pgen_should_never_exist',
);

$miss = array();
foreach ($need as $f) { if (!function_exists($f)) { $miss[] = $f; } }

echo 'Проверено функций: ' . count($need) . PHP_EOL;
echo 'Отсутствуют: ' . (count($miss) ? implode(', ', $miss) : 'нет') . PHP_EOL;

$onlyControlMissing = (count($miss) === 1 && $miss[0] === 'pgen_should_never_exist');
if (!$onlyControlMissing) { echo 'ПРОБЛЕМА: не хватает функций, которые вызывает pgen.php' . PHP_EOL; exit(1); }
echo 'ОК: все нужные функции объявлены (кроме контрольной «несуществующей»)' . PHP_EOL;
exit(0);
