<?php
/* import-articles-2026.php — импорт 12 готовых статей («статьи 2026») в content/articles.json.
   Промпт 11. Тексты вставляются ДОСЛОВНО: Markdown → HTML → article_import_html() → блоки сайта.
   Запуск:  php _game-test/import-articles-2026.php --dry-run
            php _game-test/import-articles-2026.php
   Ничего на прод не заливает и страницы не генерирует: только данные очереди. */
declare(strict_types=1);

$ROOT = dirname(__DIR__);
require $ROOT . '/admin-panel-x7k2/inc/config.php';
require $ROOT . '/admin-panel-x7k2/inc/articles.php';
require $ROOT . '/admin-panel-x7k2/inc/article-import.php';

$dry  = in_array('--dry-run', $argv, true);
$dir  = $ROOT . '/статьи 2026';
$files = array(
    'CalcDoc_статьи_тексты_01-03.md',
    'CalcDoc_статьи_тексты_04-06.md',
    'CalcDoc_статьи_тексты_07-09.md',
    'CalcDoc_статьи_тексты_10-12.md',
);

/* Рубрики для новых статей (у старых — свободные подписи). */
$categories = array(
    1 => 'Выплаты и пособия', 2 => 'Налоги и взносы', 3 => 'Налоги и взносы',
    4 => 'Налоговый вычет',   5 => 'Налоги и взносы', 6 => 'Выплаты и пособия',
    7 => 'Семейное право',    8 => 'Документы',       9 => 'Документы',
    10 => 'Суд и пошлины',    11 => 'Стройка и ремонт', 12 => 'Кредиты и ипотека',
);

/** Inline-Markdown → безопасный HTML (только ссылки; остальное экранируется). */
function md_inline(string $s): string
{
    $links = array();
    $s = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/u', function ($m) use (&$links) {
        $links[] = '<a href="' . htmlspecialchars($m[2], ENT_QUOTES, 'UTF-8') . '">'
                 . htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8') . '</a>';
        return "\x01" . (count($links) - 1) . "\x02";
    }, $s);
    $s = htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $s = preg_replace_callback('/\x01(\d+)\x02/', function ($m) use ($links) {
        return $links[(int)$m[1]];
    }, $s);
    return (string)$s;
}

/** Ячейки строки таблицы Markdown. */
function md_row(string $line): array
{
    $line = trim(trim($line), '|');
    return array_map('trim', explode('|', $line));
}

/** Блочный Markdown пакета → HTML (h2/h3, p, ul, ol, table). */
function md_to_html(string $text): string
{
    $lines = preg_split('/\r\n|\n|\r/', $text);
    $n = count($lines);
    $i = 0;
    $out = array();
    while ($i < $n) {
        $t = trim((string)$lines[$i]);
        if ($t === '') { $i++; continue; }

        /* Таблица: строка |...| и под ней разделитель |---|---| */
        if (substr($t, 0, 1) === '|' && $i + 1 < $n
            && preg_match('/^\|[\s\-:|]+\|$/', trim((string)$lines[$i + 1]))) {
            $head = md_row($t);
            $i += 2;
            $rows = array();
            while ($i < $n && trim((string)$lines[$i]) !== ''
                   && substr(trim((string)$lines[$i]), 0, 1) === '|') {
                $rows[] = md_row((string)$lines[$i]);
                $i++;
            }
            $h = '<table><thead><tr>';
            foreach ($head as $c) { $h .= '<th>' . md_inline($c) . '</th>'; }
            $h .= '</tr></thead><tbody>';
            foreach ($rows as $r) {
                $h .= '<tr>';
                foreach ($r as $c) { $h .= '<td>' . md_inline($c) . '</td>'; }
                $h .= '</tr>';
            }
            $out[] = $h . '</tbody></table>';
            continue;
        }

        if (preg_match('/^###\s+(.+)$/u', $t, $m)) {
            $out[] = '<h3>' . md_inline($m[1]) . '</h3>'; $i++; continue;
        }
        if (preg_match('/^##\s+(.+)$/u', $t, $m)) {
            $out[] = '<h2>' . md_inline($m[1]) . '</h2>'; $i++; continue;
        }
        if (preg_match('/^-\s+(.+)$/u', $t)) {
            $items = array();
            while ($i < $n && preg_match('/^-\s+(.+)$/u', trim((string)$lines[$i]), $mm)) {
                $items[] = '<li>' . md_inline($mm[1]) . '</li>'; $i++;
            }
            $out[] = '<ul>' . implode('', $items) . '</ul>'; continue;
        }
        if (preg_match('/^\d+\.\s+(.+)$/u', $t)) {
            $items = array();
            while ($i < $n && preg_match('/^\d+\.\s+(.+)$/u', trim((string)$lines[$i]), $mm)) {
                $items[] = '<li>' . md_inline($mm[1]) . '</li>'; $i++;
            }
            $out[] = '<ol>' . implode('', $items) . '</ol>'; continue;
        }

        $out[] = '<p>' . md_inline($t) . '</p>';
        $i++;
    }
    return implode("\n", $out);
}

/** Текст пакета без Markdown-разметки — для сверки слов. */
function md_plain(string $text): string
{
    $t = preg_replace('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/u', '$1', $text);
    $t = preg_replace('/^\s*#{1,6}\s+/mu', '', (string)$t);
    $t = preg_replace('/^\s*-\s+/mu', '', (string)$t);
    $t = preg_replace('/^\s*\d+\.\s+/mu', '', (string)$t);
    $t = preg_replace('/^\s*\|[\s\-:|]+\|\s*$/mu', '', (string)$t);
    return str_replace('|', ' ', (string)$t);
}

/** Слова для сверки: без тегов, сущностей и лишних пробелов. */
function norm_words(string $text): array
{
    $t = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
    $t = preg_replace('/\s+/u', ' ', (string)$t);
    $parts = preg_split('/\s+/u', trim((string)$t), -1, PREG_SPLIT_NO_EMPTY);
    return is_array($parts) ? $parts : array();
}

/** Весь видимый текст блоков — для сверки с пакетом. */
function blocks_text(array $blocks): string
{
    $t = '';
    foreach ($blocks as $b) {
        $t .= ' ' . (string)($b['text'] ?? '');
        foreach ((array)($b['items'] ?? array()) as $it) { $t .= ' ' . (string)$it; }
        foreach ((array)($b['head'] ?? array()) as $it)  { $t .= ' ' . (string)$it; }
        foreach ((array)($b['rows'] ?? array()) as $row) {
            foreach ((array)$row as $c) { $t .= ' ' . (string)$c; }
        }
    }
    return $t;
}

/* ─────────────────────────── разбор пакета и импорт ─────────────────────────── */

$existing = articles_all()['articles'];
$bySlug   = array();
foreach ($existing as $a) {
    $s = (string)($a['fields']['slug'] ?? '');
    if ($s !== '') { $bySlug[$s] = true; }
}

$report     = array('files' => array(), 'added' => array(), 'skipped' => array(),
                    'errors' => array(), 'word_diffs' => array());
$newRecords = array();

foreach ($files as $file) {
    $path = $dir . '/' . $file;
    if (!is_file($path)) { $report['errors'][] = 'Нет файла: ' . $file; continue; }
    $raw = (string)file_get_contents($path);
    $raw = str_replace(array("\r\n", "\r"), "\n", $raw);
    $chunks = preg_split('/^=== СТАТЬЯ №(\d+) ===$/mu', $raw, -1,
        PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    $cnt = count($chunks);
    $report['files'][$file] = 0;

    for ($k = 1; $k + 1 < $cnt; $k += 2) {
        $no   = (int)$chunks[$k];
        $body = (string)$chunks[$k + 1];

        $get = function ($label) use ($body) {
            if (preg_match('/^' . preg_quote($label, '/') . ':\s*(.*)$/mu', $body, $m)) {
                return trim($m[1]);
            }
            return '';
        };

        $slugPath   = $get('SLUG');
        $h1         = $get('H1');
        $seoTitle   = $get('TITLE');
        $desc       = $get('DESCRIPTION');
        $keysRaw    = $get('KEYS');
        $publishRaw = $get('PUBLISH_AT');
        $coverRaw   = $get('COVER');

        $slug      = trim(basename(rtrim($slugPath, '/')));
        $publishAt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $publishRaw) ? $publishRaw : null;
        $status    = ($publishAt !== null) ? 'scheduled' : 'draft-hold';

        $keys = array();
        foreach (explode(';', $keysRaw) as $key) {
            $key = trim($key);
            if ($key !== '') { $keys[] = $key; }
        }

        $links = array();
        if (preg_match_all('/^LINKS:\s*(.+?)\s*\|\s*(\S+)\s*$/mu', $body, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $row) {
                $links[] = array('anchor' => trim($row[1]), 'url' => trim($row[2]));
            }
        }

        $cover = '';
        if (preg_match('#images/(og-[A-Za-z0-9._-]+\.png)#u', $coverRaw, $cm)) { $cover = $cm[1]; }

        $pos  = strpos($body, '=== ТЕКСТ ===');
        $text = ($pos === false) ? '' : trim(substr($body, $pos + strlen('=== ТЕКСТ ===')));

        if ($slug === '' || $h1 === '' || $text === '') {
            $report['errors'][] = 'Статья №' . $no . ': не разобраны SLUG/H1/ТЕКСТ';
            continue;
        }
        if (isset($bySlug[$slug])) {
            $report['skipped'][] = array('no' => $no, 'slug' => $slug, 'why' => 'уже есть');
            continue;
        }

        $html   = md_to_html($text);
        $imp    = article_import_html($html);
        $blocks = (array)($imp['blocks'] ?? array());
        if (count($blocks) === 0) {
            $report['errors'][] = 'Статья №' . $no . ': импорт не дал блоков';
            continue;
        }

        $srcWords = norm_words(md_plain($text));
        $dstWords = norm_words(blocks_text($blocks));
        if (implode(' ', $srcWords) !== implode(' ', $dstWords)) {
            $lim = min(count($srcWords), count($dstWords));
            $at  = -1;
            for ($w = 0; $w < $lim; $w++) {
                if ($srcWords[$w] !== $dstWords[$w]) { $at = $w; break; }
            }
            if ($at < 0 && count($srcWords) !== count($dstWords)) { $at = $lim; }
            $report['word_diffs'][] = array(
                'no' => $no, 'slug' => $slug,
                'src_words' => count($srcWords), 'dst_words' => count($dstWords), 'at' => $at,
                'src' => ($at >= 0) ? implode(' ', array_slice($srcWords, max(0, $at - 6), 14)) : '',
                'dst' => ($at >= 0) ? implode(' ', array_slice($dstWords, max(0, $at - 6), 14)) : '',
            );
        }

        $related = array();
        foreach ($links as $lk) {
            $rel = (string)preg_replace('#^https?://calc-doc\.ru#', '', (string)$lk['url']);
            $related[] = array('title' => (string)$lk['anchor'], 'url' => $rel);
        }

        $fields = array(
            'title' => $h1, 'slug' => $slug, 'breadcrumb' => $h1,
            'category' => isset($categories[$no]) ? $categories[$no] : 'Статьи',
            'description' => $desc, 'seo_title' => $seoTitle,
            'keywords' => implode(', ', $keys), 'excerpt' => $desc,
            'author' => 'CalcDoc',
            'date_published' => ($publishAt !== null) ? $publishAt : date('Y-m-d'),
            'date_modified' => date('Y-m-d'),
            'image' => '', 'intro' => '', 'blocks' => $blocks,
            'faq' => array(), 'related' => $related, 'cta' => '',
        );
        $clean = articles_clean($fields, false);
        if ($clean['error'] !== '') {
            $report['errors'][] = 'Статья №' . $no . ': ' . $clean['error'];
            continue;
        }

        $now = date('Y-m-d H:i:s');
        $newRecords[] = array(
            'id' => 'art-' . $slug,
            'status' => $status,
            'created' => $now,
            'modified' => $now,
            'url' => '/blog/' . $slug . '/',
            'published_at' => '',
            'article_no' => $no,
            'publish_at' => $publishAt,
            'keys' => $keys,
            'links' => $links,
            'cover' => $cover,
            'fields' => $clean['fields'],
        );
        $bySlug[$slug] = true;
        $report['files'][$file] = (int)$report['files'][$file] + 1;
        $report['added'][] = array(
            'no' => $no, 'slug' => $slug, 'status' => $status, 'publish_at' => $publishAt,
            'blocks' => count($clean['fields']['blocks']),
            'words' => count(norm_words(blocks_text($clean['fields']['blocks']))),
            'cover' => $cover, 'links' => count($links), 'keys' => count($keys),
        );
    }
}

if (count($newRecords) > 0 && !$dry) {
    $list = articles_all()['articles'];
    foreach ($newRecords as $rec) { $list[] = $rec; }
    if (!articles_save_all($list)) { $report['errors'][] = 'Не удалось записать content/articles.json'; }
}

$report['dry_run']          = $dry;
$report['count_added']      = count($newRecords);
$report['count_errors']     = count($report['errors']);
$report['count_word_diffs'] = count($report['word_diffs']);
echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
exit(($report['count_errors'] > 0) ? 1 : 0);
