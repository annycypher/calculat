<?php
/**
 * Проверка меню плагина CalcDoc в админке по настоящему HTTP:
 * на странице «CalcDoc» должны быть пункты «Статьи» и «Мета-теги»,
 * а ссылка на экран статьи — в строках списка.
 *
 * Запуск: wp.cmd --user=admin eval-file <путь к этому файлу>
 */

wp_set_current_user(1);

$expire = time() + 3600;
$cookie = implode(
	'; ',
	array(
		AUTH_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'auth'),
		SECURE_AUTH_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'secure_auth'),
		LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'logged_in'),
	)
);

$response = wp_remote_get(
	admin_url('admin.php?page=calcdoc'),
	array('headers' => array('Cookie' => $cookie), 'timeout' => 60)
);
$html = wp_remote_retrieve_body($response);

$checks   = array();
$checks[] = 'список статей: HTTP ' . wp_remote_retrieve_response_code($response);
$checks[] = 'пункт «Статьи»: ' . (false !== strpos($html, '>Статьи<') ? 'есть' : 'НЕТ');
$checks[] = 'пункт «Мета-теги»: ' . (false !== strpos($html, '>Мета-теги<') ? 'есть' : 'НЕТ');
$checks[] = 'ссылка на экран статьи в списке: '
	. (preg_match('~admin\.php\?page=calcdoc-article(?:&amp;|&#038;|&)id=\d+~', $html) ? 'есть' : 'НЕТ');
$checks[] = 'пункта «Статья» в меню нет: '
	. (false === strpos($html, '>Статья<') ? 'да' : 'НЕТ');

echo implode(' | ', $checks) . PHP_EOL;
