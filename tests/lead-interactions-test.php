<?php

declare(strict_types=1);

use Lead\Comments;

require_once dirname(__DIR__) . '/local/php_interface/lead/Comments.php';

$check = static function (string $expected, string $actual, string $case): void {
    if ($expected !== $actual) {
        throw new RuntimeException($case . ' — получено ' . var_export($actual, true));
    }
    echo "OK $case\n";
};

$row = static fn(string $date, string $text): array => [
    'CREATED' => new DateTimeImmutable($date),
    'COMMENT' => Comments::plainText($text),
];

$comments = [
    $row('2026-02-01 10:00', '<b>Комментарий №4</b>'),
    $row('2026-01-30 10:00', "С клиентом\nв диалоге."),
    $row('2026-01-28 15:00', '[B]Отправлено[/B]&nbsp;КП'),
    $row('2026-01-27 09:00', 'Первый'),
];
$check('', Comments::summary([]), 'Пустая история');
$check(
    "01.02 - Комментарий №4\n30.01 - С клиентом в диалоге.\n28.01 - Отправлено КП",
    Comments::summary($comments),
    'Три строки, даты и очистка разметки'
);

$comments[2]['COMMENT'] = Comments::plainText('&lt;i&gt;Изменён&lt;/i&gt; <script>test()</script>🚀 #$%');
$check(
    "01.02 - Комментарий №4\n30.01 - С клиентом в диалоге.\n28.01 - Изменён",
    Comments::summary($comments),
    'Правка старого комментария сохраняет место и дату'
);

array_shift($comments);
$check(
    "30.01 - С клиентом в диалоге.\n28.01 - Изменён\n27.01 - Первый",
    Comments::summary($comments),
    'После удаления в тройку возвращается предыдущий'
);
$check(
    'Направлен прайс. ОС даст 28 января',
    Comments::plainText("Направлен прайс.<br>\tОС даст 28 января"),
    'Внутренний перенос не разбивает комментарий'
);

$paragraph = $row('2026-12-24 23:44:41', '[p] С клиентом в диалоге. [/p]');
$check('С клиентом в диалоге.', $paragraph['COMMENT'], 'Абзац из таймлайна в таблице');
$check('24.12 - С клиентом в диалоге.', Comments::summary([$paragraph]), 'Абзац в сводке без лишних p');
$check(
    'Получена заявка. Отправлено КП №12.',
    Comments::plainText('[P]Получена заявка.[/P][p align="left"][b]Отправлено[/b][br]КП №12.[/p]'),
    'Соседние абзацы, переносы и вложенные BB-коды'
);
$check(
    'Связались с клиентом.',
    Comments::plainText('&#91;p&#93;&lt;b&gt;Связались&lt;/b&gt;&nbsp;с клиентом. #$% 🚀&#91;/p&#93;'),
    'HTML-сущности, спецсимволы и эмодзи'
);
$check(
    'pH 7, проект P-12. Поставка согласована.',
    Comments::plainText('[p]pH 7, проект P-12.[/p]<p>Поставка согласована.</p>'),
    'Буквы p и P в исходном тексте сохраняются'
);
