<?php
/**
 * inc/live-html.php вЂ” Р¶РёРІС‹Рµ С‡РёСЃР»Р° РєР°С‚Р°Р»РѕРіР° РЅР° Р»РµС‚Сѓ (РїСѓР» 3b, С€Р°Рі 3, РўР— v2.3, РІР°СЂРёР°РЅС‚ A).
 *
 * РњРµС…Р°РЅРёР·Рј (v2.3): РјРµС‚С‹ РќР• РїСЂР°РІСЏС‚СЃСЏ. Р¤РёР»СЊС‚СЂ РІС‹РІРѕРґР° РїСЂРё СЂРµРЅРґРµСЂРµ main-HTML РїСЂРѕРіРѕРЅСЏРµС‚
 * СЃРѕРґРµСЂР¶РёРјРѕРµ С‡РµСЂРµР· do_shortcode() Рё РїРѕРґСЃС‚Р°РІР»СЏРµС‚ Р¶РёРІС‹Рµ С‡РёСЃР»Р° С‚РµРј Р¶Рµ РјРѕРґСѓР»РµРј СЃС‡С‘С‚С‡РёРєРѕРІ,
 * С‡С‚Рѕ Рё С€РѕСЂС‚РєРѕРґ `[cd_counts]` (inc/counts.php).
 *
 * Р¦РµР»РµРІРѕР№ РїСѓС‚СЊ РЅР° РїСЂРѕРґРµ: `wp-content/plugins/calcdoc-core/inc/live-html.php`.
 * Р’РєР»СЋС‡РµРЅРёРµ С„РёР»СЊС‚СЂР° (Р¶РёРІРѕР№ СЂРµРЅРґРµСЂ) вЂ” РўРћР›Р¬РљРћ РїРѕ В«РіРѕВ» РІР»Р°РґРµР»СЊС†Р° (В§1.11Р±):
 *   РІ calcdoc-core.php РґРѕР±Р°РІРёС‚СЊ  require_once CALCDOC_CORE_DIR . '/inc/live-html.php';
 *   Рё СЂР°СЃРєРѕРјРјРµРЅС‚РёСЂРѕРІР°С‚СЊ add_filter() РІРЅРёР·Сѓ СЌС‚РѕРіРѕ С„Р°Р№Р»Р°.
 * Р”Рѕ В«РіРѕВ» С„Р°Р№Р» РјРѕР¶РµС‚ РЅР°С…РѕРґРёС‚СЊСЃСЏ РІ СЂРµРїРѕР·РёС‚РѕСЂРёРё Рё РїРѕРґРєР»СЋС‡Р°С‚СЊСЃСЏ СЃРєСЂРёРїС‚Р°РјРё dry-run вЂ”
 * РЅР° СЂРµРЅРґРµСЂ РѕРЅ РЅРµ РІР»РёСЏРµС‚, РїРѕРєР° add_filter() РЅРµ СЂР°СЃРєРѕРјРјРµРЅС‚РёСЂРѕРІР°РЅ.
 *
 * РЎР»РѕРІР°СЂСЊ СЏРєРѕСЂРµР№ Рё СЂСѓСЃСЃРєР°СЏ РїР»СЋСЂР°Р»РёР·Р°С†РёСЏ вЂ” РїРѕСЂС‚ РёР· `_game-test/sync-counts.php`
 * Рё `_tools/wp/replace-counts.php` (РїР°С‚С‚РµСЂРЅ `(?<!\d)`, РїСЂР°РІРёР»Рѕ `about`).
 * `description`/`og` (РјРµС‚Р° `_cd_head_html`) РЅРµ Р·Р°С‚СЂР°РіРёРІР°СЋС‚СЃСЏ.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/* в”Ђв”Ђ С„РѕСЂРјС‹ СЃР»РѕРІ в”Ђв”Ђ */

const CALCDOC_LIVE_CALC = array('РєР°Р»СЊРєСѓР»СЏС‚РѕСЂ', 'РєР°Р»СЊРєСѓР»СЏС‚РѕСЂР°', 'РєР°Р»СЊРєСѓР»СЏС‚РѕСЂРѕРІ');
const CALCDOC_LIVE_GEN  = array('РіРµРЅРµСЂР°С‚РѕСЂ', 'РіРµРЅРµСЂР°С‚РѕСЂР°', 'РіРµРЅРµСЂР°С‚РѕСЂРѕРІ');
const CALCDOC_LIVE_CONV = array('РєРѕРЅРІРµСЂС‚РµСЂ', 'РєРѕРЅРІРµСЂС‚РµСЂР°', 'РєРѕРЅРІРµСЂС‚РµСЂРѕРІ');
const CALCDOC_LIVE_TOOL = array('РёРЅСЃС‚СЂСѓРјРµРЅС‚', 'РёРЅСЃС‚СЂСѓРјРµРЅС‚Р°', 'РёРЅСЃС‚СЂСѓРјРµРЅС‚РѕРІ');

/** Р СѓСЃСЃРєР°СЏ С„РѕСЂРјР° СЃР»РѕРІР° РїРѕ С‡РёСЃР»Сѓ: 1 РєР°Р»СЊРєСѓР»СЏС‚РѕСЂ, 34 РєР°Р»СЊРєСѓР»СЏС‚РѕСЂР°, 21 РєР°Р»СЊРєСѓР»СЏС‚РѕСЂ. */
function calcdoc_live_form(int $n, array $forms): string
{
    $n10  = $n % 10;
    $n100 = $n % 100;
    if ($n10 === 1 && $n100 !== 11) {
        return $forms[0];
    }
    if ($n10 >= 2 && $n10 <= 4 && ($n100 < 12 || $n100 > 14)) {
        return $forms[1];
    }
    return $forms[2];
}

/* в”Ђв”Ђ РїСЂР°РІРёР»Р° (С‚РѕС‚ Р¶Рµ СЃР»РѕРІР°СЂСЊ СЏРєРѕСЂРµР№, С‡С‚Рѕ РІ replace-counts.php / sync-counts.php) в”Ђв”Ђ */

/** РџСЂР°РІРёР»Рѕ В«СЏРєРѕСЂСЊ + С‡РёСЃР»Рѕ + СЃР»РѕРІРѕВ»: С‡РёСЃР»Рѕ Р·Р°РјРµРЅСЏРµС‚СЃСЏ РЅР° Р¶РёРІРѕРµ, СЃР»РѕРІРѕ РїРµСЂРµСЃС‡РёС‚С‹РІР°РµС‚СЃСЏ. */
function calcdoc_live_noun(string $prefix, string $word, string $key, array $forms, string $label, bool $required = false): array
{
    return array(
        're'       => '~(' . $prefix . '(?<!\d))\d+(' . $word . ')~u',
        'kind'     => 'noun',
        'key'      => $key,
        'forms'    => $forms,
        'label'    => $label,
        'required' => $required,
    );
}

/** РџСЂР°РІРёР»Рѕ В«С‚РѕР»СЊРєРѕ С‡РёСЃР»Рѕ РїРµСЂРµРґ РЅРµРёР·РјРµРЅСЏРµРјС‹Рј С…РІРѕСЃС‚РѕРјВ». */
function calcdoc_live_raw(string $pattern, string $key, string $label, bool $required = false): array
{
    return array(
        're'       => $pattern,
        'kind'     => 'raw',
        'key'      => $key,
        'forms'    => array(),
        'label'    => $label,
        'required' => $required,
    );
}

/* в”Ђв”Ђ СЃР»РѕРІР°СЂСЊ РїСЂР°РІРёР» РїРѕ СЃС‚СЂР°РЅРёС†Р°Рј в”Ђв”Ђ */

/**
 * РџСЂР°РІРёР»Р° РїРѕ РєР»СЋС‡Сѓ СЃС‚СЂР°РЅРёС†С‹. РљР»СЋС‡Рё: home (РіР»Р°РІРЅР°СЏ), hub (/calculators/), about (/about/).
 * Р”Р»СЏ СЃС‚СЂР°РЅРёС† РёРЅСЃС‚СЂСѓРјРµРЅС‚РѕРІ (Рё РїСЂРѕС‡РёС…) вЂ” С‚РѕР»СЊРєРѕ В«РѕР±С‰РµРµ С‡РёСЃР»РѕВ» (fallback).
 */
function calcdoc_live_rules(): array
{
    return array(
        'home'  => array(
            'label' => '/',
            'rules' => array(
                calcdoc_live_noun('<td>Р¤РёРЅР°РЅСЃС‹ Рё РЅР°Р»РѕРіРё</td><td>', ' РєР°Р»СЊРєСѓР»СЏС‚РѕСЂ\w*', 'calculators_finance', CALCDOC_LIVE_CALC, 'С‚Р°Р±Р»РёС†Р°: Р¤РёРЅР°РЅСЃС‹ Рё РЅР°Р»РѕРіРё', true),
                calcdoc_live_noun('<td>РЎС‚СЂРѕР№РєР° Рё СЂРµРјРѕРЅС‚</td><td>', ' РєР°Р»СЊРєСѓР»СЏС‚РѕСЂ\w*', 'calculators_construction', CALCDOC_LIVE_CALC, 'С‚Р°Р±Р»РёС†Р°: РЎС‚СЂРѕР№РєР° Рё СЂРµРјРѕРЅС‚', true),
                calcdoc_live_noun('<td>Р”РѕРєСѓРјРµРЅС‚С‹</td><td>', ' РіРµРЅРµСЂР°С‚РѕСЂ\w*', 'generators', CALCDOC_LIVE_GEN, 'С‚Р°Р±Р»РёС†Р°: Р”РѕРєСѓРјРµРЅС‚С‹', true),
                calcdoc_live_noun('<td>РђРІС‚Рѕ</td><td>', ' РєР°Р»СЊРєСѓР»СЏС‚РѕСЂ\w*', 'calculators_auto', CALCDOC_LIVE_CALC, 'С‚Р°Р±Р»РёС†Р°: РђРІС‚Рѕ', true),
                calcdoc_live_noun('<td>РРЅР¶РµРЅРµСЂРЅС‹Рµ СЂР°СЃС‡С‘С‚С‹</td><td>', ' РєР°Р»СЊРєСѓР»СЏС‚РѕСЂ\w*', 'calculators_engineering', CALCDOC_LIVE_CALC, 'С‚Р°Р±Р»РёС†Р°: РРЅР¶РµРЅРµСЂРЅС‹Рµ СЂР°СЃС‡С‘С‚С‹', true),
                calcdoc_live_noun('<td>РљРѕРЅРІРµСЂС‚РµСЂС‹</td><td>', ' РёРЅСЃС‚СЂСѓРјРµРЅС‚\w*', 'converters', CALCDOC_LIVE_TOOL, 'С‚Р°Р±Р»РёС†Р°: РљРѕРЅРІРµСЂС‚РµСЂС‹', true),
            ),
        ),
        'hub'   => array(
            'label' => '/calculators/',
            'rules' => array(
                calcdoc_live_noun('Р”РѕСЃС‚СѓРїРЅРѕ ', ' РёРЅСЃС‚СЂСѓРјРµРЅС‚\w*', 'calculators', CALCDOC_LIVE_TOOL, 'FAQ: В«Р”РѕСЃС‚СѓРїРЅРѕ N РёРЅСЃС‚СЂСѓРјРµРЅС‚РѕРІВ»', true),
                calcdoc_live_raw('~(\d+)( РІ СЂР°Р·РґРµР»Рµ В«Р¤РёРЅР°РЅСЃС‹ Рё РЅР°Р»РѕРіРёВ»)~u', 'calculators_finance', 'FAQ: РІ СЂР°Р·РґРµР»Рµ В«Р¤РёРЅР°РЅСЃС‹ Рё РЅР°Р»РѕРіРёВ»', true),
                calcdoc_live_raw('~(\d+)( РІ СЂР°Р·РґРµР»Рµ В«РЎС‚СЂРѕР№РєР° Рё СЂРµРјРѕРЅС‚В»)~u', 'calculators_construction', 'FAQ: РІ СЂР°Р·РґРµР»Рµ В«РЎС‚СЂРѕР№РєР° Рё СЂРµРјРѕРЅС‚В»', true),
                calcdoc_live_raw('~(\d+)( Р°РІС‚РѕРјРѕР±РёР»СЊРЅС‹\w*)~u', 'calculators_auto', 'FAQ: Р°РІС‚РѕРјРѕР±РёР»СЊРЅС‹С…'),
                calcdoc_live_raw('~(\d+)( РёРЅР¶РµРЅРµСЂРЅС‹\w*)~u', 'calculators_engineering', 'FAQ: РёРЅР¶РµРЅРµСЂРЅС‹С…'),
            ),
        ),
        'about' => array(
            'label' => '/about/',
            'rules' => array(
                calcdoc_live_noun('(?<!<td>)', ' РєР°Р»СЊРєСѓР»СЏС‚РѕСЂ\w*', 'calculators', CALCDOC_LIVE_CALC, 'Рѕ РїСЂРѕРµРєС‚Рµ: РєР°Р»СЊРєСѓР»СЏС‚РѕСЂС‹', true),
            ),
        ),
    );
}

/** РћР±С‰РёРµ РїСЂР°РІРёР»Р° (РіР»Р°РІРЅР°СЏ, В«РІРЅРµ <td>В»): РїСЂРёРјРµРЅСЏСЋС‚СЃСЏ, РµСЃР»Рё РЅРµС‚ СЃРїРµС†РёС„РёС‡РЅРѕРіРѕ РєР»СЋС‡Р°. */
function calcdoc_live_general_rules(): array
{
    return array(
        calcdoc_live_noun('(?<!<td>)', ' РєР°Р»СЊРєСѓР»СЏС‚РѕСЂ\w*', 'calculators', CALCDOC_LIVE_CALC, 'РѕР±С‰РµРµ С‡РёСЃР»Рѕ РєР°Р»СЊРєСѓР»СЏС‚РѕСЂРѕРІ'),
        calcdoc_live_noun('(?<!<td>)', ' РіРµРЅРµСЂР°С‚РѕСЂ\w*', 'generators', CALCDOC_LIVE_GEN, 'РѕР±С‰РµРµ С‡РёСЃР»Рѕ РіРµРЅРµСЂР°С‚РѕСЂРѕРІ'),
        calcdoc_live_noun('(?<!<td>)', ' РєРѕРЅРІРµСЂС‚РµСЂ\w*', 'converters', CALCDOC_LIVE_CONV, 'РѕР±С‰РµРµ С‡РёСЃР»Рѕ РєРѕРЅРІРµСЂС‚РµСЂРѕРІ'),
    );
}

/** Р§РёСЃР»Р° РјРѕРґСѓР»СЏ СЃС‡С‘С‚С‡РёРєРѕРІ: calcdoc_counts_data() (РєРµС€/С‚СЂР°РЅР·РёРµРЅС‚) Р»РёР±Рѕ СЂР°СЃС‡С‘С‚. */
function calcdoc_live_counts(): array
{
    if (function_exists('calcdoc_counts_data')) {
        return calcdoc_counts_data();
    }
    if (function_exists('calcdoc_counts_calc')) {
        return calcdoc_counts_calc();
    }
    return array(
        'calculators' => 0, 'calculators_finance' => 0, 'calculators_construction' => 0,
        'calculators_auto' => 0, 'calculators_engineering' => 0, 'generators' => 0,
        'converters' => 0, 'games' => 0, 'tools' => 0, 'total' => 0,
    );
}

/**
 * РџСЂРѕРіРЅР°С‚СЊ РїСЂР°РІРёР»Р° РїРѕ С‚РµРєСЃС‚Сѓ. $page вЂ” РєР»СЋС‡ СЃС‚СЂР°РЅРёС†С‹ ('home'|'hub'|'about'|'').
 * $log вЂ” Р¶СѓСЂРЅР°Р» В«РЅРµ РЅР°Р№РґРµРЅ СЏРєРѕСЂСЊВ». Р§РёСЃР»Р° Р±РµСЂСѓС‚СЃСЏ РёР· РїРµСЂРµРґР°РЅРЅРѕРіРѕ РјР°СЃСЃРёРІР°.
 */
function calcdoc_live_run(string $text, array $counts, array &$log, string $page = ''): string
{
    $all  = calcdoc_live_rules();
    $list = isset($all[$page]) ? $all[$page]['rules'] : array();

    if ($page === '' || $page === 'home') {
        $list = array_merge($list, calcdoc_live_general_rules());
    }

    foreach ($list as $rule) {
        $hits = 0;
        $text = (string) preg_replace_callback(
            $rule['re'],
            function (array $m) use ($rule, $counts, &$hits, &$log): string {
                $hits++;
                $n = (int) ($counts[$rule['key']] ?? 0);
                if ($rule['kind'] === 'noun') {
                    $new = (string) $m[1] . $n . ' ' . calcdoc_live_form($n, $rule['forms']);
                } else {
                    $new = (string) $n . (string) ($m[2] ?? '');
                }
                if ($new !== (string) $m[0]) {
                    $log[] = $rule['label'] . ': В«' . trim((string) $m[0]) . 'В» в†’ В«' . trim($new) . 'В»';
                }
                return $new;
            },
            $text,
            -1,
            $countAll
        );
        if ($rule['required'] && $hits === 0) {
            $log[] = $rule['label'] . ': РЅРµ РЅР°Р№РґРµРЅ СЏРєРѕСЂСЊ';
        }
    }

    return $text;
}

/**
 * Р¤РёР»СЊС‚СЂ Р¶РёРІС‹С… С‡РёСЃРµР» РґР»СЏ СЂРµРЅРґРµСЂР° main-HTML: do_shortcode() + Р·Р°РјРµРЅР° С‡РёСЃРµР».
 * $page вЂ” РєР»СЋС‡ СЃС‚СЂР°РЅРёС†С‹ (РїРѕ СѓРјРѕР»С‡Р°РЅРёСЋ '' вЂ” С‚РѕР»СЊРєРѕ РѕР±С‰РёРµ РїСЂР°РІРёР»Р°).
 */
function calcdoc_live_html(string $html, string $page = '', array $counts = array()): string
{
    if ($counts === array()) {
        $counts = calcdoc_live_counts();
    }

    $html = do_shortcode($html);

    $log = array();
    return calcdoc_live_run($html, $counts, $log, $page);
}

/* Р’РєР»СЋС‡РµРЅРёРµ С„РёР»СЊС‚СЂР° (Р¶РёРІРѕР№ СЂРµРЅРґРµСЂ) вЂ” РІС‹РїРѕР»РЅРµРЅРѕ РїРѕ В«РіРѕВ» РІР»Р°РґРµР»СЊС†Р° (В§1.11Р±).
   РљР»СЋС‡Рё СЃС‚СЂР°РЅРёС† (calcdoc_shell_current): raw:home вЂ” РіР»Р°РІРЅР°СЏ, raw:tool_archive вЂ”
   /calculators/, post:112 вЂ” /about/, post:566 вЂ” СЃС‚СЂР°РЅРёС†Р°-РґСѓР±Р»СЊ С…Р°Р±Р°. */
add_filter('calcdoc_body_html', static function (string $body, string $key): string {
    $page = '';
    if ($key === 'raw:home') { $page = 'home'; }
    elseif ($key === 'raw:tool_archive' || $key === 'post:566') { $page = 'hub'; }
    elseif ($key === 'post:112') { $page = 'about'; }
    return calcdoc_live_html($body, $page);
}, 20, 2);

