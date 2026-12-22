<?php
declare(strict_types=1);

function pkks_render_prices(array $pricesData): string
{
    $rows = pkks_visible_sorted($pricesData['prices'] ?? []);
    $groups = array_merge([['id'=>'', 'title'=>$pricesData['header'] ?? 'Стоимость человеко-часа']], pkks_visible_sorted($pricesData['categories'] ?? []));
    ob_start();
    foreach ($groups as $group) :
        $prices = array_filter($rows, fn($p) => ($p['category'] ?? '') === $group['id']);
        if (!$prices) { continue; }
        ?>
        <div class="pricing-card">
            <h3 class="pricing-card__title"><?= pkks_escape($group['title']) ?></h3>
            <dl class="pricing-table">
            <?php foreach ($prices as $price) : ?>
                <div class="pricing-table__row">
                    <dt><?= pkks_escape($price['title']) ?>
                    <?php if (!empty($price['description'])) : ?><small><?= nl2br(pkks_escape($price['description'])) ?></small><?php endif; ?>
                    </dt>
                    <dd><?= pkks_escape(pkks_price_label($price)) ?></dd>
                </div>
            <?php endforeach; ?>
            </dl>
        </div>
    <?php endforeach;
    if (!empty($pricesData['notes'])) : ?>
        <div class="price-notes">
            <h3 class="price-notes__title"><?= pkks_escape($pricesData['noteHeader'] ?? 'Примечания') ?></h3>
            <div class="price-notes__list">
            <?php foreach ($pricesData['notes'] as $note) : ?>
                <p><?= nl2br(pkks_escape($note)) ?></p>
            <?php endforeach; ?>
            </div>
        </div>
    <?php endif;
    return (string)ob_get_clean();
}

function pkks_price_label(array $row): string
{
    $mode = $row['mode'] ?? 'text';
    if ($mode === 'agreement') {
        return 'По договорённости';
    }
    return trim(($mode === 'from' ? 'от ' : '') . $row['price'] . ' ' . $row['unit']);
}
