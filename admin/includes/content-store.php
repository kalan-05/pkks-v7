<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/content.php';
require_once __DIR__ . '/content-validation.php';
require_once __DIR__ . '/data-revision-lock.php';
require_once __DIR__ . '/photo-upload.php';
require_once __DIR__ . '/audit-log.php';

function pkks_backup_folder(string $section): string
{
    return dirname(pkks_content_path($section)) . '/backups/' . $section;
}

function pkks_version(array $data): string
{
    return hash('sha256', pkks_json_public($data));
}

function pkks_versions(string $section): array
{
    $list = glob(pkks_backup_folder($section) . '/edit-*.json') ?: [];
    rsort($list, SORT_STRING);
    $versions = [];
    foreach ($list as $path) {
        $versions[basename($path)] = gmdate('d.m.Y H:i:s', filemtime($path)+10800);
    }
    return $versions;
}

function pkks_state(string $section, array $saved): array
{
    $data = $saved;
    $vat = null;
    if ($section === 'prices') {
        $data['categories'] ??= [];
        if (!array_key_exists('originalVat', $data)) {
            $data['originalVat'] = $data['notes'][1] ?? '';
            array_splice($data['notes'], 1, 1);
        }
        $vat = pkks_content('organization')['vat'] ?: $data['originalVat'];
    }
    if ($section === 'organization') {
        $prices = pkks_content('prices');
        $vat = [$prices['originalVat'] ?? $prices['notes'][1] ?? '', pkks_defaults()['legacyTax']];
    }
    return ['data'=>$data,'vat'=>$vat,'revision'=>pkks_version($saved),'versions'=>pkks_versions($section)];
}

// Временный файл на том же диске. Не заменяем рабочую версию при неполной записи.
function pkks_replace_file(string $path, string $bytes): void
{
    $tmp = $path . '.' . bin2hex(random_bytes(10)) . '.tmp';
    try {
        if (file_put_contents($tmp, $bytes, LOCK_EX) !== strlen($bytes) || !rename($tmp, $path)) {
            throw new RuntimeException('Ошибка записи.');
        }
    } finally {
        if (is_file($tmp)) { @unlink($tmp); }
    }
}

function pkks_store_section(string $section, array $request): array
{
    $path = pkks_content_path($section);
    return pkks_admin_with_data_lock($path, static function () use ($path,$section,$request) {
        $old = pkks_content($section);
        if (!hash_equals(pkks_version($old), pkks_admin_posted_data_revision($request))) {
            throw new PkksAdminStaleDataException();
        }
        $restore = $request['restore'] ?? '';
        $newFiles = [];
        $folder = pkks_backup_folder($section);
        if (!is_dir($folder) && !mkdir($folder, 0750, true) && !is_dir($folder)) {
            throw new RuntimeException('Резерв недоступен.');
        }
        if ($section === 'payment') {
            pkks_check(($request['confirm'] ?? '') === 'yes', 'Подтвердите изменение платёжных настроек.');
        }
        try {
            if ($restore !== '') {
                pkks_check(isset(pkks_versions($section)[$restore]), 'Эта версия недоступна.');
                $next = pkks_load_json($folder . '/' . $restore);
                if ($section === 'payment') {
                    pkks_check($next['url'] === $old['url'], 'В архиве другая платёжная ссылка.');
                }
                $images = array_column($next['employees'] ?? [], 'photo');
                $images[] = $next['image'] ?? '';
                foreach (array_filter($images) as $image) {
                    pkks_check(is_file(dirname(__DIR__,2) . '/' . $image), 'Для восстановления нужна резервная копия фотографии.');
                }
            } else {
                $data = json_decode($request['content'] ?? '', true, 32, JSON_THROW_ON_ERROR);
                pkks_check(is_array($data), 'Проверьте содержимое формы.');
                $next = pkks_validate_section($section, $data, $old);
                if ($section === 'team') {
                    $pending = $request['uploads'] ?? [];
                    foreach ($next['employees'] as &$person) {
                        $id = $person['id'];
                        if (!isset($pending[$id])) { continue; }
                        $errors = [];
                        $file = pkks_admin_validate_team_photo_upload($_FILES['image_' . $id] ?? null, $errors);
                        pkks_check(!$errors, implode(' ', $errors));
                        $dir = pkks_admin_team_photo_target_dir();
                        $name = pkks_admin_generate_team_photo_filename($id, $file['extension'], $dir);
                        $target = $dir . '/' . $name;
                        pkks_admin_assert_team_photo_target_path($dir,$target);
                        if (!move_uploaded_file($file['tmp_name'], $target)) {
                            throw new RuntimeException('Фото не сохранено.');
                        }
                        $newFiles[] = $target;
                        $person['photo'] = 'img/team/' . $name;
                        unset($pending[$id]);
                    }
                    unset($person);
                    pkks_check(!$pending, 'Не удалось сопоставить фотографии. Проверьте карточки.');
                }
                if ($section === 'payment') {
                    if (!empty($request['matrix'])) {
                        require_once __DIR__ . '/qr.php';
                        $png = pkks_checked_qr($request['matrix'], $old['url']);
                        $next['image'] = 'img/team/payment-' . bin2hex(random_bytes(12)) . '.png';
                        $target = dirname(__DIR__,2) . '/' . $next['image'];
                        pkks_replace_file($target, $png);
                        $newFiles[] = $target;
                        $next['imageBinding'] = pkks_payment_binding($old['url'], $png);
                    } elseif (isset($old['imageBinding'])) {
                        $next['imageBinding'] = $old['imageBinding'];
                    }
                    pkks_check(!$next['enabled'] || $next['image'] !== '', 'Выберите оригинал банковского кода и проверьте его.');
                }
            }
            if ($section === 'payment') {
                pkks_check(pkks_payment_matches($next), 'Изображение не соответствует ссылке. Загрузите проверенный код заново.');
            }
            $backup = $folder . '/edit-' . (new DateTimeImmutable())->format('Ymd-His-u') . '-' . bin2hex(random_bytes(4)) . '.json';
            pkks_replace_file($backup, pkks_json_public($old));
            if (pkks_load_json($backup) !== $old) { throw new RuntimeException('Ошибка проверки копии.'); }
            pkks_replace_file($path, json_encode($next, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR) . "\n");
        } catch (Throwable $e) {
            foreach ($newFiles as $file) { @unlink($file); }
            throw $e;
        }
        try {
            pkks_admin_write_audit_event($restore ? 'content_restore' : 'content_update', [
                'login'=>pkks_admin_current_login(), 'section'=>$section, 'backup_file'=>basename($backup),
            ]);
        } catch (Throwable) {
            error_log('PKKS: недоступна запись журнала изменений.');
        }
        return pkks_state($section, $next);
    });
}
