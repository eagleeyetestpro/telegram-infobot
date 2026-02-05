<?php
declare(strict_types=1);

namespace App\Handlers;

use App\Telegram;
use function App\read_json;

class ReportHandler
{
    public static function latest(int $chatId): void
    {
        $report = read_json('report.json', ['text' => 'لا يوجد تقرير حالياً.']);
        Telegram::sendMessage($chatId, "📄 آخر تقرير:\n\n" . (string)($report['text'] ?? 'لا يوجد تقرير حالياً.'));
    }
}
