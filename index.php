<?php
declare(strict_types=1);

// При прямом обращении к файлу сохраняем строку запроса. Якорь наследует браузер.
if (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) === '/index.php') {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: /' . ($query === '' ? '' : '?' . $query), true, 301);
    exit;
}

require_once __DIR__ . '/includes/bootstrap.php';

$teamData = pkks_load_json(__DIR__ . '/data/team.json');
$servicesData = pkks_load_json(__DIR__ . '/data/services.json');
$pricesData = pkks_load_json(__DIR__ . '/data/prices.json');
require_once __DIR__ . '/includes/content.php';
$org = pkks_organization();
$text = pkks_content('texts');
$payment = pkks_public_qr();
$qrUnavailable = 'Сейчас QR-код недоступен. Попробуйте позже или воспользуйтесь реквизитами конторы.';
$pricesData = pkks_prices_public($pricesData, $org, $text);
?>
<!DOCTYPE html>
<html lang="ru">

<head>
  <meta charset="UTF-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <!-- TITLE -->
  <title><?= pkks_meta($text['pageTitle'], $org) ?></title>
  <!-- FAVICON -->
  <link rel="icon" href="img/1Logo.svg">

  <!-- BASIC SEO -->
  <meta name="description"
    content="<?= pkks_meta($text['meta'], $org) ?>">
  <meta name="robots" content="index,follow,max-image-preview:large">
  <link rel="canonical" href="https://pkks.spb.ru/">

  <!-- OPEN GRAPH -->
  <meta property="og:type" content="website">
  <meta property="og:locale" content="ru_RU">
  <meta property="og:site_name" content="<?= pkks_escape($org['short']) ?>">
  <meta property="og:title" content="<?= pkks_meta($text['pageTitle'], $org) ?>">
  <meta property="og:description"
    content="<?= pkks_meta($text['social'], $org) ?>">
  <meta property="og:image" content="/img/og-cover.png">
  <meta property="og:url" content="https://pkks.spb.ru/">

  <!-- TWITTER -->
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= pkks_meta($text['pageTitle'], $org) ?>">
  <meta name="twitter:description"
    content="<?= pkks_meta($text['social'], $org) ?>">
  <meta name="twitter:image" content="/img/og-cover.png">

  <!-- CSS -->
  <link rel="stylesheet" href="css/normalize.css">
  <link rel="stylesheet" href="css/nav.css?v=122r1">
  <link rel="stylesheet" href="css/root.css?v=017a-r5">
  <link rel="stylesheet" href="css/main.css">
  <link rel="stylesheet" href="css/1_hero-section.css?v=008g">
  <link rel="stylesheet" href="css/2_about.css?v=122r1">
  <link rel="stylesheet" href="css/3_history.css?v=017a-r5">
  <link rel="stylesheet" href="css/4_services.css?v=122r1">
  <link rel="stylesheet" href="css/5_price.css?v=122r1">
  <link rel="stylesheet" href="css/6_details.css?v=122r1">
  <link rel="stylesheet" href="css/7_contacts.css?v=128r1">

  <!-- Fonts Preload -->
  <link rel="preload" href="./font/manrope-cyrillic-regular.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="./font/manrope-cyrillic-medium.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="./font/manrope-cyrillic-bold.woff2" as="font" type="font/woff2" crossorigin>

  <!-- PWA/UI -->
  <meta name="theme-color" content="#101820">

  <!-- JSON-LD: LegalService -->
  <script type="application/ld+json">
    <?= pkks_json_public(pkks_structured($org)) ?>

  </script>

  <!-- JS (defer) -->
  <script defer src="js/menu.js?v=033a"></script>
  <script defer src="vendor/gsap/gsap.min.js?v=3.15.0"></script>
  <script defer src="vendor/gsap/ScrollTrigger.min.js?v=3.15.0"></script>
  <script defer src="vendor/gsap/ScrollSmoother.min.js?v=3.15.0"></script>
  <script defer src="js/gsap-scroll-smoother.js?v=036e"></script>
  <script defer src="js/header.js?v=036a"></script>
  <script defer src="js/requisites-actions.js?v=122r1"></script>
  <?php if ($payment): ?>
  <script defer src="js/payment.js?v=127r1"></script>
  <?php endif; ?>
</head>

<body>
  <a class="skip-link" href="#main-content">Перейти к основному содержанию
  </a>
  <div class="body-wrapper">
    <header id="header" class="header">
      <div class="container header__container">
        <a href="./" class="logo">
          <p class="logo-title"><?= pkks_escape($text['motto']) ?></p>
        </a>
        <nav class="menu" id="menu" aria-label="Основная навигация" aria-hidden="true">
          <ul class="menu__list">
            <li class="menu__item">
              <a class="menu__link active" href="#link1" aria-current="page"><?= pkks_escape($text['about']) ?>
              </a>
            </li>
            <li class="menu__item">
              <a class="menu__link" href="#link2"><?= pkks_escape($text['services']) ?>
              </a>
            </li>
            <li class="menu__item">
              <a class="menu__link" href="#link3"><?= pkks_escape($text['prices']) ?>
              </a>
            </li>
            <li class="menu__item">
              <a class="menu__link" href="#link4"><?= pkks_escape($text['details']) ?>
              </a>
            </li>
            <li class="menu__item">
              <a class="menu__link" href="#link5"><?= pkks_escape($text['contacts']) ?>
              </a>
            </li>
            <li class="menu__item menu__item--phone">
              <a class="menu__link menu__phone-link" href="tel:<?= pkks_phone_uri($org['phone']) ?>">
                <?= pkks_escape($org['phone']) ?>
              </a>
            </li>
          </ul>
        </nav>
        <a class="header__phone" href="tel:<?= pkks_phone_uri($org['phone']) ?>"
             aria-label="Позвонить · <?= pkks_escape($org['short']) ?>">
                <?= pkks_escape($org['phone']) ?>
        </a>
        <button class="header__burger-btn" id="burger" aria-controls="menu" aria-expanded="false"
          aria-label="Открыть меню">
          <span></span><span></span><span></span>
        </button>
      </div>
    </header>

    <div id="smooth-wrapper">
      <div id="smooth-content">
        <main id="main-content" tabindex="-1">
          <div class="hero-parallax-scene" data-hero-parallax-scene>
            <section class="hero-section" data-hero-sticky>
              <div class="hero-section__container container">
                <div class="hero-section__content" data-hero-depth>
                  <div class="hero-section__title">
                    <h1>
                      <span class="hero-section__headline"><?= pkks_escape($text['hero1']) ?></span>
                      <span class="hero-section__headline"><?= pkks_escape($text['hero2']) ?></span>
                    </h1>
                  </div>
                  <div class="text-hero-section">
                    <h2>
                      <span class="hero-section__subtitle"><?= pkks_escape($text['sub1']) ?></span>
                      <span class="hero-section__subtitle"><?= pkks_escape($text['sub2']) ?></span>
                    </h2>
                  </div>
                </div>
              </div>
            </section>
          </div>

      <div class="site-light-overlap" data-site-light-overlap>
        <section class="section-second-about container" data-about-overlap>
        <div class="section-second__title">
          <h2 id="link1"><?= pkks_escape($text['about']) ?></h2>
        </div>

          <?php if ($text['aboutLead'] !== ''): ?><p class="services__lead"><?= nl2br(pkks_escape($text['aboutLead'])) ?></p><?php endif; ?>
        <?= pkks_render_team($teamData) ?>
      </section>

      <section class="section-three-history">
        <div class="section-three-history__container container">
          <div class="title">
            <h2><?= pkks_escape($text['history']) ?></h2>
          </div>
          <p class="section-three-history__lead"><?= pkks_escape($text['historyLead']) ?></p>

          <div class="history-license" aria-label="<?= pkks_escape($text['license']) ?> · <?= pkks_escape($text['licenseDate']) ?>">
            <div class="history-license__number"><?= pkks_escape($text['license']) ?></div>
            <div class="history-license__content">
              <p class="history-license__subtitle"><?= pkks_escape($text['licenseDate']) ?></p>
              <p><?= pkks_escape($text['licenseBody']) ?></p>
            </div>
          </div>

          <dl class="history-facts" aria-label="Ключевые исторические факты">
            <div class="history-facts__item">
              <dt><?= pkks_escape($text['fact1']) ?></dt>
              <dd><?= pkks_escape($text['factNote1']) ?></dd>
            </div>
            <div class="history-facts__item">
              <dt><?= pkks_escape($text['fact2']) ?></dt>
              <dd><?= pkks_escape($text['factNote2']) ?></dd>
            </div>
            <div class="history-facts__item">
              <dt><?= pkks_escape($text['fact3']) ?></dt>
              <dd><?= pkks_escape($text['factNote3']) ?></dd>
            </div>
            <div class="history-facts__item">
              <dt><?= pkks_escape($text['fact4']) ?></dt>
              <dd><?= pkks_escape($text['factNote4']) ?></dd>
            </div>
          </dl>

          <div class="timeline-column">
            <ol class="timeline-box">
              <li class="timeline-content">
                <time><?= pkks_escape($text['event1Date']) ?></time>
                <div class="content">
                  <h3><?= pkks_escape($text['event1Title']) ?></h3>
                  <p><?= pkks_escape($text['event1Body']) ?></p>
                </div>
              </li>
              <li class="timeline-content">
                <time><?= pkks_escape($text['event2Date']) ?></time>
                <div class="content">
                  <h3><?= pkks_escape($text['event2Title']) ?></h3>
                  <p><?= pkks_escape($text['event2Body']) ?></p>
                </div>
              </li>
              <li class="timeline-content timeline-content--accent">
                <time><?= pkks_escape($text['event3Date']) ?></time>
                <div class="content">
                  <h3><?= pkks_escape($text['event3Title']) ?></h3>
                  <p><?= pkks_escape($text['event3Body']) ?></p>
                </div>
              </li>
              <li class="timeline-content">
                <time><?= pkks_escape($text['event4Date']) ?></time>
                <div class="content">
                  <h3><?= pkks_escape($text['event4Title']) ?></h3>
                  <p><?= pkks_escape($text['event4Body']) ?></p>
                </div>
              </li>
              <li class="timeline-content">
                <time><?= pkks_escape($text['event5Date']) ?></time>
                <div class="content">
                  <h3><?= pkks_escape($text['event5Title']) ?></h3>
                  <p><?= pkks_escape($text['event5Body']) ?></p>
                </div>
              </li>
              <li class="timeline-content">
                <time><?= pkks_escape($text['event6Date']) ?></time>
                <div class="content">
                  <h3><?= pkks_escape($text['event6Title']) ?></h3>
                  <p><?= pkks_escape($text['event6Body']) ?></p>
                </div>
              </li>
              <li class="timeline-content">
                <time><?= pkks_escape($text['event7Date']) ?></time>
                <div class="content">
                  <h3><?= pkks_escape($text['event7Title']) ?></h3>
                  <p><?= pkks_escape($text['event7Body']) ?></p>
                </div>
              </li>
              <li class="timeline-content">
                <time><?= pkks_escape($text['event8Date']) ?></time>
                <div class="content">
                  <h3><?= pkks_escape($text['event8Title']) ?></h3>
                  <p><?= pkks_escape($text['event8Body']) ?></p>
                </div>
              </li>
            </ol>
          </div>
        </div>
      </section>
      <section class="section-four-services container">
        <div class="services__title">
          <h2 id="link2"><?= pkks_escape($text['services']) ?></h2>
        </div>
        <p class="services__lead"><?= pkks_escape($text['servicesLead']) ?></p>
        <?= pkks_render_services($servicesData) ?>
      </section>

      <section class="section-five-price container">
        <div class="section-five-price__title">
          <h2 id="link3"><?= pkks_escape($text['prices']) ?></h2>
        </div>
        <div class="section-five-price__content">
          <p class="section-five-price__lead"><?= pkks_escape($text['priceLead']) ?></p>

          <?= pkks_render_prices($pricesData) ?>
        </div>
      </section>

      <section class="section-six-details container">
        <div class="section-six-details__title">
          <h2 id="link4"><?= pkks_escape($text['details']) ?></h2>
        </div>
        <div class="section-six-details__content">
          <div class="details-list">
            <div class="details-list__group" data-requisites-card data-copy="<?= pkks_escape(pkks_export($org)) ?>">
              <?php require __DIR__ . '/includes/requisites.php'; ?>

              <!-- Действия используют только видимые реквизиты этой карточки. -->
              <div class="details-list__actions" data-requisites-actions hidden>
                <button class="details-list__action details-list__action--primary" type="button" data-requisites-copy>
                  Скопировать реквизиты
                </button>
                <button class="details-list__action" type="button" data-requisites-download>
                  Скачать реквизиты
                </button>
              </div>
              <p class="details-list__status" data-requisites-status role="status" aria-live="polite"></p>
            </div>
          </div>
        </div>
      </section>

      <section class="section-seven-contacts">
        <div class="contacts-payment" id="payment">
          <div class="contacts-payment__container container">
            <h2 class="contacts-payment__title"><?= pkks_escape($text['payment']) ?></h2>

            <button class="contacts-payment__button" type="button" disabled aria-label="Оплата через СБП">
              <img src="img/battonprice.webp" title="Здесь можно оплатить" alt="Здесь можно оплатить" loading="lazy"
                decoding="async" width="268" height="268">
            </button>
            <p class="contacts-payment__notice"><?= $qrUnavailable ?></p>
          </div>
        </div>

        <div class="contacts-panel">
          <div class="contacts-panel__container container">
            <div class="contact-title">
              <h2 id="link5"><?= pkks_escape($text['contacts']) ?></h2>
            </div>

            <div class="contact-row">
              <div class="contact-column">
                <div class="contacts-content">
                  <a class="address" href="<?= pkks_escape($org['plan']) ?>" target="_blank" rel="noopener noreferrer" aria-label="Адрес — открыть схему проезда">АДРЕС</a>
                  <ul class="contacts-list">
                    <li><?= pkks_escape($org['office']) ?> <a class="phone" href="<?= pkks_escape($org['plan']) ?>" target="_blank" rel="noopener noreferrer" aria-label="Открыть схему проезда">(схема проезда)</a></li>
                    <li>
                      <span class="contacts-list__label">Телефон:</span>
                      <?= pkks_phones($org, 'phone') ?>
                    </li>
                    <li><span class="contacts-list__label">Электронная почта:</span>
                      <a class="phone" href="mailto:<?= pkks_escape($org['email']) ?>"><?= pkks_escape($org['email']) ?></a>
                    </li>
                    <?php if ($org['schedule'] !== ''): ?><li><?= pkks_escape($org['schedule']) ?></li><?php endif; ?>
                  </ul>
                </div>
              </div>
              <div class="imgEntrance">
                <a class="imgEntrance__link"
                  href="<?= pkks_escape($org['plan']) ?>"
                  target="_blank" rel="noopener noreferrer"
                    aria-label="Фотография входа — открыть схему проезда"><img src="img/offic.webp" title="Офис · <?= pkks_escape($org['company']) ?>"
                    alt="Вход · <?= pkks_escape($org['company']) ?>" loading="lazy" decoding="async" width="1350"
                    height="1060"></a>
              </div>
            </div>
          </div>
        </div>
      </section>

      <div class="map container" id="map">
        <?php if (pkks_map_matches_office($org['office']) && is_readable(__DIR__ . '/img/pkks-map.svg')): ?>
        <div class="map__art">
          <?php readfile(__DIR__ . '/img/pkks-map.svg'); ?>
          <a class="map__frame" href="<?= pkks_escape($org['plan']) ?>" target="_blank" rel="noopener noreferrer"
             aria-label="Открыть схему проезда в PolyMap" aria-describedby="plan-description"></a>
        </div>
        <a class="map__credit" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">© Участники OpenStreetMap</a>
        <?php endif; ?>
        <div class="map__actions details-list__actions">
          <a class="details-list__action details-list__action--primary" href="<?= pkks_escape(pkks_route($org)) ?>" target="_blank" rel="noopener noreferrer">Построить маршрут</a>
          <a class="details-list__action" href="<?= pkks_escape($org['plan']) ?>" target="_blank" rel="noopener noreferrer">Схема входа · PolyMap</a>
        </div>
      </div>
      </div>
        </main>

        <footer id="footer" class="site-footer sectionEight-copyright" role="contentinfo">
          <div class="site-footer__container container">
            <div class="site-footer__brand">
              <p class="site-footer__name"><?= pkks_escape($org['short']) ?></p>
              <p class="site-footer__description"><?= pkks_escape($text['footer']) ?></p>
            </div>

            <nav class="site-footer__nav" aria-label="Навигация в подвале">
              <p class="site-footer__heading"><?= pkks_escape($text['navigation']) ?></p>
              <a href="#link1"><?= pkks_escape($text['footer0']) ?></a>
              <a href="#link2"><?= pkks_escape($text['footer1']) ?></a>
              <a href="#link3"><?= pkks_escape($text['footer2']) ?></a>
              <a href="#link4"><?= pkks_escape($text['footer3']) ?></a>
              <a href="#link5"><?= pkks_escape($text['footer4']) ?></a>
            </nav>

            <div class="site-footer__contacts">
              <p class="site-footer__heading"><?= pkks_escape($text['footer4']) ?></p>
              <a href="tel:<?= pkks_phone_uri($org['phone']) ?>"><?= pkks_escape($org['phone']) ?></a>
              <a href="mailto:<?= pkks_escape($org['email']) ?>"><?= pkks_escape($org['email']) ?></a>
              <span><?= pkks_escape($org['office']) ?></span>
            </div>

            <div class="site-footer__bottom">
            <p><?= pkks_escape($text['copyright']) ?> <?= pkks_escape($org['company']) ?></p>
              <a class="site-footer__developer" href="https://kavweb.ru/" target="_blank" rel="noopener noreferrer">
                <span><?= pkks_escape($text['developer']) ?></span>
                <img class="abk" src="img/kavweb-on-dark.svg" title="Разработчик - KAVWEB" alt="KAVWEB" width="81" height="49">
              </a>
            </div>
          </div>
        </footer>
      </div>
    </div>
  </div>
  <?php if ($payment): ?>
  <!-- За пределами трансформируемого контейнера прокрутки. -->
  <dialog class="sbp" id="sbp" aria-labelledby="sbp-title" aria-describedby="sbp-help sbp-check">
    <button class="sbp__close" type="button" aria-label="Закрыть окно оплаты" autofocus>
      <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true">
        <path d="M5 5L19 19M19 5L5 19" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
      </svg>
    </button>
    <h2 id="sbp-title">Оплата через СБП</h2>
    <p class="sbp__status" role="status" data-unavailable="<?= $qrUnavailable ?>">Загружаем QR-код…</p>
    <div class="sbp__body" hidden>
      <p class="sbp__scan">Отсканируйте QR-код в приложении своего банка.</p>
      <img class="sbp__code" data-src="/<?= pkks_escape($payment['image']) ?>"
           data-sha256="<?= $payment['sha256'] ?>" alt="QR-код для оплаты через СБП">
      <div class="sbp__mobile">
        <button type="button" class="sbp__save">Сохранить QR-код</button>
        <p id="sbp-help">В приложении банка выберите оплату по QR-коду и загрузите сохранённое изображение из галереи.</p>
        <p class="sbp__hint" role="status">Можно также сделать снимок экрана.</p>
      </div>
      <p id="sbp-check">Перед оплатой проверьте получателя.</p>
    </div>
  </dialog>
  <?php endif; ?>
</body>

</html>
