<?php
declare(strict_types=1);

namespace App;

class Telegram
{
    public static function request(string $method, array $params = []): array
    {
        $settings = app_settings();
        $token = $settings['bot_token'] ?? '';
        if ($token === '') {
            return ['ok' => false, 'description' => 'Token is empty'];
        }

        $url = "https://api.telegram.org/bot{$token}/{$method}";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $params,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
        ]);
        $res = curl_exec($ch);
        curl_close($ch);

        $decoded = json_decode((string) $res, true);
        return is_array($decoded) ? $decoded : ['ok' => false, 'description' => 'Invalid response'];
    }

    public static function sendMessage(int $chatId, string $text, ?array $keyboard = null): void
    {
        $params = [
            'chat_id' => $chatId,
            'text' => $text,
        ];
        if ($keyboard !== null) {
            $params['reply_markup'] = json_encode($keyboard, JSON_UNESCAPED_UNICODE);
        }
        self::request('sendMessage', $params);
    }

    public static function editMessageReplyMarkup(int $chatId, int $messageId, array $replyMarkup): void
    {
        self::request('editMessageReplyMarkup', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => json_encode($replyMarkup, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
