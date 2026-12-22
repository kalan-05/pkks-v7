<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/admin-layout.php';
require_once __DIR__ . '/content-store.php';

$titles = ['organization'=>'Реквизиты и контакты','team'=>'Сотрудники','services'=>'Услуги','prices'=>'Цены',
    'payment'=>'Оплата СБП','texts'=>'Тексты сайта'];
if (!isset($titles[$section])) { http_response_code(404); exit; }
pkks_admin_require_auth();
if (in_array($section,['organization','payment','texts'], true)) {
    pkks_admin_require_role('primary_admin');
}
header('Cache-Control: private, no-store');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    if (!pkks_admin_verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        echo pkks_json_public(['error'=>'Форма устарела или превышен размер запроса. Проверьте файлы и вход в другой вкладке.']);
        exit;
    }
    try {
        if ($section === 'payment' && isset($_POST['inspect'])) {
            require_once __DIR__ . '/qr.php';
            pkks_checked_qr($_POST['matrix'] ?? '', pkks_content('payment')['url']);
            echo '{"match":true}';
        } else {
            echo pkks_json_public(pkks_store_section($section, $_POST));
        }
    } catch (PkksAdminStaleDataException) {
        http_response_code(409);
        echo pkks_json_public(['conflict'=>pkks_state($section, pkks_content($section))]);
    } catch (InvalidArgumentException $e) {
        http_response_code(422);
        echo pkks_json_public(['error'=>$e->getMessage()]);
    } catch (Throwable) {
        http_response_code(500);
        echo pkks_json_public(['error'=>'Не удалось записать данные. Черновик остался в форме. Проверьте доступность сервера и повторите сохранение.']);
    }
    exit;
}
if (isset($apiOnly)) { http_response_code(405); exit; }
$state = pkks_state($section, pkks_content($section));
$state['owner'] = pkks_admin_current_role() === 'primary_admin';
$state['section'] = $section;
$state['title'] = $titles[$section];
pkks_admin_render_header($titles[$section]);
pkks_admin_render_topbar($titles[$section], 'Управление сайтом');
?>
<nav class="editor-nav">
    <a href="/admin/index.php">← Все разделы</a>
    <a href="/" target="_blank" rel="noopener">Открыть сайт</a>
    <a href="/admin/logout.php">Выйти</a>
</nav>
<noscript>Для редактирования включите JavaScript в браузере.</noscript>
<form id="editor" method="post" enctype="multipart/form-data">
    <?= pkks_admin_csrf_field() ?>
    <div class="editor-bar">
        <div class="editor-actions">
            <button class="pkks-admin-button pkks-admin-button--primary" type="submit">Сохранить изменения</button>
            <button class="pkks-admin-button pkks-admin-button--secondary" id="preview" type="button">Предпросмотр</button>
            <button class="editor-plain" id="cancel" type="button">Отменить</button>
        </div>
        <p id="status" role="status" aria-live="polite">Загружены опубликованные данные</p>
    </div>
    <aside id="conflict" hidden class="editor-box"></aside>
    <div id="fields"></div>
    <div class="editor-actions">
        <button type="submit" class="pkks-admin-button pkks-admin-button--primary">Сохранить изменения</button>
        <button type="button" id="history" class="pkks-admin-button pkks-admin-button--secondary">Восстановить версию</button>
    </div>
</form>
<dialog id="review" aria-labelledby="dialog-title">
    <button id="close" type="button" class="editor-plain">Закрыть</button>
    <h2 id="dialog-title"></h2><div id="dialog-body"></div>
</dialog>
<script id="initial" type="application/json"><?= pkks_json_public($state) ?></script>
<script src="/admin/assets/editor.js?v=124r1-<?= filemtime(dirname(__DIR__) . '/assets/editor.js') ?>" defer></script>
<?php pkks_admin_render_footer();
