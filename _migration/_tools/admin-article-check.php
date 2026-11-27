<?php
/**
 * Проверка доступности экрана статьи CalcDoc под администратором.
 * Запуск: wp.cmd --user=admin eval-file _migration\_tools\admin-article-check.php
 *
 * Делает реальные HTTP-запросы к админке с auth-cookie админа
 * и печатает код ответа, заголовок страницы и наличие полей редактора.
 */

wp_set_current_user(1);

$cookie  = wp_generate_auth_cookie(1, time() + 3600, 'logged_in');
$headers = array('Cookie' => LOGGED_IN_COOKIE . '=' . $cookie);

$expire = time() + 3600;
$headers['Cookie'] = implode(
	'; ',
	array(
		AUTH_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'auth'),
		SECURE_AUTH_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'secure_auth'),
		LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'logged_in'),
	)
);

$targets = array(
	'list      ' => 'admin.php?page=calcdoc',
	'article-32' => 'admin.php?page=calcdoc-article&id=32',
	'article-36' => 'admin.php?page=calcdoc-article&id=36',
);

foreach ($targets as $label => $rel) {
	$url = admin_url($rel);
	$r   = wp_remote_get(
		$url,
		array(
			'headers'     => $headers,
			'timeout'     => 60,
			'redirection' => 0,
			'sslverify'   => false,
		)
	);

	if (is_wp_error($r)) {
		echo $label . ': ERROR ' . $r->get_error_message() . PHP_EOL;
		continue;
	}

	$code  = wp_remote_retrieve_response_code($r);
	$body  = wp_remote_retrieve_body($r);
	$title = preg_match('~<title>(.*?)</title>~s', $body, $m)
		? trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'))
		: '(no title)';

	printf(
		"%s: HTTP %d | %d B | title: %s | #cd_body: %s | denied: %s | login-form: %s | -> %s" . PHP_EOL,
		$label,
		$code,
		strlen($body),
		$title,
		false !== strpos($body, 'id="cd_body"') ? 'yes' : 'no',
		false !== strpos($body, 'not allowed to access') ? 'YES' : 'no',
		false !== strpos($body, 'loginform') ? 'YES' : 'no',
		wp_remote_retrieve_header($r, 'location')
	);
}

printf(
	"DEBUG: home=%s | cookie-name=%s | cookie-valid-for-user=%s" . PHP_EOL,
	home_url(),
	LOGGED_IN_COOKIE,
	var_export(wp_validate_auth_cookie($cookie, 'logged_in'), true)
);
