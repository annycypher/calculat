<?php
if (!defined('ABSPATH')) { exit; }
global $wpdb;
$idx = calcdoc_e3_search_index_build();
$ws = calcdoc_e3_wordstat_totals();
$ls = calcdoc_e3_links_summary();
echo 'plugin=' . CALCDOC_CORE_VERSION . ' schema=' . get_option('calcdoc_core_db_version') . PHP_EOL;
echo 'index=' . ($idx['ok'] ? $idx['count'] . ' entries, ' . $idx['bytes'] . ' bytes' : 'ERR ' . $idx['error']) . PHP_EOL;
echo 'links_edges=' . calcdoc_e3_links_count() . ' pages=' . (int) ($ls['scanned'] ?? 0)
    . ' orphans=' . (int) ($ls['orphans'] ?? 0) . ' broken=' . count(calcdoc_e3_links_broken_rows())
    . ' summary=' . json_encode($ls, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
echo 'wordstat=' . json_encode($ws, JSON_UNESCAPED_UNICODE) . PHP_EOL;
echo 'settings=' . json_encode(calcdoc_settings(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
echo 'banners=' . count(calcdoc_e3_banner_rows()) . ' reviews=' . count(calcdoc_e3_review_rows('any')) . ' ad_slots=' . count(calcdoc_e3_ad_slots(false)) . PHP_EOL;
