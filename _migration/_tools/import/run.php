<?php
/**
 * Импорт содержимого старого сайта в WordPress.
 *
 * Запуск: wp.cmd eval-file _migration\_tools\import\run.php
 * Повторный запуск не создаёт дублей: записи ищутся по _cd_legacy_path.
 *
 * Тело страниц переносится готовым HTML (<main> из зеркала) — вариант 1,
 * согласованный с владельцем 27.10.2026.
 */

declare(strict_types=1);

require_once __DIR__ . '/lib-split.php';
require_once __DIR__ . '/lib-posts.php';

const CD_MIRROR  = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\prod-2026-10-27\public_html';
const CD_CONTENT = CD_MIRROR . '\content';
const CD_REPORT  = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27';

$GLOBALS['cd_log'] = array();

/**
 * Строка отчёта: сразу в файл (чтобы шаг был виден при падении) и в массив.
 */
function cd_log(string $line): void
{
    $GLOBALS['cd_log'][] = $line;

    file_put_contents(CD_REPORT . '\import-log.txt', $line . "\n", FILE_APPEND);
}

/**
 * Прочитать JSON старого сайта.
 */
function cd_json(string $file)
{
    if (!is_file($file)) {
        cd_log('MISS JSON ' . basename($file));

        return array();
    }

    $raw = (string) file_get_contents($file);

    if (substr($raw, 0, 3) === "\xEF\xBB\xBF") {
        $raw = substr($raw, 3);
    }

    $data = json_decode($raw, true);

    if (!is_array($data)) {
        cd_log('BAD JSON ' . basename($file));

        return array();
    }

    return $data;
}

/**
 * Список адресов из карт сайта вместе с lastmod.
 *
 * @return array<string, string>
 */
function cd_path_list(): array
{
    return cd_sitemap_lastmod(CD_MIRROR);
}

/**
 * Классификация адреса: от неё зависит, в какой тип записи он попадёт.
 */
function cd_classify(string $path): string
{
    if ($path === '/') {
        return 'raw:home';
    }

    if ($path === '/blog/') {
        return 'raw:blog';
    }

    if ($path === '/calculators/') {
        return 'raw:tool_archive';
    }

    if ($path === '/converters/unit-converter/') {
        return 'raw:unit_archive';
    }

    if ($path === '/games/') {
        return 'raw:game_archive';
    }

    if ($path === '/glossary/') {
        return 'raw:glossary_archive';
    }

    if (preg_match('#^/blog/[^/]+/$#', $path)) {
        return 'post';
    }

    if (preg_match('#^/glossary/[^/]+\.html$#', $path)) {
        return 'glossary';
    }

    if (preg_match('#^/games/[^/]+/$#', $path)) {
        return 'game';
    }

    if (preg_match('#^/converters/unit-converter/[^/]+/$#', $path)) {
        return 'unit';
    }

    /* Архивы категорий: /converters/, /generators/, /generators/auto/,
       /calculators/<cat>/ — слаг категории сверяется по базе. */
    if (preg_match('#^/(converters|generators|calculators)(/[^/]+)?/?$#', $path)) {
        return 'term_or_tool';
    }

    if (preg_match('#^/(converters|generators)/[^/]+/$#', $path)) {
        return 'tool';
    }

    return 'page';
}

/**
 * Категории инструментов: существующие + подкатегория «Автомобильные».
 *
 * @return array<int, WP_Term>
 */
function cd_tool_terms(): array
{
    $terms = get_terms(array('taxonomy' => 'tool_cat', 'hide_empty' => false));

    return is_array($terms) ? array_values(array_filter($terms, static function ($t): bool {
        return $t instanceof WP_Term;
    })) : array();
}

/**
 * Найти категорию по самому длинному совпадению базы адреса.
 */
function cd_term_for_path(string $path): ?WP_Term
{
    $best     = null;
    $best_len = 0;

    foreach (cd_tool_terms() as $term) {
        $base = '/' . calcdoc_tool_cat_base((int) $term->term_id) . '/';

        if (strpos($path, $base) === 0 && strlen($base) > $best_len) {
            $best     = $term;
            $best_len = strlen($base);
        }
    }

    return $best;
}


/**
 * Подготовка базы: структура ссылок, страница блога, подкатегория генераторов.
 */
function cd_setup(): void
{
    update_option('permalink_structure', '/blog/%postname%/');

    /* Подкатегория «Автомобильные» у генераторов: /generators/auto/. */
    $parent = get_term_by('slug', 'generators', 'tool_cat');

    if ($parent instanceof WP_Term && term_exists('auto-gen', 'tool_cat') === null) {
        $made = wp_insert_term('Автомобильные', 'tool_cat', array(
            'slug'   => 'auto-gen',
            'parent' => (int) $parent->term_id,
        ));

        if (!is_wp_error($made)) {
            update_term_meta((int) $made['term_id'], '_cd_base', 'generators/auto');
            cd_log('term create auto-gen (generators/auto)');
        }
    }

    /* Страница блога: на ней выводится архив записей /blog/. */
    $parsed = cd_split_html(cd_mirror_file(CD_MIRROR, '/blog/'));

    $res = cd_upsert(array(
        'type'            => 'page',
        'path'            => '/blog/',
        'title'           => 'Блог',
        'status'          => 'publish',
        'main'            => $parsed['main'],
        'seo_title'       => $parsed['title'],
        'seo_description' => $parsed['description'],
        'og_image'        => $parsed['og_image'],
    ));

    update_option('show_on_front', 'posts');
    update_option('page_for_posts', $res['id']);

    cd_log('setup: permalink=/blog/%postname%/ page_for_posts=' . $res['id'] . ' (' . $res['action'] . ')');
}


/**
 * Рубрика по названию старой панели.
 */
function cd_ensure_category(string $name): int
{
    $name = trim($name);

    if ($name === '') {
        return 0;
    }

    $term = get_term_by('name', $name, 'category');

    if ($term instanceof WP_Term) {
        return (int) $term->term_id;
    }

    $made = wp_insert_term($name, 'category');

    return is_wp_error($made) ? 0 : (int) $made['term_id'];
}

/**
 * Статьи: опубликованные — с HTML-телом, запланированные и черновики —
 * из блоков articles.json (файлов в зеркале у них нет).
 *
 * @param array<string, string>                $paths
 * @param array<string, array<string, string>> $meta
 * @param array<string, string>                $lastmod
 */
function cd_import_posts(array $paths, array $meta, array $lastmod): void
{
    $articles = cd_json(CD_CONTENT . '\articles.json');
    $list     = isset($articles['articles']) ? (array) $articles['articles'] : array();
    $byUrl    = array();

    foreach ($list as $article) {
        $byUrl[(string) $article['url']] = $article;
    }

    $created = 0;
    $updated = 0;

    foreach (array_keys($paths) as $path) {
        if (!preg_match('#^/blog/[^/]+/$#', $path)) {
            continue;
        }

        $article = $byUrl[$path] ?? null;

        if ($article !== null && ($article['status'] ?? '') !== 'published') {
            continue;
        }

        $parsed  = cd_split_html(cd_mirror_file(CD_MIRROR, $path));
        $seo     = $meta[$path] ?? array();
        $fields  = $article !== null ? (array) $article['fields'] : array();
        $title   = (string) ($fields['title'] ?? '');
        $h1      = cd_h1_from_html($parsed['main']);

        $date = (string) ($article['published_at'] ?? '');
        $date = $date !== '' ? $date : (($lastmod[$path] ?? '') . ' 09:00:00');

        $spec = array(
            'type'            => 'post',
            'path'            => $path,
            'title'           => $title !== '' ? $title : ($h1 !== '' ? $h1 : $parsed['title']),
            'status'          => 'publish',
            'date'            => $date,
            'modified'        => (string) ($article['modified'] ?? $date),
            'main'            => $parsed['main'],
            'seo_title'       => (string) ($seo['title'] ?? ($fields['seo_title'] ?? $parsed['title'])),
            'seo_description' => (string) ($seo['description'] ?? ($fields['description'] ?? $parsed['description'])),
            'og_image'        => $parsed['og_image'],
            'updated'         => (string) ($fields['date_modified'] ?? ($lastmod[$path] ?? '')),
            'excerpt'         => (string) ($fields['excerpt'] ?? ''),
        );

        $res = cd_upsert($spec);
        $res['action'] === 'create' ? $created++ : $updated++;

        $cat = cd_ensure_category((string) ($fields['category'] ?? ''));

        if ($cat > 0) {
            wp_set_post_terms($res['id'], array($cat), 'category', false);
        }
    }

    /* Неопубликованные: тело собираем из блоков articles.json. */
    $future = 0;
    $draft  = 0;

    foreach ($list as $article) {
        $status = (string) ($article['status'] ?? '');

        if ($status === 'published' || $status === '') {
            continue;
        }

        $fields = (array) $article['fields'];
        $path   = (string) $article['url'];
        $blocks = isset($fields['blocks']) ? (array) $fields['blocks'] : array();

        $date = (string) ($article['publish_at'] ?? '');
        $date = $date !== '' ? $date . ' 09:00:00' : (string) ($article['created'] ?? current_time('mysql'));

        $spec = array(
            'type'            => 'post',
            'path'            => $path,
            'title'           => (string) ($fields['title'] ?? ''),
            'status'          => $status === 'draft-hold' ? 'draft' : 'future',
            'date'            => $date,
            'modified'        => (string) ($article['modified'] ?? $date),
            'main'            => '<div class="container section">' . cd_blocks_to_html($blocks) . '</div>',
            'seo_title'       => (string) ($fields['seo_title'] ?? ''),
            'seo_description' => (string) ($fields['description'] ?? ''),
            'og_image'        => '',
            'updated'         => (string) ($fields['date_modified'] ?? ''),
            'excerpt'         => (string) ($fields['excerpt'] ?? ''),
        );

        $res = cd_upsert($spec);
        $res['action'] === 'create' ? $created++ : $updated++;

        if ($status === 'draft-hold') {
            $draft++;
        } else {
            $future++;
        }
    }

    cd_log('posts: created=' . $created . ' updated=' . $updated . ' future=' . $future . ' draft=' . $draft);
}


/**
 * Глоссарий: тело из HTML, поля термина — из glossary.json.
 *
 * @param array<string, string>                $paths
 * @param array<string, array<string, string>> $meta
 */
function cd_import_glossary(array $paths, array $meta): void
{
    $glossary = cd_json(CD_CONTENT . '\glossary.json');
    $terms    = isset($glossary['terms']) ? (array) $glossary['terms'] : array();
    $byPath   = array();

    foreach ($terms as $term) {
        $byPath['/glossary/' . $term['slug'] . '.html'] = $term;
    }

    $count = 0;

    foreach (array_keys($paths) as $path) {
        if (!preg_match('#^/glossary/[^/]+\.html$#', $path)) {
            continue;
        }

        $term   = $byPath[$path] ?? null;
        $parsed = cd_split_html(cd_mirror_file(CD_MIRROR, $path));
        $seo    = $meta[$path] ?? array();
        $h1     = cd_h1_from_html($parsed['main']);

        $spec = array(
            'type'            => 'glossary',
            'path'            => $path,
            'title'           => (string) ($term['term'] ?? ($h1 !== '' ? $h1 : $parsed['title'])),
            'status'          => 'publish',
            'main'            => $parsed['main'],
            'seo_title'       => (string) ($seo['title'] ?? $parsed['title']),
            'seo_description' => (string) ($seo['description'] ?? ($term['description'] ?? $parsed['description'])),
            'updated'         => (string) ($term['updated'] ?? ''),
        );

        $res = cd_upsert($spec);

        if ($term !== null) {
            update_post_meta($res['id'], '_cd_short', (string) ($term['short'] ?? ''));
            update_post_meta($res['id'], '_cd_tool_url', (string) ($term['tool_url'] ?? ''));
        }

        $count++;
    }

    cd_log('glossary: ' . $count . ' terms');
}

/**
 * Инструменты: калькуляторы, конвертеры, генераторы.
 *
 * @param array<string, string>                $paths
 * @param array<string, array<string, string>> $meta
 */
function cd_import_tools(array $paths, array $meta): void
{
    $created = 0;
    $updated = 0;
    $skipped = array();

    foreach (array_keys($paths) as $path) {
        if (!preg_match('#^/(calculators|converters|generators)/.+$#', $path)) {
            continue;
        }

        if (preg_match('#^/converters/unit-converter/.+#', $path)) {
            continue;
        }

        $term = cd_term_for_path($path);

        if ($term === null) {
            $skipped[] = $path;
            continue;
        }

        /* Архив категории — это не инструмент. */
        if ($path === '/' . calcdoc_tool_cat_base((int) $term->term_id) . '/') {
            continue;
        }

        $parsed = cd_split_html(cd_mirror_file(CD_MIRROR, $path));
        $seo    = $meta[$path] ?? array();
        $h1     = cd_h1_from_html($parsed['main']);

        $spec = array(
            'type'            => 'tool',
            'path'            => $path,
            'title'           => $h1 !== '' ? $h1 : $parsed['title'],
            'status'          => 'publish',
            'main'            => $parsed['main'],
            'seo_title'       => (string) ($seo['title'] ?? $parsed['title']),
            'seo_description' => (string) ($seo['description'] ?? $parsed['description']),
            'og_image'        => $parsed['og_image'],
        );

        $res = cd_upsert($spec);
        $res['action'] === 'create' ? $created++ : $updated++;

        wp_set_object_terms($res['id'], array((int) $term->term_id), 'tool_cat', false);
    }

    cd_log('tools: created=' . $created . ' updated=' . $updated);

    if ($skipped !== array()) {
        cd_log('tools без категории: ' . implode(', ', $skipped));
    }
}

/**
 * Пары единиц: /converters/unit-converter/<слаг>/.
 *
 * @param array<string, string>                $paths
 * @param array<string, array<string, string>> $meta
 */
function cd_import_units(array $paths, array $meta): void
{
    $items  = cd_json(CD_CONTENT . '\pgen-items.json');
    $byUrl  = array();
    $count  = 0;

    foreach ((array) $items as $item) {
        if (is_array($item) && isset($item['url'])) {
            $byUrl[(string) $item['url']] = $item;
        }
    }

    foreach (array_keys($paths) as $path) {
        if (!preg_match('#^/converters/unit-converter/[^/]+/$#', $path)) {
            continue;
        }

        $parsed = cd_split_html(cd_mirror_file(CD_MIRROR, $path));
        $seo    = $meta[$path] ?? array();
        $item   = $byUrl[$path] ?? null;
        $h1     = cd_h1_from_html($parsed['main']);
        $date   = (string) ($item['published_at'] ?? current_time('mysql'));

        $spec = array(
            'type'            => 'unit_pair',
            'path'            => $path,
            'title'           => $h1 !== '' ? $h1 : (string) ($item['title'] ?? $parsed['title']),
            'status'          => 'publish',
            'date'            => $date,
            'modified'        => $date,
            'main'            => $parsed['main'],
            'seo_title'       => (string) ($seo['title'] ?? $parsed['title']),
            'seo_description' => (string) ($seo['description'] ?? $parsed['description']),
            'og_image'        => $parsed['og_image'],
        );

        $res = cd_upsert($spec);

        /* Коэффициенты и единицы нужны калькулятору конвертера (фаза 3). */
        if ($item !== null && isset($item['data_json'])) {
            update_post_meta($res['id'], '_cd_unit_data', wp_slash(wp_json_encode($item['data_json'])));
        }

        $count++;
    }

    cd_log('unit_pairs: ' . $count);
}

/**
 * Игры: /games/<слаг>/.
 *
 * @param array<string, string>                $paths
 * @param array<string, array<string, string>> $meta
 */
function cd_import_games(array $paths, array $meta): void
{
    $count = 0;

    foreach (array_keys($paths) as $path) {
        if (!preg_match('#^/games/[^/]+/$#', $path)) {
            continue;
        }

        $parsed = cd_split_html(cd_mirror_file(CD_MIRROR, $path));
        $seo    = $meta[$path] ?? array();
        $h1     = cd_h1_from_html($parsed['main']);

        cd_upsert(array(
            'type'            => 'game',
            'path'            => $path,
            'title'           => $h1 !== '' ? $h1 : $parsed['title'],
            'status'          => 'publish',
            'main'            => $parsed['main'],
            'seo_title'       => (string) ($seo['title'] ?? $parsed['title']),
            'seo_description' => (string) ($seo['description'] ?? $parsed['description']),
            'og_image'        => $parsed['og_image'],
        ));

        $count++;
    }

    cd_log('games: ' . $count);
}

/**
 * Статические страницы: /about/, /contact/, /popular/, /privacy/, /reviews/.
 *
 * @param array<string, string>                $paths
 * @param array<string, array<string, string>> $meta
 */
function cd_import_pages(array $paths, array $meta): void
{
    $count = 0;

    foreach (array_keys($paths) as $path) {
        if (!preg_match('#^/(about|contact|popular|privacy|reviews)/$#', $path)) {
            continue;
        }

        $parsed = cd_split_html(cd_mirror_file(CD_MIRROR, $path));
        $seo    = $meta[$path] ?? array();
        $h1     = cd_h1_from_html($parsed['main']);

        cd_upsert(array(
            'type'            => 'page',
            'path'            => $path,
            'title'           => $h1 !== '' ? $h1 : $parsed['title'],
            'status'          => 'publish',
            'main'            => $parsed['main'],
            'seo_title'       => (string) ($seo['title'] ?? $parsed['title']),
            'seo_description' => (string) ($seo['description'] ?? $parsed['description']),
            'og_image'        => $parsed['og_image'],
        ));

        $count++;
    }

    cd_log('pages: ' . $count);
}



/**
 * Архивы категорий: /calculators/finance/, /converters/, /generators/auto/.
 * Тело и SEO кладём в мету термина, вывод — в taxonomy-tool_cat.php.
 *
 * @param array<string, string>                $paths
 * @param array<string, array<string, string>> $meta
 */
function cd_import_term_archives(array $paths, array $meta): void
{
    $count = 0;

    foreach (cd_tool_terms() as $term) {
        $path = '/' . calcdoc_tool_cat_base((int) $term->term_id) . '/';

        if (!isset($paths[$path])) {
            continue;
        }

        $parsed = cd_split_html(cd_mirror_file(CD_MIRROR, $path));
        $seo    = $meta[$path] ?? array();

        cd_upsert_term_meta((int) $term->term_id, array(
            'main'            => $parsed['main'],
            'head'            => $parsed['head'],
            'body'            => $parsed['body'],
            'body_attrs'      => $parsed['body_attrs'],
            'seo_title'       => (string) ($seo['title'] ?? $parsed['title']),
            'seo_description' => (string) ($seo['description'] ?? $parsed['description']),
        ));

        update_term_meta((int) $term->term_id, CALCDOC_META_OG_IMAGE, $parsed['og_image']);

        $count++;
    }

    cd_log('term archives: ' . $count);
}

/**
 * «Сырые» страницы: главная и архивы типов записей.
 */
function cd_import_raw_pages(): void
{
    $map = array(
        'home'             => '/',
        'tool_archive'     => '/calculators/',
        'unit_archive'     => '/converters/unit-converter/',
        'game_archive'     => '/games/',
        'glossary_archive' => '/glossary/',
    );

    foreach ($map as $key => $path) {
        $parsed = cd_split_html(cd_mirror_file(CD_MIRROR, $path));

        cd_store_raw_page($key, $parsed);

        cd_log('raw ' . $key . ' (' . $path . '): main=' . strlen($parsed['main']) . ' bytes, title="' . $parsed['title'] . '"');
    }
}

/**
 * Отзывы: только опубликованные, остальные остаются в старой панели.
 */
function cd_import_reviews(): void
{
    $data  = cd_json(CD_CONTENT . '\reviews.json');
    $items = isset($data['items']) ? (array) $data['items'] : array();
    $count = 0;

    foreach ($items as $item) {
        if (($item['status'] ?? '') !== 'published') {
            continue;
        }

        $res = cd_upsert(array(
            'type'   => 'review',
            'path'   => '/otzyv/' . $item['id'] . '/',
            'title'  => (string) ($item['name'] ?? ''),
            'status' => 'publish',
            'date'   => (string) ($item['at'] ?? current_time('mysql')),
            'main'   => '<p>' . esc_html((string) ($item['text'] ?? '')) . '</p>',
        ));

        update_post_meta($res['id'], '_cd_rating', (int) ($item['rating'] ?? 0));
        update_post_meta($res['id'], '_cd_page', (string) ($item['page'] ?? ''));

        $count++;
    }

    cd_log('reviews: ' . $count . ' of ' . count($items));
}

/**
 * Баннеры: слот, картинка, ссылка, вес.
 */
function cd_import_banners(): void
{
    $data  = cd_json(CD_CONTENT . '\banners.json');
    $items = isset($data['banners']) ? (array) $data['banners'] : array();
    $count = 0;

    foreach ($items as $item) {
        $res = cd_upsert(array(
            'type'   => 'banner',
            'path'   => '/banner/' . $item['id'] . '/',
            'title'  => (string) ($item['title'] ?? $item['alt'] ?? ''),
            'status' => 'publish',
        ));

        update_post_meta($res['id'], '_cd_slot', (string) ($item['slot'] ?? ''));
        update_post_meta($res['id'], '_cd_image', (string) ($item['image'] ?? ''));
        update_post_meta($res['id'], '_cd_url', (string) ($item['url'] ?? ''));
        update_post_meta($res['id'], '_cd_alt', (string) ($item['alt'] ?? ''));
        update_post_meta($res['id'], '_cd_weight', (int) ($item['weight'] ?? 0));
        update_post_meta($res['id'], '_cd_active', !empty($item['active']) ? '1' : '');

        $count++;
    }

    cd_log('banners: ' . $count);
}


/**
 * Проверка покрытия: у каждого адреса должен быть объект с телом.
 *
 * @param array<string, string> $paths
 *
 * @return array<int, string>
 */
function cd_coverage(array $paths): array
{
    $miss = array();

    $raw_paths = array(
        'home'             => '/',
        'tool_archive'     => '/calculators/',
        'unit_archive'     => '/converters/unit-converter/',
        'game_archive'     => '/games/',
        'glossary_archive' => '/glossary/',
    );

    $raw_ok = array();
    $all    = get_option(CALCDOC_RAW_PAGES_OPTION);
    $all    = is_array($all) ? $all : array();

    foreach ($raw_paths as $key => $path) {
        $raw_ok[$path] = isset($all[$key]['main']) && (string) $all[$key]['main'] !== '';
    }

    $term_paths = array();

    foreach (cd_tool_terms() as $term) {
        $term_path = '/' . calcdoc_tool_cat_base((int) $term->term_id) . '/';
        $term_paths[$term_path] = calcdoc_main_html_for_term((int) $term->term_id) !== '';
    }

    foreach (array_keys($paths) as $path) {
        if (isset($raw_ok[$path])) {
            if (!$raw_ok[$path]) {
                $miss[] = $path . ' (raw пусто)';
            }

            continue;
        }

        if (isset($term_paths[$path])) {
            if (!$term_paths[$path]) {
                $miss[] = $path . ' (term пусто)';
            }

            continue;
        }

        $id = cd_find_by_path($path);

        if ($id === 0) {
            $miss[] = $path . ' (нет записи)';
            continue;
        }

        if (calcdoc_main_html_for_post($id) === '') {
            $miss[] = $path . ' (пустое тело, post ' . $id . ')';
        }
    }

    return $miss;
}

/* ------------------------------------------------------------------ */
/* Прогон                                                              */
/* ------------------------------------------------------------------ */

$paths = cd_path_list();
$meta  = cd_json(CD_CONTENT . '\meta.json');

file_put_contents(CD_REPORT . '\import-log.txt', '');

cd_log('старт: адресов=' . count($paths) . ', SEO-записей=' . count($meta));

try {
    cd_setup();
    cd_import_posts($paths, $meta, $paths);
    cd_import_glossary($paths, $meta);
    cd_import_tools($paths, $meta);
    cd_import_units($paths, $meta);
    cd_import_games($paths, $meta);
    cd_import_pages($paths, $meta);
    cd_import_term_archives($paths, $meta);
    cd_import_raw_pages();
    cd_import_reviews();
    cd_import_banners();
} catch (Throwable $e) {
    cd_log('ОШИБКА: ' . get_class($e) . ': ' . $e->getMessage()
        . ' в ' . $e->getFile() . ':' . $e->getLine());
}

flush_rewrite_rules(false);

$counts = array();

foreach (array('post', 'page', 'tool', 'unit_pair', 'game', 'glossary', 'review', 'banner') as $type) {
    $state    = wp_count_posts($type);
    $counts[] = $type . ': publish=' . (int) ($state->publish ?? 0)
        . ' future=' . (int) ($state->future ?? 0)
        . ' draft=' . (int) ($state->draft ?? 0);
}

cd_log('итоги: ' . implode(' | ', $counts));

$miss = cd_coverage($paths);
cd_log('покрытие: ' . (count($paths) - count($miss)) . '/' . count($paths)
    . (count($miss) > 0 ? ', дыр: ' . count($miss) : ''));

foreach ($miss as $line) {
    cd_log('  MISS ' . $line);
}

file_put_contents(CD_REPORT . '\import-run.txt', implode("\n", $GLOBALS['cd_log']) . "\n");
