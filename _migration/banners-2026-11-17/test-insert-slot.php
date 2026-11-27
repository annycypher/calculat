<?php
/**
 * Проверка «вставить место под баннер» на запланированной статье #31.
 *
 * Статья ещё не опубликована, поэтому на живом сайте ничего не меняется.
 * В конце текст возвращается к прежнему виду, md5 сверяется.
 *
 * @package calcdoc-core
 */

$GLOBALS['cd_checks'] = 0;
$GLOBALS['cd_fails']  = 0;

function cd_check(string $name, bool $ok, string $extra = ''): void
{
    $GLOBALS['cd_checks']++;

    if (!$ok) {
        $GLOBALS['cd_fails']++;
    }

    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($extra !== '' ? ' — ' . $extra : '') . "\n";
}

$page   = 31;
$slot   = 'banner-mid';
$body   = (string) get_post_meta($page, CALCDOC_META_BODY_HTML, true);
$before = md5($body);
$ctx    = calcdoc_banner_context('post:' . $page);

cd_check('статья не опубликована', get_post_status($page) !== 'publish', (string) get_post_status($page));
cd_check('места ещё нет', strpos($body, '<!--SLOT:' . $slot . '-->') === false);

$result = calcdoc_banner_insert_slot($ctx, $slot);
cd_check('место вставлено', $result['ok'], $result['error']);

$after_body = (string) get_post_meta($page, CALCDOC_META_BODY_HTML, true);

cd_check('маркер появился', substr_count($after_body, '<!--SLOT:' . $slot . '-->') === 1);
cd_check('закрывающий появился', substr_count($after_body, '<!--/SLOT:' . $slot . '-->') === 1);
cd_check('текст изменился', md5($after_body) !== $before);

$second = calcdoc_banner_insert_slot($ctx, $slot);
cd_check('повторно не вставляется', !$second['ok'], $second['error']);

cd_check('main пересчитан',
    (string) get_post_meta($page, CALCDOC_META_MAIN_HTML, true) === calcdoc_body_parts($after_body)['inner']);

$pair  = '<!--SLOT:' . $slot . "-->\n<!--/SLOT:" . $slot . "-->\n";
$back  = preg_replace('#<!--SLOT:' . $slot . '-->\r?\n<!--/SLOT:' . $slot . '-->\r?\n#', '', $after_body, 1);
$saved = calcdoc_editor_save(array('kind' => 'post', 'id' => $page, 'key' => ''), (string) $back, true);

cd_check('возврат сохранён', (bool) $saved[0], implode(' ', $saved[1]));
cd_check('md5 вернулся', md5((string) get_post_meta($page, CALCDOC_META_BODY_HTML, true)) === $before);

$snapshots = calcdoc_editor_snapshots(array('kind' => 'post', 'id' => $page, 'key' => ''));
cd_check('в истории есть копии', count($snapshots) >= 2, (string) count($snapshots));

echo "\nchecks={$GLOBALS['cd_checks']} fails={$GLOBALS['cd_fails']}\n";
