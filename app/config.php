<?php
declare(strict_types=1);

namespace App;

function app_settings(): array
{
    $defaults = [
        'bot_token' => '',
        'welcome_message' => 'أهلاً بك في بوت الأخبار.',
        'admin_ids' => [],
        'webhook_url' => '',
        'secret_key' => 'change-this-secret-key',
        'admin_password_hash' => password_hash('admin12345', PASSWORD_DEFAULT),
    ];

    return read_json('settings.json', $defaults) + $defaults;
}

function save_app_settings(array $settings): void
{
    write_json('settings.json', $settings);
}
