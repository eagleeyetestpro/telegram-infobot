<?php
declare(strict_types=1);

namespace App\Handlers;

use App\Telegram;
use function App\now;
use function App\random_id;
use function App\read_json;
use function App\write_json;

class VerifyHandler
{
    public static function start(int $chatId): void
    {
        $users = read_json('users.json', []);
        $users[$chatId]['state'] = 'waiting_verify_text';
        write_json('users.json', $users);
        Telegram::sendMessage($chatId, 'أرسل المعلومة المراد تدقيقها الآن (نص فقط).');
    }

    public static function processMessage(int $chatId, string $text): bool
    {
        $users = read_json('users.json', []);
        $state = (string)($users[$chatId]['state'] ?? 'ready');
        if ($state !== 'waiting_verify_text') {
            return false;
        }

        if ($text === '') {
            Telegram::sendMessage($chatId, '❌ أرسل نصاً صالحاً.');
            return true;
        }

        $auditId = random_id('AUDIT');
        $audits = read_json('audits.json', []);
        $audits[$auditId] = [
            'id' => $auditId,
            'from_chat_id' => $chatId,
            'text' => $text,
            'status' => 'pending',
            'decision' => null,
            'reason' => null,
            'created_at' => now(),
        ];
        write_json('audits.json', $audits);

        $users[$chatId]['state'] = 'ready';
        write_json('users.json', $users);

        Telegram::sendMessage($chatId, '✅ تم استلام طلب التدقيق. يرجى انتظار النتيجة بأقرب وقت.');

        $settings = \App\app_settings();
        foreach ($settings['admin_ids'] as $adminId) {
            Telegram::sendMessage((int)$adminId, "طلب تدقيق جديد #{$auditId}\n\n{$text}", [
                'inline_keyboard' => [[
                    ['text' => '✅ إيجابي', 'callback_data' => "audit:approve:{$auditId}"],
                    ['text' => '❌ سلبي', 'callback_data' => "audit:reject:{$auditId}"],
                ]],
            ]);
        }

        return true;
    }
}
