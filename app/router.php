<?php
declare(strict_types=1);

namespace App;

use App\Handlers\NewsHandler;
use App\Handlers\OnboardingHandler;
use App\Handlers\ReportHandler;
use App\Handlers\VerifyHandler;

class Router
{
    public static function handle(array $update): void
    {
        if (isset($update['callback_query'])) {
            self::handleCallback($update['callback_query']);
            return;
        }

        $message = $update['message'] ?? null;
        if (!is_array($message)) {
            return;
        }

        $chatId = (int)($message['chat']['id'] ?? 0);
        if ($chatId === 0) {
            return;
        }

        OnboardingHandler::ensureUser($chatId);

        if (OnboardingHandler::isBlocked($chatId)) {
            Telegram::sendMessage($chatId, 'تم حظرك من استخدام البوت.');
            return;
        }

        if (!OnboardingHandler::isSubscribed($chatId)) {
            OnboardingHandler::process($message);
            return;
        }

        $text = trim((string)($message['text'] ?? ''));
        if (VerifyHandler::processMessage($chatId, $text)) {
            return;
        }

        switch ($text) {
            case '📢 قسم الأخبار':
                NewsHandler::open($chatId);
                break;
            case '🛡 قسم تدقيق المعلومات':
                VerifyHandler::start($chatId);
                break;
            case '📄 آخر تقرير':
                ReportHandler::latest($chatId);
                break;
            default:
                Telegram::sendMessage($chatId, 'اختر من لوحة الأزرار.', OnboardingHandler::mainMenuKeyboard());
                break;
        }
    }

    private static function handleCallback(array $callback): void
    {
        $data = (string)($callback['data'] ?? '');
        $adminId = (int)($callback['from']['id'] ?? 0);
        $message = $callback['message'] ?? [];
        $chatId = (int)($message['chat']['id'] ?? 0);
        $messageId = (int)($message['message_id'] ?? 0);

        $settings = app_settings();
        $adminIds = array_map('intval', $settings['admin_ids']);
        if (!in_array($adminId, $adminIds, true)) {
            Telegram::request('answerCallbackQuery', [
                'callback_query_id' => $callback['id'] ?? '',
                'text' => 'غير مصرح',
                'show_alert' => true,
            ]);
            return;
        }

        if (!str_starts_with($data, 'audit:')) {
            return;
        }

        [$prefix, $action, $auditId] = array_pad(explode(':', $data), 3, '');
        $audits = read_json('audits.json', []);
        if (!isset($audits[$auditId]) || $audits[$auditId]['status'] !== 'pending') {
            Telegram::request('answerCallbackQuery', [
                'callback_query_id' => $callback['id'] ?? '',
                'text' => 'الطلب غير متاح',
            ]);
            return;
        }

        $audits[$auditId]['status'] = 'done';
        $audits[$auditId]['decision'] = $action === 'approve' ? 'إيجابي' : 'سلبي';
        $audits[$auditId]['reason'] = $action === 'approve' ? 'تم التأكيد من الإدارة.' : 'تم الرفض من الإدارة.';
        write_json('audits.json', $audits);

        Telegram::editMessageReplyMarkup($chatId, $messageId, ['inline_keyboard' => []]);
        Telegram::sendMessage((int)$audits[$auditId]['from_chat_id'], "نتيجة التدقيق #{$auditId}: {$audits[$auditId]['decision']}\nالسبب: {$audits[$auditId]['reason']}");

        Telegram::request('answerCallbackQuery', [
            'callback_query_id' => $callback['id'] ?? '',
            'text' => 'تم تنفيذ القرار',
        ]);
    }
}
