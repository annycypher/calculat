<?php
/* inc/seo-batches.php — трекер партий pSEO (Фаза 2, 28.09.2026).

   Отслеживает индексацию партий pSEO-страниц кластера «units»: партия = набор URL,
   у каждого URL статус pending / indexed / not_indexed. Владелец отмечает статус вручную,
   либо запускает авто-проверку через URL Inspection API (Google Search Console): «в индексе»
   ставится только при verdict PASS, текст покрытия Google сохраняется в поле note. Показы из
   seo_queries используются лишь как доказательство «в индексе» и только когда API недоступен —
   «не в индексе» без ответа Google не выставляется.

   URL партии берутся ТОЛЬКО из ОПУБЛИКОВАННЫХ партий pgen (status = published), а не из
   свободных пар датасета: иначе в трекер попадали пары, которых на сайте нет. Повторное
   добавление партии с тем же набором URL отклоняется — двойной клик дублей не создаёт.

   Хранилище — SQLite (content/seo/gsc.sqlite, PDO): таблицы seo_batches и seo_batch_units.
   PHP 7.1: без стрелочных функций, типизированных свойств, ??= и функций 7.2+.
*/
declare(strict_types=1);

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/seo-gsc.php';

/* URL заведомо несуществующей страницы — вторая точка контрольного теста проверки. */
const SEO_BATCH_SELFTEST_404 = '/converters/unit-converter/test-404-xyz/';

/* ── Схема ── */
function seo_batch_init(): void {
    $pdo = seo_gsc_pdo();
    $pdo->exec('CREATE TABLE IF NOT EXISTS seo_batches (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        cluster TEXT NOT NULL,
        name TEXT NOT NULL,
        created_at TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT \'active\',
        checked_at TEXT DEFAULT NULL,
        indexed INTEGER NOT NULL DEFAULT 0,
        total INTEGER NOT NULL DEFAULT 0
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS seo_batch_units (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        batch_id INTEGER NOT NULL,
        url TEXT NOT NULL,
        slug TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT \'pending\',
        checked_at TEXT DEFAULT NULL
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_batch_units_batch ON seo_batch_units (batch_id)');
    seo_batch_migrate();
}

/* ── Миграции: добавляем колонки, которых нет в базе, созданной до 29.09.2026 ──
   seo_batches.source — откуда взяты URL партии (published / manual);
   seo_batch_units.note — текст покрытия Google или пояснение проверки. */
function seo_batch_migrate(): void {
    $pdo = seo_gsc_pdo();
    $have = array();
    foreach ($pdo->query('PRAGMA table_info(seo_batches)')->fetchAll() as $c) { $have[(string)$c['name']] = true; }
    if (!isset($have['source'])) {
        $pdo->exec('ALTER TABLE seo_batches ADD COLUMN source TEXT NOT NULL DEFAULT \'\'');
    }
    $have = array();
    foreach ($pdo->query('PRAGMA table_info(seo_batch_units)')->fetchAll() as $c) { $have[(string)$c['name']] = true; }
    if (!isset($have['note'])) {
        $pdo->exec('ALTER TABLE seo_batch_units ADD COLUMN note TEXT NOT NULL DEFAULT \'\'');
    }
}

/* ── Источник URL: только опубликованные страницы кластера ──
   Собираем URL из партий pgen со статусом published: у каждой берём элементы со статусом
   published и их адрес с сайта. Пары из датасета, которые ещё не публиковались, сюда не попадают. */
function seo_batch_published_urls(string $cluster = 'units'): array {
    if (!function_exists('pgen_parties') || !function_exists('pgen_item_by_id') || !function_exists('pgen_site_url')) {
        return array();
    }
    $site = rtrim(pgen_site_url(), '/');
    $urls = array();
    foreach (pgen_parties() as $party) {
        if ((string)$party['status'] !== 'published') { continue; }
        if (isset($party['cluster']) && (string)$party['cluster'] !== $cluster) { continue; }
        foreach ((array)$party['items'] as $id) {
            $it = pgen_item_by_id((string)$id);
            if ($it === null || (string)$it['status'] !== 'published') { continue; }
            $path = (string)$it['url'];
            if ($path === '' || isset($urls[$path])) { continue; }
            $urls[$path] = $site . $path;
        }
    }
    return array_values($urls);
}

/** Путь URL без хвостового «/»: абсолютная и относительная запись дают один ключ сравнения. */
function seo_batch_url_path(string $url): string {
    $u = trim($url);
    if (preg_match('#^https?://#i', $u) === 1) {
        $p = parse_url($u, PHP_URL_PATH);
        if (is_string($p) && $p !== '') { $u = $p; }
    }
    return rtrim($u, '/');
}

/** Набор путей партии для сравнения: без порядка и без хвостовых «/». */
function seo_batch_url_set(array $urls): array {
    $out = array();
    foreach ($urls as $url) {
        $p = seo_batch_url_path((string)$url);
        if ($p !== '') { $out[$p] = true; }
    }
    ksort($out);
    return array_keys($out);
}

/** Дата создания партии для сообщений. */
function seo_batch_created_human(array $batch): string {
    $ts = strtotime((string)$batch['created_at']);
    return $ts ? date('d.m.Y H:i', $ts) : (string)$batch['created_at'];
}

/** Партия с тем же набором URL (та же партия трекера) — для отказа от дубля. */
function seo_batch_find_duplicate(string $cluster, array $urls): ?array {
    $want = seo_batch_url_set($urls);
    if (count($want) === 0) { return null; }
    foreach (seo_batch_list() as $b) {
        if ((string)$b['cluster'] !== $cluster) { continue; }
        $have = array();
        foreach (seo_batch_units((int)$b['id']) as $u) { $have[] = (string)$u['url']; }
        if (seo_batch_url_set($have) === $want) { return $b; }
    }
    return null;
}

/* ── Создание партии ──
   Без явного списка URL партия собирается из опубликованных страниц кластера.
   Если такая партия уже есть в трекере — отказ (защита от двойного нажатия). */
function seo_batch_create(string $cluster = 'units', array $urls = array(), string $source = 'published'): array {
    seo_batch_init();
    if ($urls === array()) {
        $urls = seo_batch_published_urls($cluster);
        if (count($urls) === 0) {
            return array('ok' => false, 'error' => 'в кластере «' . $cluster . '» нет опубликованных страниц:'
                . ' партия собирается только из опубликованных партий');
        }
    }
    $urls = array_values(array_unique($urls));
    if (count($urls) === 0) {
        return array('ok' => false, 'error' => 'нет URL для партии');
    }
    $pdo = seo_gsc_pdo();
    $now = date('Y-m-d H:i:s');
    $pdo->beginTransaction();
    $dup = seo_batch_find_duplicate($cluster, $urls);
    if ($dup !== null) {
        $pdo->rollBack();
        return array('ok' => false, 'duplicate' => true, 'id' => (int)$dup['id'],
            'error' => 'Эта партия уже в трекере (#' . (int)$dup['id'] . ', создана '
                . seo_batch_created_human($dup) . ') — дубль не создан');
    }
    $ins = $pdo->prepare('INSERT INTO seo_batches (cluster, name, created_at, status, source) VALUES (:c, :n, :t, \'active\', :src)');
    $ins->execute(array(':c' => $cluster, ':n' => 'Партия ' . $cluster . ' ' . date('d.m.Y'), ':t' => $now, ':src' => $source));
    $batchId = (int)$pdo->lastInsertId();
    $u = $pdo->prepare('INSERT INTO seo_batch_units (batch_id, url, slug, status, note) VALUES (:b, :u, :s, \'pending\', \'\')');
    foreach ($urls as $url) {
        $slug = trim(seo_batch_url_path((string)$url), '/');
        $u->execute(array(':b' => $batchId, ':u' => (string)$url, ':s' => $slug));
    }
    $pdo->commit();
    seo_batch_sync($batchId);
    return array('ok' => true, 'id' => $batchId, 'total' => count($urls));
}

/* ── Удаление партии (очистка неверных партий трекера) ── */
function seo_batch_delete(int $batchId): array {
    seo_batch_init();
    $batch = seo_batch_by_id($batchId);
    if ($batch === null) {
        return array('ok' => false, 'error' => 'партия #' . $batchId . ' не найдена');
    }
    $pdo = seo_gsc_pdo();
    $pdo->beginTransaction();
    $st = $pdo->prepare('DELETE FROM seo_batch_units WHERE batch_id = :b');
    $st->execute(array(':b' => $batchId));
    $units = (int)$st->rowCount();
    $st = $pdo->prepare('DELETE FROM seo_batches WHERE id = :b');
    $st->execute(array(':b' => $batchId));
    $pdo->commit();
    return array('ok' => true, 'id' => $batchId, 'units' => $units, 'name' => (string)$batch['name']);
}

/* ── Пересчёт счётчиков партии ── */
function seo_batch_sync(int $batchId): void {
    $pdo = seo_gsc_pdo();
    $st = $pdo->prepare('SELECT COUNT(*) AS t, COALESCE(SUM(CASE WHEN status = \'indexed\' THEN 1 ELSE 0 END), 0) AS i FROM seo_batch_units WHERE batch_id = :b');
    $st->execute(array(':b' => $batchId));
    $row = $st->fetch();
    $up = $pdo->prepare('UPDATE seo_batches SET indexed = :i, total = :t WHERE id = :b');
    $up->execute(array(':i' => (int)$row['i'], ':t' => (int)$row['t'], ':b' => $batchId));
}

/* ── Авто-проверка: URL Inspection API ──
   «В индексе» ставится только при verdict PASS — это ответ Google по конкретному URL,
   текст покрытия (coverageState) сохраняется в note. Если API не ответил по URL — статус
   НЕ переписывается, в note уходит ошибка: лучше «не знаем», чем ложное «не в индексе».
   Если API недоступен целиком (нет ключа и т.п.), работает запасной путь: доказательством
   индексации служат только показы GSC за 14 дней, остальные URL остаются как были. */
function seo_batch_check(int $batchId): array {
    seo_batch_init();
    $units = seo_batch_units($batchId);
    if (count($units) === 0) {
        return array('ok' => false, 'error' => 'партия пуста', 'checked' => 0, 'indexed' => 0,
                     'not_indexed' => 0, 'errors' => 0, 'percent' => null, 'method' => '');
    }
    /* Один вызов URL Inspection — до 3 секунд, 10 URL не укладываются в лимит PHP 30 с. */
    if (function_exists('set_time_limit')) { @set_time_limit(300); }
    $key  = function_exists('seo_gsc_key_load') ? seo_gsc_key_load() : null;
    $site = ($key !== null && function_exists('seo_gsc_site')) ? seo_gsc_site($key) : '';
    $api  = ($key !== null && $site !== '' && function_exists('seo_gsc_inspect_url'));

    $pdo = seo_gsc_pdo();
    $now = date('Y-m-d H:i:s');
    $up  = $pdo->prepare('UPDATE seo_batch_units SET status = :s, note = :n, checked_at = :now WHERE id = :id');
    $idx = 0; $no = 0; $err = 0; $lastError = '';
    $total = count($units);

    if ($api) {
        foreach ($units as $unit) {
            $r = seo_gsc_inspect_url($key, $site, (string)$unit['url']);
            if (!$r['ok']) {
                $err++;
                $lastError = (string)$r['error'];
                $up->execute(array(':s' => (string)$unit['status'],
                    ':n' => 'ответа API нет: ' . $lastError, ':now' => $now, ':id' => (int)$unit['id']));
                continue;
            }
            $isIndexed = seo_gsc_verdict_indexed((string)$r['verdict']);
            $note = trim((string)$r['verdict'] . (((string)$r['coverage'] !== '') ? ' · ' . (string)$r['coverage'] : ''));
            if ($isIndexed) { $idx++; } else { $no++; }
            $up->execute(array(':s' => $isIndexed ? 'indexed' : 'not_indexed', ':n' => $note,
                ':now' => $now, ':id' => (int)$unit['id']));
        }
        $pdo->prepare('UPDATE seo_batches SET checked_at = :now, indexed = :i, total = :t WHERE id = :b')
            ->execute(array(':now' => $now, ':i' => $idx, ':t' => $total, ':b' => $batchId));
        if ($err === $total) {
            return array('ok' => false, 'error' => 'URL Inspection API не ответил ни по одному URL ('
                . $lastError . ') — статусы не изменены', 'checked' => 0, 'indexed' => 0,
                'not_indexed' => 0, 'errors' => $err, 'percent' => null, 'method' => 'url-inspection');
        }
        return array('ok' => true, 'error' => '', 'checked' => $total, 'indexed' => $idx,
                     'not_indexed' => $no, 'errors' => $err, 'method' => 'url-inspection',
                     'percent' => (int)round($idx * 100 / $total));
    }

    $evidence = seo_batch_analytics_paths();
    foreach ($units as $unit) {
        $isIndexed = isset($evidence[seo_batch_url_path((string)$unit['url'])]);
        if ($isIndexed) { $idx++; }
        $up->execute(array(
            ':s'   => $isIndexed ? 'indexed' : (string)$unit['status'],
            ':n'   => $isIndexed ? 'показы GSC за 14 дней' : 'GSC-ключ не настроен: статус не менялся',
            ':now' => $now, ':id' => (int)$unit['id']));
    }
    $pdo->prepare('UPDATE seo_batches SET checked_at = :now, indexed = :i, total = :t WHERE id = :b')
        ->execute(array(':now' => $now, ':i' => $idx, ':t' => $total, ':b' => $batchId));
    return array('ok' => true, 'error' => '', 'checked' => $total, 'indexed' => $idx,
                 'not_indexed' => 0, 'errors' => 0, 'method' => 'analytics',
                 'percent' => (int)round($idx * 100 / $total));
}

/** Пути страниц с показами GSC за 14 дней — запасное доказательство «страница в индексе». */
function seo_batch_analytics_paths(): array {
    $out = array();
    if (!function_exists('seo_gsc_pages') || !function_exists('seo_gsc_latest_dates')) { return $out; }
    $dates = seo_gsc_latest_dates(14);
    if (count($dates) === 0) { return $out; }
    foreach (seo_gsc_pages($dates, 10000) as $row) {
        $p = parse_url((string)$row['page_url'], PHP_URL_PATH);
        if (is_string($p) && $p !== '') { $out[rtrim($p, '/')] = true; }
    }
    return $out;
}

/* ── Контрольный тест проверки: защита от «все в индексе» ──
   Две точки: главная (обязана быть в индексе) и заведомый 404 (обязана не быть).
   ok — различие работает; broken — обе «в индексе» (логика сломана, чинить);
   warn — главная не в индексе по версии Google (свойство/доступ); error — API не ответил. */
function seo_batch_selftest(): array {
    seo_batch_init();
    if (function_exists('set_time_limit')) { @set_time_limit(120); }   // два вызова API — лимит PHP не помеха
    $res = array('ok' => false, 'verdict' => 'error', 'error' => '', 'checked_at' => date('Y-m-d H:i:s'),
                 'root' => array(), 'bogus' => array());
    $key  = function_exists('seo_gsc_key_load') ? seo_gsc_key_load() : null;
    $site = ($key !== null && function_exists('seo_gsc_site')) ? seo_gsc_site($key) : '';
    if ($key === null || $site === '' || !function_exists('seo_gsc_inspect_url')) {
        $res['error'] = 'GSC-ключ не настроен — контрольный тест невозможен';
        seo_batch_selftest_save($res);
        return $res;
    }
    $base = rtrim($site, '/');
    $res['root']  = seo_gsc_inspect_url($key, $site, $base . '/');
    usleep(150000);
    $res['bogus'] = seo_gsc_inspect_url($key, $site, $base . SEO_BATCH_SELFTEST_404);
    if (!$res['root']['ok'] || !$res['bogus']['ok']) {
        $res['error'] = $res['root']['ok'] ? (string)$res['bogus']['error'] : (string)$res['root']['error'];
        seo_batch_selftest_save($res);
        return $res;
    }
    $rootIdx  = seo_gsc_verdict_indexed((string)$res['root']['verdict']);
    $bogusIdx = seo_gsc_verdict_indexed((string)$res['bogus']['verdict']);
    if ($rootIdx && $bogusIdx) {
        $res['verdict'] = 'broken';
        $res['error'] = 'и главная, и заведомый 404 показаны «в индексе» — проверка ломает различие';
    } elseif (!$rootIdx) {
        $res['verdict'] = 'warn';
        $res['error'] = 'главная не в индексе по версии Google: ' . (string)$res['root']['coverage'];
    } else {
        $res['ok'] = true;
        $res['verdict'] = 'ok';
    }
    seo_batch_selftest_save($res);
    return $res;
}

/** Сохранить последний контрольный тест (показывается в карточке трекера). */
function seo_batch_selftest_save(array $res): void {
    seo_gsc_set_setting('batch_selftest', (string)json_encode(array(
        'checked_at' => (string)$res['checked_at'],
        'verdict'    => (string)$res['verdict'],
        'error'      => (string)$res['error'],
        'root'       => (string)(isset($res['root']['coverage']) ? $res['root']['coverage'] : ''),
        'bogus'      => (string)(isset($res['bogus']['coverage']) ? $res['bogus']['coverage'] : ''),
    ), JSON_UNESCAPED_UNICODE));
}

/** Последний контрольный тест (null — ещё не запускался). */
function seo_batch_selftest_last(): ?array {
    $raw = seo_gsc_setting('batch_selftest', '');
    if ($raw === '') { return null; }
    $d = json_decode($raw, true);
    return is_array($d) ? $d : null;
}

/** Подпись вердикта контрольного теста для панели. */
function seo_batch_selftest_label(string $verdict): string {
    if ($verdict === 'ok')     { return 'пройден: главная в индексе, заведомый 404 — нет'; }
    if ($verdict === 'broken') { return 'провален: обе точки «в индексе»'; }
    if ($verdict === 'warn')   { return 'сомнительно: главная не в индексе'; }
    return 'не выполнен';
}

/* ── Ручная отметка URL ── */
function seo_batch_unit_set(int $unitId, string $status): void {
    if (!in_array($status, array('pending', 'indexed', 'not_indexed'), true)) { return; }
    seo_batch_init();
    $pdo = seo_gsc_pdo();
    $st = $pdo->prepare('UPDATE seo_batch_units SET status = :s, note = :n, checked_at = :now WHERE id = :id');
    $st->execute(array(':s' => $status, ':n' => 'отметка владельца', ':now' => date('Y-m-d H:i:s'), ':id' => $unitId));
    $row = $pdo->prepare('SELECT batch_id FROM seo_batch_units WHERE id = :id');
    $row->execute(array(':id' => $unitId));
    $batchId = $row->fetchColumn();
    if ($batchId !== false) { seo_batch_sync((int)$batchId); }
}

/* ── Чтение ── */
function seo_batch_list(): array {
    seo_batch_init();
    return seo_gsc_pdo()->query('SELECT * FROM seo_batches ORDER BY id DESC')->fetchAll();
}
function seo_batch_by_id(int $batchId): ?array {
    seo_batch_init();
    $st = seo_gsc_pdo()->prepare('SELECT * FROM seo_batches WHERE id = :b');
    $st->execute(array(':b' => $batchId));
    $row = $st->fetch();
    return ($row === false) ? null : $row;
}
function seo_batch_units(int $batchId): array {
    seo_batch_init();
    $st = seo_gsc_pdo()->prepare('SELECT * FROM seo_batch_units WHERE batch_id = :b ORDER BY id ASC');
    $st->execute(array(':b' => $batchId));
    return $st->fetchAll();
}
function seo_batch_status_badge(string $status): string {
    if ($status === 'indexed') { return function_exists('badge') ? badge('в индексе', 'ok') : 'в индексе'; }
    if ($status === 'not_indexed') { return function_exists('badge') ? badge('не в индексе', 'warn') : 'не в индексе'; }
    return function_exists('badge') ? badge('ожидает', 'mut') : 'ожидает';
}

