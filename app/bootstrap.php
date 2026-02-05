<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/handlers/onboarding.php';
require_once __DIR__ . '/handlers/news.php';
require_once __DIR__ . '/handlers/verify.php';
require_once __DIR__ . '/handlers/report.php';
require_once __DIR__ . '/router.php';

\App\ensure_storage_file('users.json', []);
\App\ensure_storage_file('settings.json', []);
\App\ensure_storage_file('audits.json', []);
\App\ensure_storage_file('report.json', ['text' => 'لا يوجد تقرير حالياً.']);
