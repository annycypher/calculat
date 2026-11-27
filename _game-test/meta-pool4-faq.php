<?php
/* meta-pool4-faq.php — Пул 4 (6.1): FAQPage по таблице 3 ТЗ (вопросы под хвосты запросов).
   Rename = замена текста вопроса (JSON-LD + видимый блок). Add = новый вопрос в JSON-LD FAQPage.
   Запуск: php _game-test/meta-pool4-faq.php [--dry] */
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

$a1 = 'Жёсткого общего лимита нет: по обычному заболеванию оплачивается до 120 дней в году, при уходе за ребёнком до 7 лет — до 60 дней, в остальных случаях срок продлевает врачебная комиссия. Пособие за каждый день считает <a href="/calculators/finance/sick-leave/">калькулятор больничного</a> по стажу и доходу.';
$a2 = 'Три рабочих способа: внести досрочный платёж в уменьшение платежа (а не срока), увеличить срок кредита или рефинансировать ипотеку под меньшую ставку. Сильнее всего платёж снижает досрочное погашение в первые годы. Сравните варианты в <a href="/calculators/finance/mortgage/">ипотечном калькуляторе</a>.';

$pages = array(
    '/calculators/finance/sick-leave/index.html' => array(
        'renames' => array('Как рассчитывается больничный в 2026 году?' => 'Как считается больничный из МРОТ в 2026 году?'),
        'adds'    => array(array('q' => 'Сколько дней больничного оплачивается в год?', 'a' => $a1)),
    ),
    '/generators/auto/raspiska/index.html' => array(
        'renames' => array(
            'Обязательна ли расписка при займе?' => 'Имеет ли расписка о получении денег юридическую силу?',
            'Нужен ли нотариус для расписки?' => 'Нужно ли заверять расписку у нотариуса?',
        ),
    ),
    '/calculators/finance/vacation-pay/index.html' => array(
        'renames' => array('Как считаются отпускные в 2026 году?' => 'Как рассчитать отпускные за 14 дней?'),
    ),
    '/calculators/finance/mortgage/index.html' => array(
        'adds' => array(array('q' => 'Как уменьшить ежемесячный платёж по ипотеке?', 'a' => $a2)),
    ),
    '/calculators/finance/vat/index.html' => array(
        'renames' => array('Как выделить НДС из суммы?' => 'Как выделить НДС 20% из суммы?'),
    ),
    '/calculators/auto/osago/index.html' => array(
        'renames' => array('Почему ОСАГО такое дорогое?' => 'Сколько стоит полис ОСАГО для новичка?'),
    ),
);
$done = 0;
foreach ($pages as $rel => $op) {
    $file = $root . $rel;
    if (!is_file($file)) { echo "FAIL нет файла $rel\n"; $fail++; continue; }
    $html = (string)file_get_contents($file);
    $new  = $html;
    $ok   = true;
    foreach ((array)($op['renames'] ?? array()) as $from => $to) {
        $cnt = substr_count($new, $from);
        if ($cnt === 0) { echo "FAIL $rel: вопрос не найден [$from]\n"; $fail++; $ok = false; continue; }
        $new = str_replace($from, $to, $new);
        echo "  REN $rel: [$from] → [$to] ($cnt)\n";
    }
    foreach ((array)($op['adds'] ?? array()) as $add) {
        $pos = strpos($new, '"FAQPage"');
        if ($pos === false) { echo "FAIL $rel: нет FAQPage\n"; $fail++; $ok = false; continue; }
        $br = strpos($new, '[', $pos);
        if ($br === false) { echo "FAIL $rel: нет mainEntity\n"; $fail++; $ok = false; continue; }
        $ins = '{"@type": "Question", "name": "' . $add['q'] . '", "acceptedAnswer": {"@type": "Answer", "text": "' . str_replace('"', '\\"', $add['a']) . '"}},';
        $new = substr_replace($new, $ins, $br + 1, 0);
        echo "  ADD $rel: [" . $add['q'] . "]\n";
    }
    if (!$ok) { continue; }
    if (!$dry) { save_file($file, $new, $rel); }
    $done++;
}
echo ($dry ? 'DRY: файлы не изменены' : 'готово') . ": обработано $done, ошибок: $fail\n";
exit($fail === 0 ? 0 : 1);