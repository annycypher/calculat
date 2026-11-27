<?php
// ocr-build-page.php — собирает НОВУЮ страницу /converters/ocr/index.html из шаблона
// /converters/pdf-to-word/index.html (шапка, подвал, крит-CSS, Метрика — как есть) +
// контентный блок _game-test/ocr-main-block.html + доп. CSS _game-test/ocr-extra.css.
// Существующие файлы НЕ трогаются: только создаётся страница OCR.
// Запуск: php _game-test\ocr-build-page.php
$root  = dirname(__DIR__);
$src   = $root . '/converters/pdf-to-word/index.html';
$dstD  = $root . '/converters/ocr';
$dst   = $dstD . '/index.html';
$blockF = $root . '/_game-test/ocr-main-block.html';
$cssF   = $root . '/_game-test/ocr-extra.css';

$html  = file_get_contents($src);
$block = file_get_contents($blockF);
$css   = file_get_contents($cssF);
if ($html === false || $block === false || $css === false) { fwrite(STDERR, "нет входного файла\n"); exit(1); }

$log = [];
function rep(&$s, $from, $to, $label, &$log) {
  $n = substr_count($s, $from);
  if ($n !== 1) { fwrite(STDERR, "якорь '$label': найдено $n (ожидалось 1)\n"); exit(2); }
  $s = str_replace($from, $to, $s);
  $log[] = $label . ' = ok';
}

$eol = (strpos($html, "\r\n") !== false) ? "\r\n" : "\n";

// 1. Адрес инструмента: canonical, og:url, крошки, отзывы
$nUrl = substr_count($html, 'https://calc-doc.ru/converters/pdf-to-word/');
$html = str_replace('https://calc-doc.ru/converters/pdf-to-word/', 'https://calc-doc.ru/converters/ocr/', $html);
$nRel = substr_count($html, '"/converters/pdf-to-word/"');
$html = str_replace('"/converters/pdf-to-word/"', '"/converters/ocr/"', $html);
$log[] = "url (absolute=$nUrl, relative=$nRel)";

// 2. Мета
rep($html, '<title>Конвертер PDF в Word онлайн — DOCX с форматированием</title>', '<title>Распознать текст с картинки онлайн — OCR бесплатно</title>', 'title', $log);
rep($html, 'content="Конвертер PDF в Word онлайн: текст и таблицы переносятся в редактируемый DOCX со структурой. Файл не покидает устройство — бесплатно и без регистрации."', 'content="Распознать текст с картинки, фото или PDF-скана онлайн и бесплатно: русский и английский, правка перед скачиванием. Без регистрации — файлы не покидают устройство."', 'description', $log);
rep($html, 'content="Конвертер PDF в Word — CalcDoc"', 'content="OCR: распознать текст с картинки, фото и PDF — CalcDoc"', 'og:title', $log);
rep($html, 'content="Конвертер PDF в Word онлайн: текст с форматированием, сканы как изображения и OCR-распознавание. Файл не отправляется на сервер, работает в браузере."', 'content="Распознать текст с картинки, фото или PDF-скана онлайн: русский и английский, правка результата перед скачиванием. Работает в браузере, файлы не отправляются на сервер."', 'og:description', $log);

// 3. JSON-LD: название приложения и крошка
rep($html, '"name": "Конвертер PDF в Word",', '"name": "OCR — распознавание текста",', 'ld-app-name', $log);
rep($html, '"name": "PDF → Word"', '"name": "OCR"', 'ld-crumb-name', $log);

// 4. JSON-LD FAQPage — весь список вопросов шаблона меняем на вопросы OCR
$faqNew = implode($eol, [
  '      { "@type": "Question", "name": "Как распознать текст с картинки бесплатно и без регистрации?", "acceptedAnswer": { "@type": "Answer", "text": "Выберите изображение или PDF, укажите язык и нажмите «Распознать текст». Регистрация и отправка файла на сервер не нужны: распознавание идёт в браузере, а результат можно поправить и скачать как .txt, Word (.docx) или PDF." } },',
  '      { "@type": "Question", "name": "Файлы загружаются на ваш сервер?", "acceptedAnswer": { "@type": "Answer", "text": "Нет. Картинка или PDF читаются локально, распознавание выполняет движок прямо во вкладке браузера. С устройства загружается только движок распознавания и выбранный языковой пакет — один раз, дальше они берутся из кэша." } },',
  '      { "@type": "Question", "name": "Насколько точно распознаётся текст?", "acceptedAnswer": { "@type": "Answer", "text": "На чётком скриншоте или ровном скане 200–300 dpi точность высокая — обычно выше 90 процентов. Ошибки чаще на размытых фото, наклонённых снимках и рукописных записях; числа, имена и даты стоит перепроверять." } },',
  '      { "@type": "Question", "name": "Какие языки поддерживаются?", "acceptedAnswer": { "@type": "Answer", "text": "Русский, английский и режим «Русский + English» для смешанного текста. Скачивается только выбранная языковая модель, поэтому лишний трафик не расходуется, а распознавание идёт быстрее." } },',
  '      { "@type": "Question", "name": "Можно ли распознать несколько файлов сразу?", "acceptedAnswer": { "@type": "Answer", "text": "Да. Можно добавить несколько картинок или PDF: страницы обрабатываются по порядку, а результат собирается в один текст с пометками страниц. Многостраничный PDF распознаётся постранично с прогрессом." } },',
  '      { "@type": "Question", "name": "Работает ли распознавание без интернета?", "acceptedAnswer": { "@type": "Answer", "text": "Первый раз интернет нужен, чтобы скачать движок и языковую модель. Дальше браузер берёт их из кэша, и повторные запуски идут быстрее. Сами файлы в интернет не уходят никогда." } },',
  '      { "@type": "Question", "name": "Можно ли распознать текст с фото бесплатно?", "acceptedAnswer": { "@type": "Answer", "text": "Да. Распознавание текста с фото, скриншота или картинки бесплатно и без регистрации, ограничений на количество файлов нет. Обработка идёт в браузере: фото никуда не отправляется, а результат можно поправить и скачать как .txt, Word (.docx) или PDF." } }',
]);
$cnt = 0;
$html = preg_replace('/      \{ "@type": "Question", "name": "Как перевести PDF в Word.*?через CSV в Excel\." \} \}/s', $faqNew, $html, 1, $cnt);
if ($cnt !== 1) { fwrite(STDERR, "FAQ JSON-LD не заменён (cnt=$cnt)\n"); exit(3); }
$log[] = 'ld-faq = ok';

// 5. Доп. CSS — перед закрытием блока стилей критического CSS
$cssNorm = rtrim(str_replace(["\r\n", "\r"], "\n", $css));
$cnt = 0;
$html = preg_replace(
  '#</style>(\s*)<link rel="stylesheet" href="/bundle\.css\?v=62"#',
  $cssNorm . "\n" . '</style>$1<link rel="stylesheet" href="/bundle.css?v=62"',
  $html, 1, $cnt
);
if ($cnt !== 1) { fwrite(STDERR, "css-inject: cnt=$cnt\n"); exit(3); }
$log[] = 'css-inject = ok';

// 6. Скрипт страницы
rep($html, '<script type="module" src="/js/convert-pdf-docx.min.js?v=43"></script>', '<script type="module" src="/js/convert-ocr.min.js?v=1"></script>', 'script', $log);

// 7. Контентная часть: от <div class="container tool-hero"> до строки <!--SLOT:banner-footer-->
$blockNorm = str_replace(["\r\n", "\r"], "\n", rtrim($block, "\r\n"));
$cnt = 0;
$html = preg_replace(
  '#^    <div class="container tool-hero">.*?^    <!--SLOT:banner-footer-->#ms',
  str_replace('$', '\\$', $blockNorm) . "\n" . '    <!--SLOT:banner-footer-->',
  $html, 1, $cnt
);
if ($cnt !== 1) { fwrite(STDERR, "content splice: cnt=$cnt\n"); exit(4); }
$log[] = 'content splice = ok (' . substr_count($blockNorm, "\n") . ' строк блока)';

// 7б. Единый EOL нового файла — CRLF (как у большинства страниц сайта)
$html = str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $html));

// 8. Запись
if (!is_dir($dstD)) { mkdir($dstD, 0777, true); }
file_put_contents($dst, $html);

// 9. Проверки
$checks = [
  'EDIT парные'    => substr_count($html, '<!--EDIT:') === substr_count($html, '<!--/EDIT:'),
  'EDIT:seo один'  => substr_count($html, '<!--EDIT:seo-->') === 1,
  'EDIT:faq один'  => substr_count($html, '<!--EDIT:faq-->') === 1,
  'title один'     => substr_count($html, '<title>') === 1,
  'h1 один'        => substr_count($html, '<h1>') === 1,
  'canonical=ocr'  => substr_count($html, 'rel="canonical" href="https://calc-doc.ru/converters/ocr/"') === 1,
  'og:url=ocr'     => substr_count($html, 'property="og:url" content="https://calc-doc.ru/converters/ocr/"') === 1,
  'скрипт ocr'     => substr_count($html, '/js/convert-ocr.min.js?v=1') === 1,
  'нет pdfForm'    => substr_count($html, 'id="pdfForm"') === 0,
  'есть ocrForm'   => substr_count($html, 'id="ocrForm"') === 1,
  'есть privacy'   => substr_count($html, 'class="privacy-badge"') === 1,
];
foreach ($log as $l) { echo $l . "\n"; }
echo "--- проверки ---\n";
$ok = true;
foreach ($checks as $k => $v) { echo ($v ? '[OK] ' : '[FAIL] ') . $k . "\n"; if (!$v) $ok = false; }
echo 'размер: ' . strlen($html) . " байт\n";
echo $ok ? "ИТОГ: OK\n" : "ИТОГ: ЕСТЬ ОШИБКИ\n";
exit($ok ? 0 : 5);


