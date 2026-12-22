<?php
declare(strict_types=1);
if (!isset($org)) { return; }
$info = array_map('pkks_escape', $org);
?>
<p data-requisites-field="company"><strong>Фирменное наименование:</strong> <?= $info['company'] ?></p>
<?php if ($org['legal'] !== ''): ?>
<p><strong>Юридический адрес:</strong> <?= $info['legal'] ?></p>
<?php endif; ?>
<p data-requisites-field="address"><strong>Адрес:</strong> <?= $info['address'] ?></p>
<p data-requisites-field="phone"><strong>Телефон:</strong> <?= pkks_phones($org, 'details-list__link') ?></p>
<p data-requisites-field="email"><strong>Электронная почта:</strong> <a class="details-list__link" href="mailto:<?= $info['email'] ?>"><?= $info['email'] ?></a></p>
<p data-requisites-field="registration"><strong>ОГРН</strong> <?= $info['ogrn'] ?> <strong>ИНН</strong> <?= $info['inn'] ?></p>
<p data-requisites-field="statistics"><strong>КПП</strong> <?= $info['kpp'] ?> <strong>ОКПО</strong> <?= $info['okpo'] ?></p>
<p data-requisites-field="bank">р/с <?= $info['account'] ?> в <?= $info['bank'] ?>, к/с <?= $info['correspondent'] ?>, БИК <?= $info['bic'] ?></p>
<p data-requisites-field="director"><strong>Генеральный директор:</strong> <?= $info['director'] ?></p>
<p data-requisites-field="taxation"><strong>Система налогообложения:</strong> <?= $info['taxation'] ?></p>
<?php if ($org['extra'] !== ''): ?>
<p><?= nl2br($info['extra']) ?></p>
<?php endif; ?>
