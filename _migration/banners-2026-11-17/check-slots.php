<?php
/**
 * Есть ли в телах страниц все четыре места под баннеры.
 *
 * @package calcdoc-core
 */

$slots = array('banner-top', 'banner-mid', 'banner-after-tool', 'banner-footer');
$rows  = array();

$posts = get_posts(array(
    'post_type'      => array('tool', 'post', 'page', 'unit_pair', 'game', 'glossary'),
    'post_status'    => array('publish', 'draft', 'pending', 'private', 'future'),
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'no_found_rows'  => true,
));

foreach ($posts as $id) {
    $body = (string) get_post_meta((int) $id, CALCDOC_META_BODY_HTML, true);

    if ($body === '') {
        continue;
    }

    $missing = array();

    foreach ($slots as $slot) {
        if (strpos($body, '<!--SLOT:' . $slot . '-->') === false) {
            $missing[] = $slot;
        }
    }

    $rows[] = array('id' => (int) $id, 'type' => (string) get_post_type((int) $id), 'missing' => $missing);
}

$raw = get_option(CALCDOC_RAW_PAGES_OPTION);
$raw_missing = array();

if (is_array($raw)) {
    foreach ($raw as $key => $row) {
        $body    = (string) ($row['body'] ?? '');
        $missing = array();

        foreach ($slots as $slot) {
            if (strpos($body, '<!--SLOT:' . $slot . '-->') === false) {
                $missing[] = $slot;
            }
        }

        $raw_missing[$key] = $missing;
    }
}

$bad = array_values(array_filter($rows, static function (array $row): bool {
    return $row['missing'] !== array();
}));

echo 'pages=' . count($rows) . ' without_all_slots=' . count($bad) . "\n";

foreach (array_slice($bad, 0, 15) as $row) {
    echo '  #' . $row['id'] . ' ' . $row['type'] . ': ' . implode(', ', $row['missing']) . "\n";
}

foreach ($raw_missing as $key => $missing) {
    echo '  raw:' . $key . ': ' . ($missing === array() ? 'все есть' : implode(', ', $missing)) . "\n";
}
