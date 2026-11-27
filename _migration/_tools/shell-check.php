<?php
/**
 * Проверка оболочки для страниц без сохранённого тела: поиск, 404, новая запись.
 *
 * Заодно перепроверяется разрез тела (calcdoc_body_parts переехал из админки
 * в inc/main-html.php, поэтому сверяем сборку на всех записях с телом).
 *
 * Запуск: wp.cmd eval-file <путь к этому файлу>
 */

$base = home_url('/');

/**
 * Разбор ответа: что именно пришло в HTML.
 *
 * @return array<string, string>
 */
function cd_shell_probe(string $url): array
{
	$response = wp_remote_get($url, array('timeout' => 60));
	$code     = (int) wp_remote_retrieve_response_code($response);
	$html     = (string) wp_remote_retrieve_body($response);

	$robots = preg_match('#<meta name="robots" content="([^"]*)"#', $html, $m) ? $m[1] : '—';
	$h1     = preg_match('#<h1>(.*?)</h1>#su', $html, $m) ? wp_strip_all_tags($m[1]) : '—';

	return array(
		'code'      => (string) $code,
		'header'    => preg_match('#<header[\s>]#i', $html) ? 'да' : 'НЕТ',
		'cookie'    => false !== strpos($html, 'id="cookieBanner"') ? 'да' : 'НЕТ',
		'footer'    => preg_match('#<footer[\s>]#i', $html) ? 'да' : 'НЕТ',
		'html_tags' => (string) preg_match_all('#<html\b#i', $html),
		'title'     => (string) preg_match_all('#<title>#i', $html),
		'robots'    => $robots,
		'canonical' => (string) preg_match_all('#rel="canonical"#i', $html),
		'ldjson'    => (string) preg_match_all('#application/ld\+json#i', $html),
		'h1'        => $h1,
		'pre'       => (string) substr($html, 0, (int) strpos($html, '<main')),
		'chrome'    => (string) substr(
			$html,
			(int) strpos($html, '<body'),
			(int) strpos($html, '<main') - (int) strpos($html, '<body')
		),
		'post'      => (string) substr($html, (int) strripos($html, '</main>')),
	);
}

$got     = array();
$targets = array(
	'поиск'   => $base . '?s=' . rawurlencode('взносы'),
	'404'     => $base . 'net-takoy-stranicy-404/',
	'статья'  => $base . 'blog/vznosy-ip-2026/',
	'главная' => $base,
);

foreach ($targets as $name => $url) {
	$probe = cd_shell_probe($url);
	$got[ $name ] = $probe;

	echo str_pad($name, 9) . ' код ' . $probe['code']
		. ' | шапка ' . $probe['header']
		. ' | плашка ' . $probe['cookie']
		. ' | подвал ' . $probe['footer']
		. ' | <html> ' . $probe['html_tags']
		. ' | <title> ' . $probe['title']
		. ' | robots ' . $probe['robots']
		. ' | canonical ' . $probe['canonical']
		. ' | ld+json ' . $probe['ldjson']
		. ' | h1: ' . $probe['h1']
		. PHP_EOL;
}

/* Новая запись без тела: оболочка обязана появиться. */
$new_id = wp_insert_post(array(
	'post_title'   => 'Проверка оболочки темы',
	'post_content' => '<p>Текст новой записи.</p>',
	'post_status'  => 'publish',
	'post_type'    => 'post',
));

if (is_wp_error($new_id)) {
	echo 'новая запись: ошибка создания' . PHP_EOL;
	exit;
}

$probe = cd_shell_probe((string) get_permalink($new_id));

echo str_pad('новая', 9) . ' код ' . $probe['code']
	. ' | шапка ' . $probe['header']
	. ' | плашка ' . $probe['cookie']
	. ' | подвал ' . $probe['footer']
	. ' | <html> ' . $probe['html_tags']
	. ' | <title> ' . $probe['title']
	. ' | robots ' . $probe['robots']
	. ' | canonical ' . $probe['canonical']
	. ' | ld+json ' . $probe['ldjson']
	. ' | h1: ' . $probe['h1']
	. PHP_EOL;

wp_delete_post((int) $new_id, true);

/* Разрез тела: сборка обязана совпасть байт-в-байт. */
$ids  = get_posts(array(
	'post_type'      => array('post', 'tool', 'unit_pair', 'glossary', 'game', 'page'),
	'post_status'    => 'any',
	'posts_per_page' => -1,
	'fields'         => 'ids',
));
$ok    = 0;
$total = 0;
$bad   = array();

foreach ($ids as $id) {
	$body = (string) get_post_meta((int) $id, '_cd_body_html', true);

	if ($body === '') {
		continue;
	}

	$total++;
	$parts = calcdoc_body_parts($body);
	$back  = $parts['wrapped']
		? $parts['pre'] . $parts['open'] . $parts['inner'] . $parts['close'] . $parts['post']
		: $parts['inner'];

	if ($back === $body) {
		$ok++;
	} else {
		$bad[] = (int) $id;
	}
}

echo 'разрез тела: ' . $ok . '/' . $total . ' байт-в-байт'
	. ($bad === array() ? '' : ', расхождения у #' . implode(', #', $bad)) . PHP_EOL;

/* Каркас: у поиска и 404 шапка с подвалом должны совпасть со статьёй байт-в-байт. */
$ref = $got['статья'] ?? null;

/**
 * Первое расхождение двух строк — для отчёта.
 */
function cd_shell_diff(string $a, string $b): string
{
	$limit = min(strlen($a), strlen($b));
	$i     = 0;

	while ($i < $limit && $a[ $i ] === $b[ $i ]) {
		$i++;
	}

	return 'первое расхождение на символе ' . $i
		. ': «' . str_replace(array("\r", "\n"), '⏎', substr($a, $i, 60)) . '» ≠ «'
		. str_replace(array("\r", "\n"), '⏎', substr($b, $i, 60)) . '»';
}

foreach (array('поиск', '404') as $name) {
	if ($ref === null || !isset($got[$name])) {
		continue;
	}

	echo 'каркас ' . $name . ': шапка '
		. ($got[$name]['chrome'] === $ref['chrome'] ? 'совпала' : 'РАСХОЖДЕНИЕ — ' . cd_shell_diff($got[$name]['chrome'], $ref['chrome']))
		. ' (' . strlen($got[$name]['chrome']) . '/' . strlen($ref['chrome']) . ' симв.), подвал '
		. ($got[$name]['post'] === $ref['post'] ? 'совпал' : 'РАСХОЖДЕНИЕ')
		. ' (' . strlen($got[$name]['post']) . '/' . strlen($ref['post']) . ' симв.)'
		. PHP_EOL;
}
