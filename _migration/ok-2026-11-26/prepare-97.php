<?php
/**
 * Отчёт 97: заводит канал «Одноклассники — группа CalcDoc» в реестре «Соцсети»
 * и готовит cookie администратора для проверки экрана снаружи.
 *
 * wp eval-file prepare-97.php
 *
 * @package calcdoc-core
 */

$group = 'https://ok.ru/group/70000061728552';
$found = null;

foreach (calcdoc_social_channels() as $c) {
    if ((string) $c['platform'] === 'ok') {
        $found = $c;
        break;
    }
}

if ($found === null) {
    $res = calcdoc_social_channel_save(array(
        'create'   => 1,
        'platform' => 'ok',
        'title'    => 'Одноклассники — группа CalcDoc',
        'url'      => $group,
        'handle'   => '',
        'mode'     => 'manual',
        'enabled'  => 1,
        'note'     => 'Группа в ОК · посты публикуем вручную, автопост — отдельным шагом',
    ));

    echo 'created: ' . (!empty($res['ok']) ? (string) $res['id'] : 'ОШИБКА: ' . (string) $res['error']) . "\n";
} else {
    echo 'exists: ' . (string) $found['id'] . "\n";
}

foreach (calcdoc_social_channels() as $c) {
    echo $c['id'] . ' | ' . $c['platform'] . ' | ' . $c['title'] . ' | ' . $c['url']
        . ' | ' . $c['mode'] . ' | ' . (!empty($c['enabled']) ? 'on' : 'off') . "\n";
}

/* Cookie на 30 минут: проверяем экран снаружи, ничего постоянного не создаём. */
$expires = time() + 1800;
$manager = WP_Session_Tokens::get_instance(1);
$token   = (string) $manager->create($expires);

$logged = wp_generate_auth_cookie(1, $expires, 'logged_in', $token);
$secure = wp_generate_auth_cookie(1, $expires, 'secure_auth', $token);

file_put_contents(
    '/home/n/novidesiru/cd-check-97.txt',
    LOGGED_IN_COOKIE . '=' . $logged . '; ' . SECURE_AUTH_COOKIE . '=' . $secure . "\n" . $token . "\n"
);

echo "cookie written\n";
