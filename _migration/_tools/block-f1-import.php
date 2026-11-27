<?php
/**
 * _migration/_tools/block-f1-import.php — перенос данных SEO (БЛОК F1)
 * из зеркала старой панели в WordPress.
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-f1-import.php
 *
 * Что переносится (идемпотентно — повторный прогон не дублирует):
 *   content/seo/gsc.sqlite → seo_daily_stats в wp_cd_gsc_daily,
 *                            seo_queries     в wp_cd_gsc_queries;
 *   content/seo/gsc.sqlite → psi_pages / psi_results в wp_cd_psi_pages / wp_cd_psi_results;
 *   content/seo.json       → ключи страниц в опцию calcdoc_seo_keywords;
 *   ключ Service Account   → calcdoc_gsc_key, ТОЛЬКО если ключа ещё нет;
 *   ключ PSI               → calcdoc_psi_key, ТОЛЬКО если пусто;
 *   сайт GSC               → calcdoc_gsc_settings (site, sites), если не выбран.
 *
 * Секреты не печатаются: в отчёте только email сервисного аккаунта и маска ключа PSI.
 * Cron-токены старой панели НЕ переносятся — новые выдаёт сам плагин.
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

/** Зеркало прода по умолчанию. */
if (!defined('CDF1_MIRROR')) {
    define(
        'CDF1_MIRROR',
        'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\backup\\prod-2026-10-27'
        . '\\public_html\\content\\'
    );
}

/** Маска секрета: первые 6 и последние 4 знака. */
function cdf1_mask(string $value): string
{
    $value = trim($value);

    if ($value === '') {
        return '(пусто)';
    }

    if (mb_strlen($value) <= 12) {
        return mb_substr($value, 0, 2) . '…';
    }

    return mb_substr($value, 0, 6) . '…' . mb_substr($value, -4);
}

/** Прочитать SQLite старой панели. */
function cdf1_pdo(string $file): ?PDO
{
    if (!is_file($file) || !extension_loaded('pdo_sqlite')) {
        return null;
    }

    try {
        return new PDO('sqlite:' . $file, null, null, array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ));
    } catch (Exception $e) {
        echo 'SQLite: ', $e->getMessage(), PHP_EOL;

        return null;
    }
}

/* Только объявления помощников — для block-f1-test.php. */
if (defined('CDF1_LIB_ONLY')) {
    return;
}

/* ── 1. GSC: дневные итоги и запросы ── */
$pdo     = cdf1_pdo(CDF1_MIRROR . 'seo\\gsc.sqlite');
$daily   = 0;
$queries = 0;

if ($pdo !== null) {
    foreach ($pdo->query('SELECT * FROM seo_daily_stats ORDER BY date')->fetchAll() as $row) {
        $wpdb->replace(calcdoc_core_table('gsc_daily'), array(
            'day'          => (string) $row['date'],
            'engine'       => 'gsc',
            'clicks'       => (int) $row['gsc_clicks'],
            'impressions'  => (int) $row['gsc_impressions'],
            'ctr'          => (float) $row['gsc_ctr'],
            'avg_position' => (float) $row['gsc_avg_position'],
            'created_at'   => (string) ($row['created_at'] ?? current_time('mysql')),
        ), array('%s', '%s', '%d', '%d', '%f', '%f', '%s'));
        $daily++;
    }

    $hasQEngine = false;
    foreach ($pdo->query('PRAGMA table_info(seo_queries)')->fetchAll() as $col) {
        if (($col['name'] ?? '') === 'engine') {
            $hasQEngine = true;
        }
    }

    $wpdb->query('DELETE FROM ' . calcdoc_core_table('gsc_queries') . " WHERE engine = 'gsc'");

    foreach ($pdo->query('SELECT * FROM seo_queries ORDER BY id')->fetchAll() as $row) {
        $engine = $hasQEngine ? (string) ($row['engine'] ?? 'gsc') : 'gsc';

        if ($engine !== 'gsc') {
            continue;   // Яндекс — Ф2
        }

        $ok = $wpdb->insert(calcdoc_core_table('gsc_queries'), array(
            'query'         => mb_substr((string) $row['query'], 0, 255),
            'page_url'      => mb_substr((string) $row['page_url'], 0, 255),
            'snapshot_date' => (string) $row['snapshot_date'],
            'engine'        => 'gsc',
            'impressions'   => (int) $row['impressions'],
            'clicks'        => (int) $row['clicks'],
            'position'      => (float) $row['position'],
            'ctr'           => (float) $row['ctr'],
        ), array('%s', '%s', '%s', '%s', '%d', '%d', '%f', '%f'));

        if ($ok !== false) {
            $queries++;
        }
    }
}

echo 'GSC daily: ', $daily, ' · queries: ', $queries, PHP_EOL;
echo 'GSC days in WP: ', calcdoc_gsc_days_count(), ' · latest: ', calcdoc_gsc_latest_day(), PHP_EOL;

/* ── 2. Ключ Service Account и выбранный сайт ── */
if (calcdoc_gsc_key() === null && $pdo !== null) {
    $keyFile = (string) $pdo->query("SELECT param_value FROM seo_settings WHERE param_name = 'gsc_key_file'")->fetchColumn();
    $keyPath = CDF1_MIRROR . 'seo\\' . $keyFile;
    $key     = is_file($keyPath) ? json_decode((string) file_get_contents($keyPath), true) : null;

    if (is_array($key) && isset($key['client_email'], $key['private_key'])) {
        calcdoc_gsc_key_save($key);
        echo 'GSC key: imported (', (string) $key['client_email'], ')', PHP_EOL;
    } else {
        echo 'GSC key: не найден в зеркале — загрузите вручную', PHP_EOL;
    }
} else {
    $key = calcdoc_gsc_key();
    echo 'GSC key: ', ($key === null ? 'нет' : 'уже сохранён (' . (string) $key['client_email'] . ')'), PHP_EOL;
}

if ($pdo !== null && calcdoc_gsc_setting('site') === '') {
    $site = (string) $pdo->query("SELECT param_value FROM seo_settings WHERE param_name = 'gsc_site'")->fetchColumn();

    if ($site !== '') {
        calcdoc_gsc_set_setting('site', $site);

        $sites = json_decode((string) $pdo->query("SELECT param_value FROM seo_settings WHERE param_name = 'gsc_sites'")->fetchColumn(), true);
        calcdoc_gsc_set_setting('sites', is_array($sites) ? $sites : array($site));
        echo 'GSC site: ', $site, PHP_EOL;
    }
}

/* ── 3. PageSpeed: ключ, страницы, история ── */
$psiPages = 0;
$psiRows  = 0;

if ($pdo !== null) {
    if (calcdoc_psi_key() === '') {
        $psiKey = (string) $pdo->query("SELECT param_value FROM seo_settings WHERE param_name = 'psi_api_key'")->fetchColumn();

        if ($psiKey !== '') {
            calcdoc_psi_set_key($psiKey);
            echo 'PSI key: imported (', cdf1_mask($psiKey), ')', PHP_EOL;
        }
    } else {
        echo 'PSI key: уже сохранён (', cdf1_mask(calcdoc_psi_key()), ')', PHP_EOL;
    }

    $map      = array();
    $psiTable = calcdoc_core_table('psi_pages');

    foreach ($pdo->query('SELECT * FROM psi_pages ORDER BY id')->fetchAll() as $page) {
        $url = (string) $page['url'];
        $id  = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$psiTable} WHERE url = %s", $url));

        if ($id === 0) {
            calcdoc_psi_add_page($url, (string) $page['label']);
            $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$psiTable} WHERE url = %s", $url));
            $psiPages++;
        }

        if ($id > 0) {
            $map[(int) $page['id']] = $id;

            if ((int) $page['active'] !== 1) {
                calcdoc_psi_set_active($id, false);
            }
        }
    }

    $results = calcdoc_core_table('psi_results');

    foreach ($pdo->query('SELECT * FROM psi_results ORDER BY id DESC')->fetchAll() as $row) {
        $newId = $map[(int) $row['page_id']] ?? 0;

        if ($newId === 0) {
            continue;
        }

        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$results} WHERE page_id = %d AND run_date = %s AND strategy = %s",
            $newId,
            (string) $row['run_date'],
            (string) $row['strategy']
        ));

        if ($exists > 0) {
            continue;
        }

        $ok = $wpdb->insert($results, array(
            'page_id'       => $newId,
            'run_date'      => (string) $row['run_date'],
            'strategy'      => (string) $row['strategy'],
            'score'         => (int) $row['score'],
            'fcp_ms'        => (int) $row['fcp_ms'],
            'lcp_ms'        => (int) $row['lcp_ms'],
            'cls'           => (float) $row['cls'],
            'tbt_ms'        => (int) $row['tbt_ms'],
            'ttfb_ms'       => (int) $row['ttfb_ms'],
            'crux_category' => $row['crux_category'] !== null ? (string) $row['crux_category'] : null,
            'prev_score'    => $row['prev_score'] !== null ? (int) $row['prev_score'] : null,
            'created_at'    => (string) ($row['created_at'] ?? current_time('mysql')),
        ), array('%d', '%s', '%s', '%d', '%d', '%d', '%f', '%d', '%d', '%s', '%d', '%s'));

        if ($ok !== false) {
            $psiRows++;
        }
    }
}

echo 'PSI pages: +', $psiPages, ' · results: +', $psiRows, ' · всего страниц: ', count(calcdoc_psi_pages()), PHP_EOL;

/* ── 4. Ключи страниц из seo.json ── */
$seoJson  = CDF1_MIRROR . 'seo.json';
$keywords = 0;

if (is_file($seoJson)) {
    $data  = json_decode((string) file_get_contents($seoJson), true);
    $saved = calcdoc_seo_keywords();

    foreach ((array) ($data['keywords'] ?? array()) as $rel => $word) {
        $rel  = (string) $rel;
        $word = trim((string) $word);

        if ($rel !== '' && $word !== '' && !isset($saved[$rel])) {
            $saved[$rel] = $word;
            $keywords++;
        }
    }

    update_option(CALCDOC_SEO_KEYWORDS_OPTION, $saved, false);
}

echo 'Ключей страниц: +', $keywords, ' · всего: ', count(calcdoc_seo_keywords()), PHP_EOL;

