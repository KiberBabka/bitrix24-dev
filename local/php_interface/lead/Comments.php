<?php
// 	Задание №3
declare(strict_types=1);

namespace Lead;

use Bitrix\Crm\Timeline\Entity\TimelineTable;
use Bitrix\Crm\Timeline\TimelineType;
use Bitrix\Main\Text\Emoji;
use CCrmOwnerType;

final class Comments
{
    /** @return list<int> */
    public static function leadIds(int $commentId): array
    {
        $rows = TimelineTable::getList([
            'select' => ['LEAD_ID' => 'BINDINGS.ENTITY_ID'],
            'filter' => [
                '=ID' => $commentId,
                '=TYPE_ID' => TimelineType::COMMENT,
                '=BINDINGS.ENTITY_TYPE_ID' => CCrmOwnerType::Lead,
            ],
        ])->fetchAll();

        return array_map('intval', array_column($rows, 'LEAD_ID'));
    }

    private static function filter(int $leadId): array
    {
        return [
            '=TYPE_ID' => TimelineType::COMMENT,
            '=BINDINGS.ENTITY_TYPE_ID' => CCrmOwnerType::Lead,
            '=BINDINGS.ENTITY_ID' => $leadId,
        ];
    }

    public static function count(int $leadId): int
    {
        return (int) TimelineTable::getCount(self::filter($leadId));
    }

    public static function page(int $leadId, int $limit, int $offset = 0, bool $oldestFirst = false): array
    {
        $order = $oldestFirst ? 'ASC' : 'DESC';

        $rows = TimelineTable::getList([
            'select' => ['ID', 'CREATED', 'COMMENT', 'AUTHOR_ID'],
            'filter' => self::filter($leadId),
            'order' => ['CREATED' => $order, 'ID' => $order],
            'limit' => $limit,
            'offset' => $offset,
        ])->fetchAll();

        foreach ($rows as $index => $row) {
            $text = (string) $row['COMMENT'];
            $rows[$index]['COMMENT'] = self::plainText(Emoji::decode($text) ?? $text);
        }

        return $rows;
    }

    public static function plainText(string $text): string
    {
        // Редактор может передать экранированную разметку внутри HTML-сущностей.
        for ($i = 0; $i < 2; $i++) {
            $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
            if ($decoded === $text) {
                break;
            }
            $text = $decoded;
        }

        $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~isu', ' ', $text);
        $text = preg_replace('~</?(?:br|p|div|li|tr|td|h[1-6]|blockquote)\b[^>]*>~iu', ' ', $text);
        $text = strip_tags($text);

        // Границы абзацев разделяем пробелами, строчное оформление убираем целиком.
        $blocks = 'p|br|div|h[1-6]|list|li|\*|quote|code|table|tr|td|th|left|right|center|justify';
        $inline = 'b|i|u|s|del|url|email|user|color|bgcolor|size|font|img|disk|file|mention|tag|span';
        $text = preg_replace('~\[/?(?:' . $blocks . ')(?:[=\s][^\]]*)?/?\]~iu', ' ', $text);
        $text = preg_replace('~\[/?(?:' . $inline . ')(?:[=\s][^\]]*)?/?\]~iu', '', $text);

        // Общие правила для таблицы и поля «Последние взаимодействия».
        $text = preg_replace('/[\x{FE0E}\x{FE0F}\x{20E3}]/u', '', $text);
        $text = preg_replace('/[^\p{L}\p{M}\p{N}№ .,!?…:;«»"\'()–—\-]+/u', ' ', $text);

        return trim(preg_replace('/ +/', ' ', $text));
    }

    /** Комментарии из page() в порядке от новых к старым. */
    public static function summary(array $comments): string
    {
        $lines = [];
        foreach (array_slice($comments, 0, 3) as $comment) {
            $lines[] = $comment['CREATED']->format('d.m') . ' - ' . $comment['COMMENT'];
        }

        return implode("\n", $lines);
    }
}
