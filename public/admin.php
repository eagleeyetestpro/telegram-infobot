<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Telegram;
use function App\app_settings;
use function App\csrf_token;
use function App\h;
use function App\read_json;
use function App\save_app_settings;
use function App\secure_headers;
use function App\verify_csrf;
use function App\write_json;

secure_headers();
session_start();

$settings = app_settings();
$message = '';

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin.php');
    exit;
}

if (empty($_SESSION['admin_ok'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
        if (password_verify((string)($_POST['password'] ?? ''), (string)$settings['admin_password_hash'])) {
            $_SESSION['admin_ok'] = true;
            header('Location: admin.php');
            exit;
        }
        $message = 'بيانات دخول غير صحيحة.';
    }

    echo '<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>تسجيل دخول الأدمن</title>';
    echo '<body style="font-family:Tahoma;max-width:420px;margin:50px auto">';
    echo '<h2>لوحة التحكم</h2>';
    if ($message) echo '<p style="color:red">' . h($message) . '</p>';
    echo '<form method="post"><input type="hidden" name="action" value="login">';
    echo '<input type="password" name="password" placeholder="كلمة المرور" style="width:100%;padding:10px">';
    echo '<button style="margin-top:10px;padding:10px 16px">دخول</button></form></body></html>';
    exit;
}

$tab = $_GET['tab'] ?? 'users';
$users = read_json('users.json', []);
$audits = read_json('audits.json', []);
$report = read_json('report.json', ['text' => 'لا يوجد تقرير حالياً.']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $message = 'CSRF token غير صالح.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_settings') {
            $settings['bot_token'] = trim((string)($_POST['bot_token'] ?? ''));
            $settings['welcome_message'] = trim((string)($_POST['welcome_message'] ?? ''));
            $settings['webhook_url'] = trim((string)($_POST['webhook_url'] ?? ''));
            $adminIds = array_filter(array_map('trim', explode(',', (string)($_POST['admin_ids'] ?? ''))));
            $settings['admin_ids'] = array_map('intval', $adminIds);
            if (!empty($_POST['new_password'])) {
                $settings['admin_password_hash'] = password_hash((string)$_POST['new_password'], PASSWORD_DEFAULT);
            }
            save_app_settings($settings);
            $message = 'تم حفظ الإعدادات.';
        }

        if ($action === 'test_bot') {
            $res = Telegram::request('getMe');
            $message = (bool)($res['ok'] ?? false) ? 'نجح اختبار البوت.' : 'فشل الاختبار: ' . (string)($res['description'] ?? 'unknown');
        }

        if ($action === 'set_webhook') {
            $res = Telegram::request('setWebhook', ['url' => $settings['webhook_url']]);
            $message = (bool)($res['ok'] ?? false) ? 'تم تفعيل Webhook.' : 'فشل تفعيل Webhook: ' . (string)($res['description'] ?? 'unknown');
        }

        if ($action === 'toggle_block') {
            $chatId = (string)($_POST['chat_id'] ?? '');
            if (isset($users[$chatId]) && ($_POST['confirm'] ?? '') === 'yes') {
                $users[$chatId]['blocked'] = !($users[$chatId]['blocked'] ?? false);
                write_json('users.json', $users);
                $message = 'تم تحديث حالة المستخدم.';
            }
        }

        if ($action === 'private_msg') {
            $chatId = (int)($_POST['chat_id'] ?? 0);
            $text = trim((string)($_POST['msg'] ?? ''));
            if ($chatId > 0 && $text !== '' && ($_POST['confirm'] ?? '') === 'yes') {
                Telegram::sendMessage($chatId, $text);
                $message = 'تم إرسال الرسالة الخاصة.';
            }
        }

        if ($action === 'send_news') {
            $dir = (string)($_POST['direction'] ?? '');
            $fire = (string)($_POST['fire'] ?? '');
            $type = (string)($_POST['type'] ?? '');
            $extra = trim((string)($_POST['extra'] ?? ''));

            $news = "⚠️ خرق للهدنة من الجهة: {$dir}\n";
            $news .= "الرمي: {$fire}\n";
            $news .= "تصنيف الخرق: {$type}\n";
            $news .= "تفاصيل إضافية: {$extra}";

            if (($_POST['confirm'] ?? '') === 'yes') {
                foreach ($users as $u) {
                    if (($u['subscribed'] ?? false) && !($u['blocked'] ?? false)) {
                        Telegram::sendMessage((int)$u['chat_id'], $news);
                    }
                }
                $message = 'تم إرسال الخبر للمشتركين.';
            } else {
                $message = 'تم الإلغاء. فعّل خيار التأكيد للإرسال.';
            }
        }

        if ($action === 'audit_decision') {
            $auditId = (string)($_POST['audit_id'] ?? '');
            $decision = (string)($_POST['decision'] ?? '');
            $reason = trim((string)($_POST['reason'] ?? ''));
            if (isset($audits[$auditId]) && $reason !== '' && ($_POST['confirm'] ?? '') === 'yes') {
                $audits[$auditId]['status'] = 'done';
                $audits[$auditId]['decision'] = $decision;
                $audits[$auditId]['reason'] = $reason;
                write_json('audits.json', $audits);
                Telegram::sendMessage((int)$audits[$auditId]['from_chat_id'], "نتيجة التدقيق #{$auditId}: {$decision}\nالسبب: {$reason}");
                $message = 'تم إرسال نتيجة التدقيق.';
            }
        }

        if ($action === 'save_report') {
            $reportText = trim((string)($_POST['report_text'] ?? ''));
            write_json('report.json', ['text' => $reportText]);
            $report = ['text' => $reportText];
            $message = 'تم حفظ التقرير.';
        }
    }
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=users.csv');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['chat_id', 'name', 'username', 'phone', 'subscribed', 'blocked']);
    foreach ($users as $u) {
        fputcsv($out, [
            $u['chat_id'] ?? '',
            $u['name'] ?? '',
            $u['username'] ?? '',
            $u['phone'] ?? '',
            (int)($u['subscribed'] ?? false),
            (int)($u['blocked'] ?? false),
        ]);
    }
    fclose($out);
    exit;
}

$csrf = csrf_token();
$adminIdsValue = implode(',', array_map('strval', $settings['admin_ids'] ?? []));

?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <title>لوحة تحكم البوت</title>
  <style>
    body{font-family:Tahoma,Arial;margin:0;background:#f5f6f8}
    .wrap{max-width:1100px;margin:24px auto;background:#fff;padding:18px;border-radius:10px}
    .tabs a{padding:8px 12px;background:#eee;margin-left:8px;border-radius:8px;text-decoration:none;color:#222}
    .tabs a.active{background:#2f7ef7;color:#fff}
    table{width:100%;border-collapse:collapse;margin-top:10px}
    td,th{border:1px solid #ddd;padding:8px;font-size:14px}
    input,select,textarea,button{padding:8px;margin:4px 0}
    .ok{background:#eaf9ee;padding:8px;border:1px solid #96d9a7;border-radius:6px}
  </style>
</head>
<body>
<div class="wrap">
  <div style="display:flex;justify-content:space-between;align-items:center">
    <h2>لوحة تحكم البوت</h2>
    <a href="?logout=1">تسجيل خروج</a>
  </div>

  <?php if ($message): ?><div class="ok"><?= h($message) ?></div><?php endif; ?>

  <div class="tabs">
    <a class="<?= $tab==='users'?'active':'' ?>" href="?tab=users">المستخدمون</a>
    <a class="<?= $tab==='settings'?'active':'' ?>" href="?tab=settings">إعدادات البوت</a>
    <a class="<?= $tab==='news'?'active':'' ?>" href="?tab=news">إرسال الأخبار</a>
    <a class="<?= $tab==='audits'?'active':'' ?>" href="?tab=audits">تدقيق المعلومات</a>
    <a class="<?= $tab==='report'?'active':'' ?>" href="?tab=report">التقرير</a>
  </div>

  <?php if ($tab === 'users'): ?>
    <p><a href="?tab=users&export=csv">تصدير المستخدمين (CSV/Excel)</a></p>
    <table>
      <tr><th>Chat ID</th><th>الاسم</th><th>الهاتف</th><th>الحالة</th><th>إجراءات</th></tr>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><?= h((string)($u['chat_id'] ?? '')) ?></td>
          <td><?= h((string)($u['name'] ?? '')) ?></td>
          <td><?= h((string)($u['phone'] ?? '')) ?></td>
          <td><?= ($u['blocked'] ?? false) ? 'محظور' : 'نشط' ?></td>
          <td>
            <form method="post" style="display:inline-block">
              <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
              <input type="hidden" name="action" value="toggle_block">
              <input type="hidden" name="chat_id" value="<?= h((string)$u['chat_id']) ?>">
              <label><input type="checkbox" name="confirm" value="yes"> تأكيد</label>
              <button><?= ($u['blocked'] ?? false) ? 'فك الحظر' : 'حظر' ?></button>
            </form>
            <form method="post" style="display:inline-block">
              <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
              <input type="hidden" name="action" value="private_msg">
              <input type="hidden" name="chat_id" value="<?= h((string)$u['chat_id']) ?>">
              <input type="text" name="msg" placeholder="رسالة خاصة">
              <label><input type="checkbox" name="confirm" value="yes"> تأكيد</label>
              <button>إرسال</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>

  <?php if ($tab === 'settings'): ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="save_settings">
      <label>توكن البوت</label><br>
      <input style="width:100%" name="bot_token" value="<?= h((string)$settings['bot_token']) ?>"><br>
      <label>رسالة الترحيب</label><br>
      <textarea style="width:100%" name="welcome_message"><?= h((string)$settings['welcome_message']) ?></textarea><br>
      <label>Admin IDs (comma separated)</label><br>
      <input style="width:100%" name="admin_ids" value="<?= h($adminIdsValue) ?>"><br>
      <label>Webhook URL</label><br>
      <input style="width:100%" name="webhook_url" value="<?= h((string)$settings['webhook_url']) ?>"><br>
      <label>كلمة مرور جديدة للوحة (اختياري)</label><br>
      <input style="width:100%" type="password" name="new_password"><br>
      <button>حفظ الإعدادات</button>
    </form>
    <form method="post" style="display:inline-block">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="set_webhook">
      <button>تفعيل Webhook</button>
    </form>
    <form method="post" style="display:inline-block">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="test_bot">
      <button>اختبار البوت</button>
    </form>
  <?php endif; ?>

  <?php if ($tab === 'news'): ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="send_news">
      <label>الجهة</label><br>
      <select name="direction"><option>شرقية</option><option>غربية</option><option>شمالية</option><option>جنوبية</option></select><br>
      <label>الرمي</label><br>
      <select name="fire"><option>صديق</option><option>عدو</option></select><br>
      <label>التصنيف</label><br>
      <select name="type"><option>اعتيادي</option><option>غير اعتيادي</option></select><br>
      <label>نص مخصص</label><br>
      <textarea name="extra" style="width:100%"></textarea><br>
      <label><input type="checkbox" name="confirm" value="yes"> نعم، أؤكد إرسال الخبر</label><br>
      <button>إرسال الخبر</button>
    </form>
  <?php endif; ?>

  <?php if ($tab === 'audits'): ?>
    <table>
      <tr><th>المعرف</th><th>النص</th><th>الحالة</th><th>إجراء</th></tr>
      <?php foreach ($audits as $a): ?>
      <tr>
        <td><?= h((string)$a['id']) ?></td>
        <td><?= h((string)$a['text']) ?></td>
        <td><?= h((string)$a['status']) ?></td>
        <td>
          <?php if (($a['status'] ?? '') === 'pending'): ?>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="audit_decision">
            <input type="hidden" name="audit_id" value="<?= h((string)$a['id']) ?>">
            <select name="decision">
              <option value="إيجابي">إيجابي ✅</option>
              <option value="سلبي">سلبي ❌</option>
            </select>
            <input type="text" name="reason" placeholder="السبب" required>
            <label><input type="checkbox" name="confirm" value="yes"> تأكيد</label>
            <button>إرسال</button>
          </form>
          <?php else: ?>
            <?= h((string)($a['decision'] ?? '')) ?> - <?= h((string)($a['reason'] ?? '')) ?>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>

  <?php if ($tab === 'report'): ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="save_report">
      <textarea name="report_text" style="width:100%;min-height:220px"><?= h((string)$report['text']) ?></textarea><br>
      <button>حفظ التقرير</button>
    </form>
  <?php endif; ?>
</div>
</body>
</html>
