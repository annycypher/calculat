<?php
/**
 * Обложки статей CalcDoc.
 *
 * Правило: обложка статьи — файл в /media/uploads/ с именем
 *   <post_name>-calc-doc-<hash>.jpg        (1200×630, с заголовком — для статьи)
 *   <post_name>-card-calc-doc-<hash>.jpg   (1200×630, без текста — для карточки в /blog/)
 * рядом кладутся пережатые копии -480.webp и -768.webp (делает cwebp на сервере).
 *
 * Всё в этом файле идемпотентно: повторный запуск ничего не дублирует.
 *
 *   wp calcdoc-cover status            — что где стоит
 *   wp calcdoc-cover sync --dry-run    — план вставки в тела статей
 *   wp calcdoc-cover sync              — вставить обложки в _cd_body_html и _cd_main_html
 *   wp calcdoc-cover cards --dry-run   — план замены иконок в карточках /blog/
 *   wp calcdoc-cover cards             — заменить иконки на обложки карточек
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

const CALCDOC_COVER_WIDTH  = 1200;
const CALCDOC_COVER_HEIGHT = 630;

/**
 * Каталог обложек на диске.
 */
function calcdoc_cover_dir(): string
{
    return rtrim(ABSPATH, '/') . '/media/uploads/';
}

/**
 * Имя файла-обложки (без пути) или ''. $kind: article | card.
 */
function calcdoc_cover_file(int $post_id, string $kind = 'article'): string
{
    $post = get_post($post_id);
    if (!$post) {
        return '';
    }
    $mask = $kind === 'card'
        ? $post->post_name . '-card-calc-doc-*.jpg'
        : $post->post_name . '-calc-doc-*.jpg';

    $files = glob(calcdoc_cover_dir() . $mask);
    if (!$files) {
        return '';
    }
    sort($files);

    return basename($files[0]);
}

/**
 * Данные обложки: файл, база без расширения, src, srcset. null — обложки нет.
 *
 * @return array{file:string,base:string,src:string,srcset:string}|null
 */
function calcdoc_cover_data(int $post_id, string $kind = 'article'): ?array
{
    $file = calcdoc_cover_file($post_id, $kind);
    if ($file === '') {
        return null;
    }
    $base = substr($file, 0, -4);
    $url  = '/media/uploads/';

    return array(
        'file'   => $file,
        'base'   => $base,
        'src'    => $url . $file,
        'srcset' => $url . $base . '-480.webp 480w, ' . $url . $base . '-768.webp 768w, ' . $url . $file . ' 1200w',
    );
}

/**
 * <figure> с обложкой статьи или '' если файла нет.
 * $lazy = true — обложка ниже сгиба (для превью).
 */
function calcdoc_cover_figure(int $post_id, string $class = 'post-cover', bool $lazy = false): string
{
    $data = calcdoc_cover_data($post_id);
    if ($data === null) {
        return '';
    }
    $alt  = esc_attr(wp_strip_all_tags((string) get_the_title($post_id)));
    $load = $lazy ? 'lazy' : 'eager';

    return '<figure class="' . esc_attr($class) . '" style="margin:0 0 26px;border-radius:var(--radius,16px);overflow:hidden;border:1px solid var(--border,#e4e6f0);background:var(--bg-soft,#f5f6fb)">'
        . '<img src="' . esc_url($data['src']) . '"'
        . ' srcset="' . esc_attr($data['srcset']) . '"'
        . ' sizes="(max-width: 900px) 100vw, 800px"'
        . ' width="' . CALCDOC_COVER_WIDTH . '" height="' . CALCDOC_COVER_HEIGHT . '"'
        . ' loading="' . $load . '" decoding="async" fetchpriority="high"'
        . ' alt="' . $alt . '"'
        . ' style="width:100%;height:auto;display:block">'
        . '</figure>';
}

/**
 * Обёртка обложки для карточки /blog/: <span class="card-cover"><img …></span>.
 */
function calcdoc_cover_card(int $post_id): string
{
    $data = calcdoc_cover_data($post_id, 'card');
    if ($data === null) {
        return '';
    }
    $alt = esc_attr(wp_strip_all_tags((string) get_the_title($post_id)));

    return '<span class="card-cover">'
        . '<img src="' . esc_url($data['src']) . '"'
        . ' srcset="/media/uploads/' . esc_attr($data['base']) . '-480.webp 480w"'
        . ' sizes="(max-width: 700px) 100vw, 380px"'
        . ' width="' . CALCDOC_COVER_WIDTH . '" height="' . CALCDOC_COVER_HEIGHT . '"'
        . ' loading="lazy" decoding="async" alt="' . $alt . '" /></span>';
}

/**
 * Вставка обложки в меты тела статьи (первый элемент <div class="prose">).
 *
 * @return string inserted|already|no_cover|no_anchor
 */
function calcdoc_cover_sync(int $post_id, bool $dry = false): string
{
    $data = calcdoc_cover_data($post_id);
    if ($data === null) {
        return 'no_cover';
    }
    $figure = calcdoc_cover_figure($post_id);
    $anchor = '<div class="prose">';
    $state  = 'inserted';

    foreach (array(CALCDOC_META_BODY_HTML, CALCDOC_META_MAIN_HTML) as $meta) {
        $html = (string) get_post_meta($post_id, $meta, true);
        if ($html === '') {
            continue;
        }
        if (strpos($html, $data['file']) !== false) {
            $state = 'already';
            continue;
        }
        $pos = strpos($html, $anchor);
        if ($pos === false) {
            if ($state !== 'already') {
                $state = 'no_anchor';
            }
            continue;
        }
        if ($dry) {
            continue;
        }
        $at = $pos + strlen($anchor);
        update_post_meta($post_id, $meta, substr($html, 0, $at) . $figure . substr($html, $at));
    }

    return $state;
}

/**
 * Прогон по всем статьям.
 *
 * @param callable|null $log function(string $line): void
 * @return array<string,int>
 */
function calcdoc_cover_sync_all(bool $dry = false, ?callable $log = null): array
{
    $posts = get_posts(array(
        'post_type'   => 'post',
        'post_status' => 'any',
        'numberposts' => -1,
        'orderby'     => 'ID',
        'order'       => 'ASC',
    ));

    $counts = array('inserted' => 0, 'already' => 0, 'no_cover' => 0, 'no_anchor' => 0);

    foreach ($posts as $post) {
        $state = calcdoc_cover_sync((int) $post->ID, $dry);
        $counts[$state] = ($counts[$state] ?? 0) + 1;
        if ($log !== null && $state !== 'no_cover') {
            $log(sprintf('%s %-52s %s', $dry ? 'dry' : 'ok ', $post->post_name, $state));
        }
    }

    return $counts;
}

/**
 * Карточки /blog/: меняет <span class="card-icon">…</span> на обложку карточки.
 *
 * @return array{replaced:int,left:int,page:int}
 */
function calcdoc_cover_cards(bool $dry = false): array
{
    $page = get_page_by_path('blog');
    if (!$page) {
        return array('replaced' => 0, 'left' => 0, 'page' => 0);
    }

    $result = array('replaced' => 0, 'left' => 0, 'page' => (int) $page->ID);

    foreach (array(CALCDOC_META_BODY_HTML, CALCDOC_META_MAIN_HTML) as $meta) {
        $html = (string) get_post_meta($page->ID, $meta, true);
        if ($html === '' || strpos($html, 'class="card-icon"') === false) {
            continue;
        }
        $new = preg_replace_callback(
            '#<a class="card" href="/blog/([a-z0-9\-]+)/"><span class="card-icon"[^>]*>.*?</svg></span>#s',
            static function (array $m): string {
                $post = get_page_by_path($m[1], OBJECT, 'post');
                if (!$post) {
                    return $m[0];
                }
                $cover = calcdoc_cover_card((int) $post->ID);

                return $cover === '' ? $m[0] : '<a class="card" href="/blog/' . $m[1] . '/">' . $cover;
            },
            $html
        );
        if ($new === null) {
            continue;
        }
        $left = substr_count($new, 'class="card-icon"');
        $result['replaced'] += substr_count($html, 'class="card-icon"') - $left;
        $result['left']      = $left;

        if (!$dry && $new !== $html) {
            update_post_meta($page->ID, $meta, $new);
        }
    }

    return $result;
}

if (defined('WP_CLI') && WP_CLI) {
    /**
     * Обложки статей: status | sync | cards (--dry-run — только план).
     */
    WP_CLI::add_command('calcdoc-cover', static function (array $args, array $assoc): void {
        $action = $args[0] ?? 'status';
        $dry    = !empty($assoc['dry-run']);

        if ($action === 'status') {
            $article = 0;
            $card    = 0;
            foreach (get_posts(array('post_type' => 'post', 'post_status' => 'any', 'numberposts' => -1)) as $post) {
                if (calcdoc_cover_file((int) $post->ID) !== '') {
                    $article++;
                }
                if (calcdoc_cover_file((int) $post->ID, 'card') !== '') {
                    $card++;
                }
            }
            WP_CLI::log(sprintf('обложек статей: %d, карточек: %d', $article, $card));
            return;
        }

        if ($action === 'sync') {
            $counts = calcdoc_cover_sync_all($dry, static function (string $line): void {
                WP_CLI::log($line);
            });
            WP_CLI::success(sprintf(
                '%s: вставлено %d, уже было %d, без обложки %d, без якоря %d',
                $dry ? 'план' : 'готово',
                $counts['inserted'],
                $counts['already'],
                $counts['no_cover'],
                $counts['no_anchor']
            ));
            return;
        }

        if ($action === 'cards') {
            $res = calcdoc_cover_cards($dry);
            WP_CLI::success(sprintf(
                '%s: /blog/ (page %d), заменено %d, иконок осталось %d',
                $dry ? 'план' : 'готово',
                $res['page'],
                $res['replaced'],
                $res['left']
            ));
            return;
        }

        WP_CLI::error('Неизвестное действие: ' . $action . ' (status|sync|cards)');
    });
}



