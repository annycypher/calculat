<?php
/* seo/setup.php — настройка Google Search Console: ключ Service Account, проверка соединения,
   выбор сайта, cron-строка и инструкция по созданию ключа (Фаза 1 SEO-модуля, 26.09.2026). */
declare(strict_types=1);

require __DIR__ . '/../inc/config.php';
require __DIR__ . '/../inc/auth.php';
require __DIR__ . '/../inc/ui.php';
require __DIR__ . '/../inc/seo-gsc.php';

panel_session_start();
ensure_guards();
require_login();
seo_gsc_init();

if (seo_gsc_setting('cron_token', '') === '') {
    seo_gsc_set_setting('cron_token', bin2hex(random_bytes(20)));
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $op = (string)($_POST['op'] ?? '');
    if ($op === 'upload_key') {
        $err = '';
        if (!isset($_FILES['keyfile']) || !is_array($_FILES['keyfile']) || (int)($_FILES['keyfile']['error'] ?? 1) !== 0) {
            $err = 'файл не загрузился';
        } else {
            $raw = (string)@file_get_contents($_FILES['keyfile']['tmp_name']);
            $k = json_decode($raw, true);
            if (!is_array($k) || (string)($k['type'] ?? '') !== 'service_account' || !isset($k['client_email'], $k['private_key'])) {
                $err = 'это не JSON-ключ Service Account (нужны поля type=service_account, client_email, private_key)';
            } else {
                seo_gsc_key_save($k);
                flash('Ключ сохранён. Нажмите «Проверить соединение».', 'ok');
                log_action('SEO-GSC: загружен ключ Service Account');
                header('Location: ' . panel_url('seo/setup.php'));
                exit;
            }
        }
        if ($err !== '') { flash('Ключ не сохранён: ' . $err, 'error'); }
        header('Location: ' . panel_url('seo/setup.php'));
        exit;
    }
    if ($op === 'test') {
        $key = seo_gsc_key_load();
        if ($key === null) { flash('Сначала загрузите ключ.', 'error'); }
        else {
            try {
                $sites = seo_gsc_sites($key);
                seo_gsc_set_setting('gsc_sites', json_encode($sites));
                if (count($sites) === 0) { flash('Соединение OK, но у service-аккаунта нет доступных сайтов — добавьте его в GSC.', 'error'); }
                else { flash('Соединение OK: сайтов в GSC — ' . count($sites) . '.', 'ok'); log_action('SEO-GSC: проверка соединения OK'); }
            } catch (Exception $e) {
                flash('Ошибка соединения: ' . $e->getMessage(), 'error');
            }
        }
        header('Location: ' . panel_url('seo/setup.php'));
        exit;
    }
    if ($op === 'select_site') {
        $site = (string)($_POST['site'] ?? '');
        if ($site !== '') {
            seo_gsc_set_setting('gsc_site', $site);
            flash('Сайт GSC выбран: ' . $site . '.', 'ok');
        }
        header('Location: ' . panel_url('seo/setup.php'));
        exit;
    }
    if ($op === 'delete_key') {
        seo_gsc_key_delete();
        seo_gsc_set_setting('gsc_sites', '');
        flash('Ключ удалён.', 'ok');
        log_action('SEO-GSC: ключ удалён');
        header('Location: ' . panel_url('seo/setup.php'));
        exit;
    }
    if ($op === 'regen_token') {
        seo_gsc_set_setting('cron_token', bin2hex(random_bytes(20)));
        flash('Токен cron перевыпущен — обновите строку в cron.', 'ok');
        header('Location: ' . panel_url('seo/setup.php'));
        exit;
    }
}

$key = seo_gsc_key_load();
$sites = json_decode(seo_gsc_setting('gsc_sites', '[]'), true);
if (!is_array($sites)) { $sites = array(); }
$site = seo_gsc_setting('gsc_site', '');
$token = seo_gsc_setting('cron_token', '');
$host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'calc-doc.ru';
/* Канонический хост для cron-строки: с локального предпросмотра (127.0.0.1 / localhost)
   строка всё равно должна указывать на рабочий домен — иначе в планировщик sweb попадёт
   адрес предпросмотра, и cron на хостинге не сработает. */
$cronHost = ($host === '' || preg_match('~(^|//|:)(127\.0\.0\.1|localhost|\[::1\])~i', $host))
    ? 'calc-doc.ru' : $host;
$cronUrl = 'https://' . $cronHost . '/' . basename(PANEL_DIR) . '/seo/cron-gsc.php?token=' . $token;
/* Готовая строка для планировщика: весь вывод гасим на месте (>/dev/null 2>&1), иначе cron
   начнёт присылать письма с JSON-ответом скрипта. Токен — текущий, из настроек модуля. */
$cronCmd = "curl -s '" . $cronUrl . "' >/dev/null 2>&1";

panel_page_start('SEO: Google Search Console', 'Ключ Service Account, соединение и автосбор данных', 'seo/setup.php');
?>
<div class='card' id='cron-sweb'>
  <div class='card-head'><h2>Cron-строка для планировщика sweb</h2></div>
  <?php if ($token === ''): ?>
    <p class='hint' style='margin:0'>Токен ещё не создан — обновите страницу, панель создаст его сама.</p>
  <?php else: ?>
    <p class='hint' style='margin:0 0 8px'>Готовая строка для sweb → раздел cron, раз в сутки, например в 07:00. Скопируйте и вставьте как есть — токен уже внутри, менять ничего не нужно.</p>
    <textarea id='cron-gsc-cmd' readonly rows='2' style='width:100%;box-sizing:border-box;padding:10px 12px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.10);border-radius:10px;color:inherit;font-family:ui-monospace,Consolas,monospace;font-size:13px;line-height:1.5;resize:vertical'><?php echo h($cronCmd); ?></textarea>
    <div style='display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:8px'>
      <button class='btn primary copy-btn' type='button' data-for='cron-gsc-cmd'>Скопировать строку</button>
      <span class='hint' style='margin:0'>Токен (текущий, из настроек модуля): <code style='background:rgba(255,255,255,.06);padding:1px 6px;border-radius:6px'><?php echo h($token); ?></code></span>
    </div>
    <form method='post' style='margin-top:12px'><?php echo csrf_field(); ?><input type='hidden' name='op' value='regen_token' /><button class='btn' type='submit' onclick='return confirm(&quot;Перевыпустить токен? Строку в планировщике придётся заменить — иначе cron вернёт 404.&quot;);'>Перевыпустить токен</button></form>
    <p class='hint' style='margin:10px 0 0'>Токен закрывает cron от посторонних: без верного токена <code>cron-gsc.php</code> отдаёт 404. Таймзона данных GSC — America/Los_Angeles, запрашиваем последние 3 дня (компенсация задержки 1–2 суток).</p>
  <?php endif; ?>
</div>

<div class='card'>
  <div class='card-head'><h2>Как подключить (1 раз, ~10 минут)</h2></div>
  <ol class='steps' style='margin:0 0 4px;padding-left:20px;line-height:1.7'>
    <li>Создайте проект в <b>Google Cloud Console</b> — console.cloud.google.com → «Create project».</li>
    <li>Включите API: <b>APIs &amp; Services → Library</b> → найдите «Search Console API» → <b>Enable</b>.</li>
    <li>Создайте Service Account: <b>IAM &amp; Admin → Service Accounts → Create Service Account</b> (имя любое) → Create.</li>
    <li>Создайте JSON-ключ: в списке аккаунтов → «⋮» → <b>Manage keys → Add key → Create new key → JSON</b> — скачается файл.</li>
    <li>Дайте аккаунту доступ в GSC: скопируйте его <b>client_email</b> (вид …@…iam.gserviceaccount.com), откройте <b>search.google.com/search-console</b>, выберите ресурс <b>calc-doc.ru</b> → «Настройки» → «Пользователи и разрешения» → «Добавить пользователя» → вставьте email, роль — «Полный».</li>
  </ol>
  <p class='hint'>После этого загрузите скачанный JSON-файл ниже и нажмите «Проверить соединение».</p>
</div>

<div class='card'>
  <div class='card-head'><h2>Ключ Service Account</h2></div>
  <?php if ($key === null): ?>
    <form method='post' enctype='multipart/form-data' style='display:flex;gap:10px;flex-wrap:wrap;align-items:center'>
      <?php echo csrf_field(); ?>
      <input type='hidden' name='op' value='upload_key' />
      <input type='file' name='keyfile' accept='.json,application/json' required />
      <button class='btn primary' type='submit'>Загрузить ключ</button>
    </form>
    <p class='hint' style='margin:8px 0 0'>Ключ хранится вне публичного доступа (папка content/ закрыта от веба) под случайным именем.</p>
  <?php else: ?>
    <p style='margin:0 0 10px'>Ключ загружен: <b><?php echo h((string)$key['client_email']); ?></b></p>
    <div style='display:flex;gap:10px;flex-wrap:wrap'>
      <form method='post' style='display:inline'><?php echo csrf_field(); ?><input type='hidden' name='op' value='test' /><button class='btn primary' type='submit'>Проверить соединение</button></form>
      <form method='post' style='display:inline'><?php echo csrf_field(); ?><input type='hidden' name='op' value='delete_key' /><button class='btn' type='submit' onclick='return confirm(&quot;Удалить ключ?&quot;);'>Удалить ключ</button></form>
    </div>
    <?php if (count($sites) > 0): ?>
      <form method='post' style='margin-top:12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap'>
        <?php echo csrf_field(); ?>
        <input type='hidden' name='op' value='select_site' />
        <label>Сайт GSC:
          <select name='site' style='min-width:280px'>
            <?php foreach ($sites as $s): ?>
              <option value='<?php echo h((string)$s); ?>' <?php echo ($s === $site) ? 'selected' : ''; ?>><?php echo h((string)$s); ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button class='btn' type='submit'>Сохранить сайт</button>
      </form>
    <?php elseif ($site !== ''): ?>
      <p class='hint' style='margin:10px 0 0'>Сайт: <b><?php echo h($site); ?></b></p>
    <?php endif; ?>
  <?php endif; ?>
</div>

<script>
document.addEventListener('click', function (event) {
  var btn = event.target && event.target.closest ? event.target.closest('.copy-btn') : null;
  if (!btn) { return; }
  var field = document.getElementById(btn.getAttribute('data-for'));
  if (!field) { return; }
  field.focus(); field.select();
  var done = false;
  try {
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(field.value); done = true; }
    else { done = document.execCommand('copy'); }
  } catch (err) { done = false; }
  var old = btn.textContent;
  btn.textContent = done ? 'Скопировано' : 'Нажмите Ctrl+C';
  setTimeout(function () { btn.textContent = old; }, 1800);
});
</script>
<?php panel_page_end(); ?>