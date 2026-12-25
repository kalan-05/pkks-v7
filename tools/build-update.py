"""Собрать обновление №122 без данных, конфигурации сервера и учётных записей."""
from pathlib import Path
from sys import argv
from zipfile import ZipFile, ZIP_DEFLATED

ROOT = Path(__file__).resolve().parents[1]
FILES = """
index.php index.html
includes/content.php includes/site-defaults.php includes/requisites.php
includes/render-prices.php includes/render-team.php
css/2_about.css css/4_services.css css/5_price.css css/6_details.css css/7_contacts.css css/nav.css
js/requisites-actions.js js/payment.js
img/pkks-map.svg img/kavweb-on-dark.svg
admin/accept-invite.php admin/index.php admin/prices.php admin/request-password-reset.php
admin/reset-password.php admin/services.php admin/team.php admin/organization.php
admin/payment.php admin/texts.php
admin/api/save-prices.php admin/api/save-services.php admin/api/save-team.php admin/api/upload-team-photo.php
admin/assets/admin.css admin/assets/editor.js
admin/includes/content-store.php admin/includes/content-validation.php admin/includes/qr.php
admin/includes/photo-upload.php admin/includes/editor.php
""".split()


def build(target):
    dest = Path(target).resolve()
    if ROOT in dest.parents or dest.suffix != '.zip':
        raise ValueError('Укажите новый архив .zip за пределами проекта.')
    with ZipFile(dest, 'x', compression=ZIP_DEFLATED) as archive:
        for name in FILES:
            source = ROOT / name
            if source.resolve() != source or not source.is_file():
                raise ValueError(name)
            archive.write(source, name)
    with ZipFile(dest) as archive:
        if archive.testzip() or archive.namelist() != FILES:
            raise ValueError('Ошибка проверки обновления.')


if __name__ == '__main__':
    build(argv[1])
