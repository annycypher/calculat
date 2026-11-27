<?php
/* seo-submit-maps.php — отправка карт сайта в Google Search Console и Яндекс.Вебмастер.
 *
 * Зачем: после публикации 20 страниц 27.11.2026 нужно заново отдать карты поисковикам.
 * Работает на проде через wp-load и функции плагина:
 *   GSC     — calcdoc_gsc_key(), calcdoc_gsc_site(), calcdoc_gsc_access_token(), calcdoc_gsc_http();
 *   Вебмастер — calcdoc_yandex_access_token(), calcdoc_yandex_http(), calcdoc_yandex_user_id(), calcdoc_yandex_host_id().
 *
 * Запуск (на проде, из /tmp):
 *   php8.2 seo-submit-maps.php --dry    — только проверить доступность функций/ключей, ничего не отправлять;
 *   php8.2 seo-submit-maps.php          — отправить sitemap.xml и sitemap-units.xml и показать статусы.
 *
 * Повторный запуск безопасен: отправка карты идемпотентна.
 */

declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$smDry  = in_array('--dry', $argv ?? array(), true);
$smSite = 'https://calc-doc.ru';
$smMaps = array($smSite . '/sitemap.xml', $smSite . '/sitemap-units.xml');

$out = array('dry' => $smDry, 'gsc' => array(), 'yandex' => array());

/* ───── Google Search Console ───── */
$smKey = function_exists('calcdoc_gsc_key') ? calcdoc_gsc_key() : null;
if (!$smKey) {
    $out['gsc']['error'] = 'нет сервисного ключа calcdoc_gsc_key';
} else {
    try {
        $smGscSite = calcdoc_gsc_site($smKey);
        $out['gsc']['site'] = $smGscSite;
        $smToken = calcdoc_gsc_access_token($smKey, true);

        foreach ($smMaps as $smMap) {
            if ($smDry) { $out['gsc']['submit'][$smMap] = 'dry'; continue; }
            $smUrl = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($smGscSite)
                   . '/sitemaps/' . rawurlencode($smMap);
            $smRes = calcdoc_gsc_http($smUrl, 'PUT', array('Authorization' => 'Bearer ' . $smToken, 'Content-Length' => '0'));
            $out['gsc']['submit'][$smMap] = array(
                'code' => $smRes['code'],
                'body' => mb_substr((string) $smRes['body'], 0, 300),
            );
        }

        $smListUrl = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($smGscSite) . '/sitemaps';
        $smList    = calcdoc_gsc_http($smListUrl, 'GET', array('Authorization' => 'Bearer ' . $smToken));
        $out['gsc']['list_code'] = $smList['code'];
        $smJson = json_decode((string) $smList['body'], true);
        if (is_array($smJson['sitemap'] ?? null)) {
            foreach ($smJson['sitemap'] as $smRow) {
                $out['gsc']['list'][] = array(
                    'path'           => $smRow['path'] ?? '',
                    'lastSubmitted'  => $smRow['lastSubmitted'] ?? '',
                    'lastDownloaded' => $smRow['lastDownloaded'] ?? '',
                    'isPending'      => $smRow['isPending'] ?? false,
                    'errors'         => $smRow['errors'] ?? 0,
                    'warnings'       => $smRow['warnings'] ?? 0,
                    'submitted'      => $smRow['contents'][0]['submitted'] ?? null,
                );
            }
        } else {
            $out['gsc']['list_raw'] = mb_substr((string) $smList['body'], 0, 400);
        }
    } catch (Throwable $e) {
        $out['gsc']['error'] = $e->getMessage();
    }
}

/* ───── Яндекс.Вебмастер ───── */
if (!function_exists('calcdoc_yandex_user_id') || !function_exists('calcdoc_yandex_http')) {
    $out['yandex']['error'] = 'нет функций yandex.php';
} else {
    try {
        $smUid = calcdoc_yandex_user_id();
        $smHid = $smUid > 0 ? calcdoc_yandex_host_id($smUid) : '';
        $out['yandex']['user_id'] = $smUid;
        $out['yandex']['host_id'] = $smHid;

        if ($smUid > 0 && $smHid !== '') {
            $smYToken = calcdoc_yandex_access_token(true);
            $smBase   = (defined('CALCDOC_YANDEX_API') ? CALCDOC_YANDEX_API : 'https://api.webmaster.yandex.net/v4')
                      . '/user/' . $smUid . '/hosts/' . rawurlencode($smHid) . '/sitemaps';
            $smHdr    = array('Authorization' => 'OAuth ' . $smYToken, 'Accept' => 'application/json');

            foreach ($smMaps as $smMap) {
                if ($smDry) { $out['yandex']['submit'][$smMap] = 'dry'; continue; }
                /* Яндекс ждёт sitemap-id в двойном URL-кодировании: иначе Jetty ругается
                   «Ambiguous URI path separator» на %2F внутри пути. */
                $smRes = calcdoc_yandex_http($smBase . '/' . rawurlencode(rawurlencode($smMap)), 'POST', $smHdr, '');
                $out['yandex']['submit'][$smMap] = array(
                    'ok'    => (bool) ($smRes[0] ?? false),
                    'code'  => (int) ($smRes[3] ?? 0),
                    'error' => (string) ($smRes[2] ?? ''),
                );
            }

            $smYList = calcdoc_yandex_http($smBase . '/', 'GET', $smHdr);
            $out['yandex']['list'] = array(
                'ok'       => (bool) ($smYList[0] ?? false),
                'code'     => (int) ($smYList[3] ?? 0),
                'error'    => (string) ($smYList[2] ?? ''),
                'sitemaps' => array_slice((array) ($smYList[1]['sitemaps'] ?? array()), 0, 5),
            );
        }
    } catch (Throwable $e) {
        $out['yandex']['error'] = $e->getMessage();
    }
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
