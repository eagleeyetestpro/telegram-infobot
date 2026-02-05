<?php
declare(strict_types=1);

namespace App\Handlers;

use App\Telegram;

class NewsHandler
{
    public static function open(int $chatId): void
    {
        Telegram::sendMessage($chatId, 'سيصلك كل خبر جديد تلقائياً فور نشره من الإدارة.');
    }
}
