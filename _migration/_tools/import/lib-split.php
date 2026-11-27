<?php
/**
 * Разбор HTML старого сайта: <head> и внутренности <main>.
 *
 * Тело страницы переносится одним куском (решение владельца от 27.10.2026,
 * вариант 1): разметку не переписываем, поэтому hash <main> сравнивается
 * с продакшеном байт в байт после нормализации пробелов.
 */

declare(strict_types=1);

/**
 * Адрес HTML-файла зеркала для пути вида /blog/slug/.
 */
function cd_mirror_file(string $root, string $path): string
{
    $path = '/' . trim($path, '/');

    if ($path === '/') {
        return $root . '/index.html';
    }

    if (substr($path, -5) === '.html') {
        return $root . $path;
    }

    return $root . rtrim($path, '/') . '/index.html';
}

/**
 * Значение <meta> по имени или property — вне зависимости от порядка атрибутов.
 */
function cd_head_meta(string $head, string $attr, string $value): string
{
    $patterns = array(
        '#<meta[^>]+' . $attr . '="' . preg_quote($value, '#') . '"[^>]+content="([^"]*)"#i',
        '#<meta[^>]+content="([^"]*)"[^>]+' . $attr . '="' . preg_quote($value, '#') . '"#i',
    );

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $head, $m)) {
            return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }

    return '';
}

/**
 * Разбор файла: head, тело <main>, SEO-поля.
 *
 * @return array{title: string, description: string, canonical: string, og_image: string, robots: string, main: string, head: string}
 */
function cd_split_html(string $file): array
{
    $result = array(
        'title'       => '',
        'description' => '',
        'canonical'   => '',
        'og_image'    => '',
        'robots'      => '',
        'main'        => '',
        'head'        => '',
        'body'        => '',
        'body_attrs'  => '',
        'html_attrs'  => '',
    );

    if (!is_file($file)) {
        return $result;
    }

    $html = (string) file_get_contents($file);

    /* Атрибуты <html>: на главной там data-home-dark, у внутренних — нет. */
    if (preg_match('#<html([^>]*)>#i', $html, $m)) {
        $result['html_attrs'] = trim($m[1]);
    }

    if (preg_match('#<head[^>]*>(.*?)</head>#is', $html, $m)) {
        $result['head'] = $m[1];
    }

    $head = $result['head'];

    if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
        $result['title'] = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    $result['description'] = cd_head_meta($head, 'name', 'description');
    $result['og_image']    = cd_head_meta($head, 'property', 'og:image');
    $result['robots']      = cd_head_meta($head, 'name', 'robots');

    if (preg_match('#<link[^>]+rel="canonical"[^>]+href="([^"]*)"#i', $head, $m)
        || preg_match('#<link[^>]+href="([^"]*)"[^>]+rel="canonical"#i', $head, $m)) {
        $result['canonical'] = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    if (preg_match('#<main\b[^>]*>(.*?)</main>#is', $html, $m)) {
        $result['main'] = $m[1];
    }

    /* Тело целиком: на главной подвал лежит внутри <main>, поэтому шапку и
       подвал нельзя один раз держать в теме — их переносим вместе с телом. */
    if (preg_match('#<body([^>]*)>(.*)</body>#is', $html, $m)) {
        $result['body_attrs'] = trim($m[1]);
        $result['body']       = $m[2];
    }

    return $result;
}

/**
 * Hash тела: без хвостовых пробелов по строкам и без пустых строк.
 * Та же нормализация используется при сверке с продакшеном (шаг 7).
 */
function cd_normalize(string $html): string
{
    $lines = preg_split('#\r\n|\r|\n#', $html);
    $out   = array();

    foreach ((array) $lines as $line) {
        $line = trim($line);

        if ($line !== '') {
            $out[] = $line;
        }
    }

    return implode("\n", $out);
}

function cd_body_hash(string $html): string
{
    return sha1(cd_normalize($html));
}

/**
 * lastmod из карт сайта: путь => дата.
 *
 * @return array<string, string>
 */
function cd_sitemap_lastmod(string $root): array
{
    $map = array();

    foreach (array('sitemap.xml', 'sitemap-units.xml') as $name) {
        $file = $root . '/' . $name;

        if (!is_file($file)) {
            continue;
        }

        $xml = (string) file_get_contents($file);

        if (preg_match_all('#<url>(.*?)</url>#s', $xml, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (!preg_match('#<loc>(.*?)</loc>#', $block, $loc)) {
                    continue;
                }

                $path = (string) wp_parse_url(html_entity_decode($loc[1]), PHP_URL_PATH);
                $path = '/' . trim($path, '/');

                if ($path !== '/' && substr($path, -5) !== '.html') {
                    $path .= '/';
                }

                $mod = '';

                if (preg_match('#<lastmod>(.*?)</lastmod>#', $block, $lm)) {
                    $mod = substr(trim($lm[1]), 0, 10);
                }

                $map[$path] = $mod;
            }
        }
    }

    return $map;
}

/**
 * Внутренний HTML из JSON-блоков статьи (для неопубликованных записей,
 * у которых нет HTML-файла в зеркале).
 *
 * @param array<int, array<string, mixed>> $blocks
 */
function cd_blocks_to_html(array $blocks): string
{
    $html = '';

    foreach ($blocks as $block) {
        $type = (string) ($block['type'] ?? 'p');

        switch ($type) {
            case 'h2':
            case 'h3':
                $html .= "\n<h2>" . (string) ($block['text'] ?? '') . "</h2>\n";
                break;

            case 'ul':
                $html .= "\n<ul>\n";

                foreach ((array) ($block['items'] ?? array()) as $item) {
                    $html .= "  <li>" . (string) $item . "</li>\n";
                }

                $html .= "</ul>\n";
                break;

            case 'table':
                $html .= "\n<table>\n  <thead><tr>";

                foreach ((array) ($block['head'] ?? array()) as $cell) {
                    $html .= '<th>' . (string) $cell . '</th>';
                }

                $html .= "</tr></thead>\n  <tbody>\n";

                foreach ((array) ($block['rows'] ?? array()) as $row) {
                    $html .= '    <tr>';

                    foreach ((array) $row as $cell) {
                        $html .= '<td>' . (string) $cell . '</td>';
                    }

                    $html .= "</tr>\n";
                }

                $html .= "  </tbody>\n</table>\n";
                break;

            case 'steps':
                $html .= "\n<ol class=\"steps\">\n";

                foreach ((array) ($block['items'] ?? array()) as $item) {
                    $html .= '  <li>' . (string) $item . "</li>\n";
                }

                $html .= "</ol>\n";
                break;

            case 'formula':
                $html .= "\n<p class=\"formula\">" . (string) ($block['text'] ?? '') . "</p>\n";
                break;

            case 'html':
                $html .= (string) ($block['text'] ?? '');
                break;

            case 'two':
                $html .= "\n<div class=\"two-cols\"><div>" . (string) ($block['left'] ?? '')
                    . '</div><div>' . (string) ($block['right'] ?? '') . "</div></div>\n";
                break;

            case 'p':
            default:
                $html .= "\n<p>" . (string) ($block['text'] ?? '') . "</p>\n";
                break;
        }
    }

    return $html;
}

