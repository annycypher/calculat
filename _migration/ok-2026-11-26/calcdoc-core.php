<?php
/**
 * Plugin Name: CalcDoc Core
 * Description: Данные сайта CalcDoc: типы записей, таксономия, мета-поля, настройки, таблицы и слоты. Тема — только вывод (см. _migration/map-wp.md).
 * Version: 1.5.4
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: CalcDoc
 * Text Domain: calcdoc
 *
 * Правило переноса: всё, что переживёт смену темы, живёт здесь.
 * Никакой вёрстки в этом плагине нет.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('CALCDOC_CORE_VERSION', '1.5.4');
define('CALCDOC_CORE_DIR', __DIR__);

require_once CALCDOC_CORE_DIR . '/inc/meta-keys.php';
require_once CALCDOC_CORE_DIR . '/inc/main-html.php';
require_once CALCDOC_CORE_DIR . '/inc/cpt.php';
require_once CALCDOC_CORE_DIR . '/inc/tax.php';
require_once CALCDOC_CORE_DIR . '/inc/meta.php';
require_once CALCDOC_CORE_DIR . '/inc/head-meta.php';
require_once CALCDOC_CORE_DIR . '/inc/settings.php';
require_once CALCDOC_CORE_DIR . '/inc/articles-queue.php';
require_once CALCDOC_CORE_DIR . '/inc/pgen.php';
require_once CALCDOC_CORE_DIR . '/inc/social.php';
require_once CALCDOC_CORE_DIR . '/inc/bot.php';
require_once CALCDOC_CORE_DIR . '/inc/widget.php';
require_once CALCDOC_CORE_DIR . '/inc/seo.php';
require_once CALCDOC_CORE_DIR . '/inc/gsc.php';
require_once CALCDOC_CORE_DIR . '/inc/psi.php';
require_once CALCDOC_CORE_DIR . '/inc/tables.php';
require_once CALCDOC_CORE_DIR . '/inc/slots.php';
require_once CALCDOC_CORE_DIR . '/inc/banners.php';
require_once CALCDOC_CORE_DIR . '/inc/banners-admin.php';
require_once CALCDOC_CORE_DIR . '/inc/glossary-url.php';
require_once CALCDOC_CORE_DIR . '/inc/stats.php';
require_once CALCDOC_CORE_DIR . '/inc/popular.php';
require_once CALCDOC_CORE_DIR . '/inc/metrika.php';
require_once CALCDOC_CORE_DIR . '/inc/yandex.php';
require_once CALCDOC_CORE_DIR . '/inc/health.php';
require_once CALCDOC_CORE_DIR . '/inc/e3.php';
require_once CALCDOC_CORE_DIR . '/inc/sitemap.php';
require_once CALCDOC_CORE_DIR . '/inc/cover.php';
require_once CALCDOC_CORE_DIR . '/inc/cover-thumb.php';
require_once CALCDOC_CORE_DIR . '/inc/thumb-box.php';
require_once CALCDOC_CORE_DIR . '/inc/blog-list.php';
require_once CALCDOC_CORE_DIR . '/inc/cover-auto.php';
require_once CALCDOC_CORE_DIR . '/inc/social-post.php';
require_once CALCDOC_CORE_DIR . '/inc/tg-autopost.php';
require_once CALCDOC_CORE_DIR . '/inc/vk-autopost.php';
require_once CALCDOC_CORE_DIR . '/inc/editor.php';
require_once CALCDOC_CORE_DIR . '/inc/editor-visual.php';
require_once CALCDOC_CORE_DIR . '/inc/editor-entry.php';

if (is_admin()) {
    require_once CALCDOC_CORE_DIR . '/inc/admin.php';
    require_once CALCDOC_CORE_DIR . '/inc/admin-seo.php';
    require_once CALCDOC_CORE_DIR . '/inc/admin-analytics.php';
    require_once CALCDOC_CORE_DIR . '/inc/admin-e3.php';
    require_once CALCDOC_CORE_DIR . '/inc/party.php';
}

/**
 * РђРєС‚РёРІР°С†РёСЏ: СЂРµРіРёСЃС‚СЂРёСЂСѓРµРј С‚РёРїС‹, Р·Р°С‚РµРј РѕРґРёРЅ СЂР°Р· СЃР±СЂР°СЃС‹РІР°РµРј РїСЂР°РІРёР»Р° Р°РґСЂРµСЃРѕРІ.
 */
function calcdoc_core_activate(): void
{
    calcdoc_register_post_types();
    calcdoc_register_taxonomies();
    calcdoc_ensure_tool_cats();
    calcdoc_core_install_tables();
    add_option(CALCDOC_SETTINGS_OPTION, calcdoc_settings_defaults());
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'calcdoc_core_activate');

/**
 * Р”РµР°РєС‚РёРІР°С†РёСЏ: СѓР±РёСЂР°РµРј СЃРІРѕРё РїСЂР°РІРёР»Р° Р°РґСЂРµСЃРѕРІ, РґР°РЅРЅС‹Рµ РЅРµ С‚СЂРѕРіР°РµРј.
 */
function calcdoc_core_deactivate(): void
{
    calcdoc_queue_unschedule();
    calcdoc_pgen_unschedule();
    calcdoc_social_unschedule();
    calcdoc_tg_unschedule();
    calcdoc_tg_autopost_unschedule();
    calcdoc_gsc_unschedule();
    calcdoc_psi_unschedule();
    calcdoc_yandex_unschedule();
    flush_rewrite_rules();
}
register_deactivation_hook(__FILE__, 'calcdoc_core_deactivate');
