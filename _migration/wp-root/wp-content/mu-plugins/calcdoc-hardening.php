<?php
/**
 * Hardening: закрыть REST-перечисление пользователей для неавторизованных.
 * Редактор и админ-экраны работают как раньше (пользователь залогинен).
 *
 * Происхождение: security-audit-calc-doc-2026-11-04.md, находка P1 №1.
 * Поставлено 16.11.2026 (заход 2а), код — без изменений из аудита.
 * Откат: удалить файл (или весь каталог mu-plugins, созданный этим заходом).
 */
add_filter('rest_endpoints', static function ($endpoints) {
    if (is_user_logged_in()) {
        return $endpoints;
    }
    foreach (array_keys($endpoints) as $route) {
        if (strpos($route, '/wp/v2/users') === 0) {
            unset($endpoints[$route]);
        }
    }
    return $endpoints;
});
