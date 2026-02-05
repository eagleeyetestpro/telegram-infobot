<?php
declare(strict_types=1);

namespace App\Handlers;

use App\Telegram;
use function App\now;
use function App\read_json;
use function App\write_json;

class OnboardingHandler
{
    public static function ensureUser(int $chatId): void
    {
        $users = read_json('users.json', []);
        if (!isset($users[$chatId])) {
            $users[$chatId] = [
                'chat_id' => $chatId,
                'phone' => null,
                'name' => null,
                'username' => null,
                'subscribed' => false,
                'blocked' => false,
                'state' => 'need_phone',
                'created_at' => now(),
            ];
            write_json('users.json', $users);
        }
    }

    public static function isSubscribed(int $chatId): bool
    {
        $users = read_json('users.json', []);
        return (bool)($users[$chatId]['subscribed'] ?? false);
    }

    public static function isBlocked(int $chatId): bool
    {
        $users = read_json('users.json', []);
        return (bool)($users[$chatId]['blocked'] ?? false);
    }

    public static function process(array $message): void
    {
        $chatId = (int)$message['chat']['id'];
        $users = read_json('users.json', []);
        $user = &$users[$chatId];

        if (isset($message['contact'])) {
            $contact = $message['contact'];
            if ((int)($contact['user_id'] ?? 0) !== $chatId) {
                Telegram::sendMessage($chatId, '❌ يجب مشاركة رقم هاتفك أنت حصراً.');
                return;
            }

            $user['phone'] = (string)($contact['phone_number'] ?? '');
            $user['state'] = 'need_name';
            write_json('users.json', $users);
            Telegram::sendMessage($chatId, 'أرسل اسمك الآن:');
            return;
        }

        if (($user['state'] ?? '') === 'need_name') {
            $name = trim((string)($message['text'] ?? ''));
            if ($name === '') {
                Telegram::sendMessage($chatId, '❌ الاسم مطلوب.');
                return;
            }

            $user['name'] = $name;
            $user['username'] = (string)($message['from']['username'] ?? '');
            $user['state'] = 'ready';
            $user['subscribed'] = true;
            write_json('users.json', $users);

            Telegram::sendMessage($chatId, '✅ تم تفعيل اشتراكك.', self::mainMenuKeyboard());
            return;
        }

        Telegram::sendMessage($chatId, 'يرجى مشاركة رقم الهاتف للمتابعة:', [
            'keyboard' => [
                [[
                    'text' => '📱 مشاركة رقم الهاتف',
                    'request_contact' => true,
                ]],
            ],
            'resize_keyboard' => true,
            'one_time_keyboard' => true,
        ]);
    }

    public static function mainMenuKeyboard(): array
    {
        return [
            'keyboard' => [
                [['text' => '📢 قسم الأخبار'], ['text' => '🛡 قسم تدقيق المعلومات']],
                [['text' => '📄 آخر تقرير']],
            ],
            'resize_keyboard' => true,
        ];
    }
}
