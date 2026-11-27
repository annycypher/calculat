<?php
/**
 * inc/widget.php — виджет «Соцсети» на страницах WordPress (БЛОК E).
 *
 * Что было до переезда: статические страницы подключали /social-widget.css и
 * /js/social-widget.js, а список каналов брали из /api/social.php, который читал
 * content/social/channels.json.
 *
 * Что стало: тот же виджет, но данные — из опции calcdoc_social_channels.
 *   — REST-маршрут GET /wp-json/calcdoc/v1/social отдаёт ровно тот же JSON,
 *     что отдавал api/social.php (ok, updated, channels);
 *   — файлы виджета лежат в assets/ плагина;
 *   — подключение добавляется в <head> через фильтры темы calcdoc_head_html
 *     и calcdoc_bare_head_html: у темы нет wp_head(), она печатает сохранённый
 *     <head> как есть, поэтому wp_enqueue_scripts тут не сработал бы.
 *
 * Публичные поля — только platform, name, title, url. Токен бота, режим канала,
 * заметки и тексты ошибок в ответ не попадают никогда.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/** Версия файлов виджета: меняется вместе с assets/social-widget.*. */
define('CALCDOC_SOCIAL_WIDGET_VERSION', '1.0.0');

/** Больше каналов, чем влезает в панель виджета, не отдаём. */
define('CALCDOC_SOCIAL_WIDGET_MAX', 12);

/**
 * Публичный список каналов для виджета.
 *
 * Правила те же, что были у api/social.php:
 *   — канал выключен — не отдаём;
 *   — ссылка пустая или не http(s) — не отдаём;
 *   — порядок — как в реестре (его задаёт панель).
 *
 * @return array<int, array{platform: string, name: string, title: string, url: string}>
 */
function calcdoc_social_widget_channels(): array
{
    $out = array();

    foreach (calcdoc_social_channels() as $c) {
        if (empty($c['enabled'])) {
            continue;
        }

        $url = isset($c['url']) ? trim((string) $c['url']) : '';

        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            continue;
        }

        $platform = calcdoc_social_platform((string) ($c['platform'] ?? ''));

        $out[] = array(
            'platform' => (string) $platform['key'],
            'name'     => (string) $platform['title'],
            'title'    => isset($c['title']) ? trim((string) $c['title']) : '',
            'url'      => $url,
        );

        if (count($out) >= CALCDOC_SOCIAL_WIDGET_MAX) {
            break;
        }
    }

    return $out;
}

/**
 * Дата последней правки реестра — для поля updated в ответе.
 */
function calcdoc_social_widget_updated(): string
{
    $updated = '';

    foreach (calcdoc_social_channels() as $c) {
        $stamp = isset($c['updated']) ? trim((string) $c['updated']) : '';

        if ($stamp !== '' && $stamp > $updated) {
            $updated = $stamp;
        }
    }

    return $updated;
}

/**
 * Тело ответа — то же, что отдавал api/social.php.
 *
 * @return array{ok: bool, updated: string, channels: array<int, array<string, string>>}
 */
function calcdoc_social_widget_payload(): array
{
    return array(
        'ok'       => true,
        'updated'  => calcdoc_social_widget_updated(),
        'channels' => calcdoc_social_widget_channels(),
    );
}

/**
 * Маршрут REST: /wp-json/calcdoc/v1/social.
 */
function calcdoc_social_widget_rest_route(): void
{
    register_rest_route('calcdoc/v1', '/social', array(
        'methods'             => 'GET',
        'callback'            => 'calcdoc_social_widget_rest',
        'permission_callback' => '__return_true',
    ));
}

add_action('rest_api_init', 'calcdoc_social_widget_rest_route');

/**
 * Ответ REST с тем же кэшированием, что было у файлового API: 5 минут.
 *
 * @return WP_REST_Response
 */
function calcdoc_social_widget_rest()
{
    $res = new WP_REST_Response(calcdoc_social_widget_payload(), 200);

    $res->header('Cache-Control', 'public, max-age=300');
    $res->header('X-Content-Type-Options', 'nosniff');

    return $res;
}

/**
 * Разметка подключения: стили, адрес API и скрипт с defer.
 *
 * Виджет читает адрес из window.CALCDOC_SOCIAL_API — так он работает и на
 * поддомене, и при некрасивых постоянных ссылках (rest_url сам выбирает форму).
 */
function calcdoc_social_widget_head_html(): string
{
    $file    = dirname(__DIR__) . '/calcdoc-core.php';
    $ver_css = calcdoc_social_widget_asset_ver('social-widget.css');
    $ver_js  = calcdoc_social_widget_asset_ver('social-widget.js');
    $api     = (string) rest_url('calcdoc/v1/social');

    return '<link rel="stylesheet" href="' . esc_url(plugins_url('assets/social-widget.css', $file)) . '?ver=' . $ver_css . '" />'
        . "\n" . '<script>window.CALCDOC_SOCIAL_API=' . wp_json_encode($api) . ';</script>'
        . "\n" . '<script src="' . esc_url(plugins_url('assets/social-widget.js', $file)) . '?ver=' . $ver_js . '" defer></script>'
        . "\n";
}

/**
 * Версия файла виджета для ?ver= — время правки самого файла.
 *
 * Раньше в адресе стояла константа CALCDOC_SOCIAL_WIDGET_VERSION ('1.0.0'),
 * поэтому после правки CSS/JS браузеры продолжали брать старую копию из кэша:
 * адрес файла не менялся. filemtime меняет адрес ровно тогда, когда меняется
 * файл. Если файла нет или он не читается — откат на константу.
 */
function calcdoc_social_widget_asset_ver(string $name): string
{
    $path = dirname(__DIR__) . '/assets/' . $name;
    $ts   = is_readable($path) ? (int) filemtime($path) : 0;

    return $ts > 0 ? (string) $ts : CALCDOC_SOCIAL_WIDGET_VERSION;
}

/**
 * Вставить подключение виджета в <head>.
 *
 * У перенесённых страниц сохранённый <head> НЕ содержит закрывающего </head>:
 * его печатает шаблон темы после фильтра. Поэтому работают два случая:
 * есть </head> — вставляем перед ним; нет — дописываем в конец головы
 * (браузер закроет head сам, тема допечатает </head>).
 *
 * Повторный вызов и страницы, где виджет уже подключён вручную, ничего не
 * дублируют: проверка по имени файла стилей.
 */
function calcdoc_social_widget_head(string $head): string
{
    if ($head === '' || is_admin() || is_feed()) {
        return $head;
    }

    if (strpos($head, 'social-widget.css') !== false) {
        return $head;
    }

    if (stripos($head, '</head>') === false) {
        return $head . "\n" . calcdoc_social_widget_head_html();
    }

    return (string) preg_replace(
        '#</head>#i',
        calcdoc_social_widget_head_html() . '</head>',
        $head,
        1
    );
}

add_filter('calcdoc_head_html', 'calcdoc_social_widget_head', 20);
add_filter('calcdoc_bare_head_html', 'calcdoc_social_widget_head', 20);
