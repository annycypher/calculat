<?php
/* meta-pool5.php — Пул 5 (ТЗ 7): блок «Коротко: ответ» на страницах инструментов.
   Видимый блок + тот же текст в ответе FAQPage. Запуск: php _game-test/meta-pool5.php [--dry] */
declare(strict_types=1);

$root = dirname(__DIR__);
$dry  = in_array('--dry', (array)$argv, true);
$fail = 0;

function save_file(string $file, string $new, string $label): bool {
    global $fail;
    $old = (string)file_get_contents($file);
    if (strncmp($old, "\xEF\xBB\xBF", 3) === 0) { echo "FAIL $label: BOM\n"; $fail++; return false; }
    if (file_put_contents($file, $new) === false) { echo "FAIL $label: write\n"; $fail++; return false; }
    if ((string)file_get_contents($file) !== $new) { echo "FAIL $label: verify\n"; $fail++; return false; }
    return true;
}

$pages = array(
    '/calculators/finance/sick-leave/index.html' => array(
        'text' => 'Больничный в 2026 году оплачивается по стажу: 60% среднего заработка при стаже до 5 лет, 80% — от 5 до 8 лет, 100% — от 8 лет. При стаже меньше 6 месяцев пособие считают из МРОТ. Введите доход за два года и дни болезни — калькулятор ниже покажет сумму.',
        'q' => 'Как оплачивается больничный в 2026 году?',
    ),
    '/generators/auto/raspiska/index.html' => array(
        'text' => 'Да, расписка о получении денег имеет юридическую силу, если в ней указаны ФИО и паспортные данные сторон, сумма цифрами и прописью, дата, основание передачи денег и подпись заёмщика. Нотариус не обязателен. Заполните форму ниже — получите готовый текст и PDF.',
        'q' => 'Что делает расписку о деньгах юридически сильной?',
    ),
    '/calculators/finance/mortgage/index.html' => array(
        'text' => 'Ежемесячный платёж по ипотеке считается по формуле аннуитета: сумма × (ставка/12) ÷ (1 − (1 + ставка/12)^−n). При 10 млн ₽ на 20 лет под 18% платёж — около 161 000 ₽ в месяц. Введите свои данные — калькулятор построит график и покажет переплату.',
        'q' => 'Как посчитать ежемесячный платёж по ипотеке?',
    ),
);

foreach ($pages as $rel => $d) {
    $file = $root . $rel;
    if (!is_file($file)) { echo "FAIL нет файла $rel\n"; $fail++; continue; }
    $html = (string)file_get_contents($file);
    $new  = $html;

    /* видимый блок перед баннером */
    $block = '<div class="container section" id="korotko-otvet">' . "\n"
           . '  <h2 class="section-title">Коротко: ответ</h2>' . "\n"
           . '  <p>' . $d['text'] . '</p>' . "\n"
           . '</div>' . "\n";
    if (strpos($new, $d['text']) !== false) { echo "SKIP (уже) $rel\n"; continue; }
    $n1 = substr_count($new, '<!--SLOT:banner-top-->');
    if ($n1 !== 1) { echo "FAIL $rel: banner-top вхождений $n1\n"; $fail++; continue; }
    $new = str_replace('<!--SLOT:banner-top-->', $block . '<!--SLOT:banner-top-->', $new);

    /* дубль в FAQPage */
    $pos = strpos($new, '"FAQPage"');
    if ($pos === false) { echo "FAIL $rel: нет FAQPage\n"; $fail++; continue; }
    $br = strpos($new, '[', $pos);
    if ($br === false) { echo "FAIL $rel: нет mainEntity\n"; $fail++; continue; }
    $ins = '{"@type": "Question", "name": "' . $d['q'] . '", "acceptedAnswer": {"@type": "Answer", "text": "' . str_replace('"', '\\"', $d['text']) . '"}},';
    $new = substr_replace($new, $ins, $br + 1, 0);

    echo 'OK ' . $rel . ' (block + FAQ, ' . mb_strlen($d['text']) . " зн.)\n";
    if (!$dry) { save_file($file, $new, $rel); }
}
echo ($dry ? 'DRY' : 'готово') . ', ошибок: ' . $fail . "\n";
exit($fail === 0 ? 0 : 1);