<?php
/**
 * Сквозная проверка сохранения статьи ЧЕРЕЗ HTTP, как из браузера:
 * GET экрана статьи → берём nonce и текст из формы → POST в admin-post.php
 * → проверяем, что `_cd_body_html` обновился → возвращаем запись как было.
 *
 * Запуск: wp.cmd --user=admin eval-file <путь к этому файлу>
 */

wp_set_current_user(1);

$id = 36; // черновик, созданный при импорте
$post = get_post($id);

if (! $post instanceof WP_Post) {
	fwrite(STDERR, "нет записи #$id\n");
	exit(1);
}

$expire = time() + 3600;
$cookie = implode(
	'; ',
	array(
		AUTH_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'auth'),
		SECURE_AUTH_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'secure_auth'),
		LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'logged_in'),
	)
);

$screen = admin_url('admin.php?page=calcdoc-article&id=' . $id);
$get    = wp_remote_get($screen, array('headers' => array('Cookie' => $cookie), 'timeout' => 60));
$html   = wp_remote_retrieve_body($get);

if (! preg_match('~name="calcdoc_article_nonce"\s+value="([^"]+)"~', $html, $m)) {
	fwrite(STDERR, "в форме нет calcdoc_article_nonce\n");
	exit(1);
}
$nonce = $m[1];

if (! preg_match('~<textarea id="cd_body"[^>]*>(.*?)</textarea>~s', $html, $b)) {
	fwrite(STDERR, "в форме нет textarea#cd_body\n");
	exit(1);
}
$inner = html_entity_decode($b[1], ENT_QUOTES, 'UTF-8');

/* Что было до сохранения — вернём в конце. */
$before = array(
	'title' => $post->post_title,
	'body'  => (string) get_post_meta($id, CALCDOC_META_BODY_HTML, true),
	'main'  => (string) get_post_meta($id, CALCDOC_META_MAIN_HTML, true),
	'seo_t' => (string) get_post_meta($id, '_cd_seo_title', true),
	'seo_d' => (string) get_post_meta($id, '_cd_seo_description', true),
	'og'    => (string) get_post_meta($id, '_cd_og_image', true),
);

$marker = '<p>http-marker-' . wp_generate_password(6, false) . '</p>';
$title  = $before['title'] . ' (http)';

$post_response = wp_remote_post(
	admin_url('admin-post.php'),
	array(
		'headers'     => array('Cookie' => $cookie),
		'timeout'     => 60,
		'redirection' => 0,
		'body'        => array(
			'action'                => 'calcdoc_save_article',
			'cd_id'                 => $id,
			'calcdoc_article_nonce' => $nonce,
			'cd_title'              => $title,
			'cd_status'             => 'draft',
			'cd_body'               => $inner . "\n" . $marker,
			'cd_donor'              => 0,
			'cd_seo_title'          => $before['seo_t'],
			'cd_seo_description'    => $before['seo_d'],
			'cd_og_image'           => $before['og'],
		),
	)
);

/* Сохранение сделал веб-процесс — в этом процессе кэш объекта устарел. */
wp_cache_flush();

$saved_body  = (string) get_post_meta($id, CALCDOC_META_BODY_HTML, true);
$saved_title = (string) get_post($id)->post_title;

$checks   = array();
$checks[] = 'GET экрана: HTTP ' . wp_remote_retrieve_response_code($get);
$checks[] = 'nonce из формы: ' . (strlen($nonce) > 0 ? 'есть' : 'НЕТ');
$checks[] = 'textarea#cd_body: ' . strlen($inner) . ' символов';
$checks[] = 'POST: HTTP ' . wp_remote_retrieve_response_code($post_response)
	. ' -> ' . wp_remote_retrieve_header($post_response, 'location');
$checks[] = 'заголовок записан: ' . ($saved_title === $title ? 'да' : 'НЕТ');
$checks[] = 'маркер в _cd_body_html: ' . (false !== strpos($saved_body, $marker) ? 'да' : 'НЕТ');
$checks[] = 'шапка статьи сохранена: '
	. (false !== strpos($saved_body, '<head') || false !== strpos($saved_body, '<!DOCTYPE') ? 'да' : 'НЕТ');

/* Возврат как было. */
wp_update_post(array('ID' => $id, 'post_title' => $before['title']));
update_post_meta($id, CALCDOC_META_BODY_HTML, $before['body']);
update_post_meta($id, CALCDOC_META_MAIN_HTML, $before['main']);
update_post_meta($id, '_cd_seo_title', $before['seo_t']);
update_post_meta($id, '_cd_seo_description', $before['seo_d']);
update_post_meta($id, '_cd_og_image', $before['og']);

$restored = (string) get_post_meta($id, CALCDOC_META_BODY_HTML, true);
$restored_main = (string) get_post_meta($id, CALCDOC_META_MAIN_HTML, true);
$checks[] = 'запись возвращена как была: '
	. ($restored === $before['body'] && $restored_main === $before['main'] && get_post($id)->post_title === $before['title'] ? 'да' : 'НЕТ');

echo implode(' | ', $checks) . PHP_EOL;
