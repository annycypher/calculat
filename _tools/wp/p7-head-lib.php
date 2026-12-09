<?php
/**
 * p7-head-lib.php — общие функции разбора головы для скриптов ПАКЕТА 7 (ОТЧЁТ-119).
 * Только чтение переданных строк; сайт не трогает.
 */

declare(strict_types=1);

/** Значение content= из тега <meta>. */
function bc_meta_content(string $tag): string
{
    if (preg_match('~content\s*=\s*"([^"]*)"~isu', $tag, $m)) {
        return $m[1];
    }
    if (preg_match("~content\\s*=\\s*'([^']*)'~isu", $tag, $m)) {
        return $m[1];
    }
    return '';
}

/**
 * Разобрать head в title/description/og:*.
 * $headOnly=true — сначала вырезать <head>…</head> (для файлов целой страницы).
 */
function bc_parse(string $html, bool $headOnly = false): array
{
    if ($headOnly && preg_match('~<head[^>]*>(.*?)</head>~isu', $html, $m)) {
        $html = $m[1];
    }

    $o = array('title' => '', 'description' => '', 'og' => array());

    if (preg_match('~<title[^>]*>(.*?)</title>~isu', $html, $m)) {
        $o['title'] = trim($m[1]);
    }
    if (preg_match('~<meta\s+[^>]*name\s*=\s*["\']description["\'][^>]*>~isu', $html, $m)) {
        $o['description'] = bc_meta_content($m[0]);
    }
    if (preg_match_all('~<meta\s+[^>]*property\s*=\s*["\'](og:[^"\']+)["\'][^>]*>~isu', $html, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $s) {
            $o['og'][strtolower($s[1])] = bc_meta_content($s[0]);
        }
    }

    return $o;
}

/** Найти head-строку в базлайне (metas-012824.json) по URL. */
function bc_base_lookup(string $url, array $base): array
{
    $path = (string) parse_url($url, PHP_URL_PATH);
    if ($path === '') {
        $path = '/';
    }

    $rawMap = array(
        '/' => 'home', '/calculators/' => 'tool_archive',
        '/calculators/unit-converter/' => 'unit_archive',
        '/games/' => 'game_archive', '/glossary/' => 'glossary_archive',
    );

    if (isset($rawMap[$path])) {
        $k = $rawMap[$path];
        $head = (string) ($base['raw_pages'][$k]['head'] ?? '');
        return array('src' => 'raw:' . $k, 'html' => $head, 'has' => $head !== '');
    }

    foreach ((array) ($base['posts'] ?? array()) as $id => $p) {
        $slug = (string) ($p['slug'] ?? '');
        if ($slug !== '' && ('/' . $slug . '/') === $path) {
            $head = (string) ($p['_cd_head_html'] ?? '');
            return array('src' => 'post:' . $id . ':' . $slug, 'html' => $head, 'has' => $head !== '');
        }
    }

    return array('src' => 'нет записи', 'html' => '', 'has' => false);
}
