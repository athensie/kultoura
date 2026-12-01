<?php
require_once __DIR__ . '/../../config/session_boot.php';
include '../../config/dbmain.php';
require_once __DIR__ . '/../../config/maintenance.php';
kt_maintenance_gate($conn);
include '../../config/analytics.php';
include '../../config/sitecontent.php';
require_once __DIR__ . '/../../config/page_widgets.php';
$pageWidget = kt_page_widget_get($conn, 'fiestas');
analytics_track($conn, 'fiestas');
$fiestasHeroPhoto = sitecontent_get_photo($conn, 'fiestas_hero');
if (!isset($_GET['ajax_calendar'])) {
    $_SESSION['history'][] = 'fiesta';
    $_SESSION['history'] = array_slice($_SESSION['history'], -30);
}
$isLoggedIn = isset($_SESSION['user_id']);
$userName   = htmlspecialchars($_SESSION['username'] ?? $_SESSION['user_name'] ?? '');
$fiestas = [];
if ($result = $conn->query("SELECT * FROM fiestas WHERE status = 'active' ORDER BY celebration_date ASC")) {
    $fiestas = $result->fetch_all(MYSQLI_ASSOC);
}
$favoritedFiestaIds = [];
if ($isLoggedIn) {
    $favUserId = (int) $_SESSION['user_id'];
    if ($favStmt = $conn->prepare("SELECT item_id FROM favorites WHERE user_id = ? AND item_type = 'fiesta'")) {
        $favStmt->bind_param('i', $favUserId);
        $favStmt->execute();
        $favRows = $favStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $favStmt->close();
        $favoritedFiestaIds = array_map(fn($r) => (string) $r['item_id'], $favRows);
    }
}
$calMonthParam = $_GET['cal_month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $calMonthParam)) {
    $calMonthParam = date('Y-m');
}
$calTimestamp   = strtotime($calMonthParam . '-01');
$calMonthLabel  = date('F Y', $calTimestamp);
$calFirstDow    = (int) date('w', $calTimestamp);
$calDaysInMonth = (int) date('t', $calTimestamp);
$today          = date('Y-m-d');
$currentMonth   = (int) date('n');
$prevMonth      = date('Y-m', strtotime('-1 month', $calTimestamp));
$nextMonth      = date('Y-m', strtotime('+1 month', $calTimestamp));
$calEventsByDay = [];
foreach ($fiestas as $item) {
    if (empty($item['celebration_date'])) continue;
    if (date('Y-m', strtotime($item['celebration_date'])) === $calMonthParam) {
        $dayNum = (int) date('j', strtotime($item['celebration_date']));
        $calEventsByDay[$dayNum][] = $item;
    }
}
$calEventMonths = [];
foreach ($fiestas as $item) {
    if (empty($item['celebration_date'])) continue;
    $calEventMonths[date('Y-m', strtotime($item['celebration_date']))] = true;
}
function renderCalendarHtml($calMonthLabel, $calFirstDow, $calDaysInMonth, $today, $calMonthParam, $prevMonth, $nextMonth, $calEventsByDay) {
    ob_start();
    ?>
    <div class="p-calendar-header" data-cal-month="<?= htmlspecialchars($calMonthParam) ?>">
        <button type="button" class="p-calendar-nav" onclick="loadCalendarMonth('<?= htmlspecialchars($prevMonth) ?>')" aria-label="Previous month">&#8249;</button>
        <button type="button" class="p-calendar-month" onclick="toggleMonthPicker()" aria-haspopup="true" aria-label="Pick a month"><?= htmlspecialchars($calMonthLabel) ?></button>
        <button type="button" class="p-calendar-nav" onclick="loadCalendarMonth('<?= htmlspecialchars($nextMonth) ?>')" aria-label="Next month">&#8250;</button>
    </div>
    <div class="p-calendar-grid">
        <?php foreach (['S','M','T','W','T','F','S'] as $wd): ?>
            <span class="p-calendar-weekday"><?= $wd ?></span>
        <?php endforeach; ?>
        <?php for ($i = 0; $i < $calFirstDow; $i++): ?>
            <span class="p-calendar-day p-calendar-blank"></span>
        <?php endfor; ?>
        <?php for ($d = 1; $d <= $calDaysInMonth; $d++):
            $cellDate  = sprintf('%s-%02d', $calMonthParam, $d);
            $hasEvent  = isset($calEventsByDay[$d]);
            $isToday   = ($cellDate === $today);
            $col       = ($calFirstDow + $d - 1) % 7;
            $classes   = 'p-calendar-day';
            if ($hasEvent) {
                $classes .= ' has-event';
                if ($col <= 1)      $classes .= ' tip-left';
                elseif ($col >= 5)  $classes .= ' tip-right';
            }
            if ($isToday)  $classes .= ' is-today';
        ?>
            <span class="<?= $classes ?>"<?= $hasEvent ? ' tabindex="0"' : '' ?>><?= $d ?><?php if ($hasEvent):
                $dayEvents = $calEventsByDay[$d]; ?><span class="p-cal-tip" role="tooltip"><span class="p-cal-tip-date"><?= htmlspecialchars(date('F j, Y', strtotime($cellDate))) ?></span><?php foreach (array_slice($dayEvents, 0, 3) as $ev):
                    $meta = implode(' · ', array_filter([trim((string) ($ev['type'] ?? '')), trim((string) ($ev['location'] ?? ''))])); ?><span class="p-cal-tip-item"><span class="p-cal-tip-name"><?= htmlspecialchars($ev['fiesta_name']) ?></span><?php if ($meta !== ''): ?><span class="p-cal-tip-meta"><?= htmlspecialchars($meta) ?></span><?php endif; ?></span><?php endforeach; ?><?php if (count($dayEvents) > 3): ?><span class="p-cal-tip-more">+<?= count($dayEvents) - 3 ?> more</span><?php endif; ?></span><?php endif; ?></span>
        <?php endfor; ?>
    </div>
    <div class="p-calendar-legend">
        <span class="p-calendar-dot"></span> Has a fiesta / event
    </div>
    <?php
    return ob_get_clean();
}
if (isset($_GET['ajax_calendar'])) {
    header('Content-Type: text/html; charset=UTF-8');
    echo renderCalendarHtml($calMonthLabel, $calFirstDow, $calDaysInMonth, $today, $calMonthParam, $prevMonth, $nextMonth, $calEventsByDay);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" type="image/png" href="/kultoura/assets/images/K.png?v=20261008">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiestas – KULTOURA</title>
    <link rel="stylesheet" href="../../assets/css/index.css">
    <link rel="stylesheet" href="../../assets/css/search.css?v=20261101-2">
    <link rel="stylesheet" href="../../assets/css/tourism.css">
    <link rel="stylesheet" href="../../assets/css/pagewidget.css">
    <link rel="stylesheet" href="../../assets/css/fiestas.css?v=20261201-months">
    <style>
        /* ── Calendar: clickable month label ── */
        #pCalendarWrap { position: relative; }
        button.p-calendar-month {
            background: none;
            border: 0;
            font: inherit;
            color: inherit;
            cursor: pointer;
            padding: 4px 10px;
            border-radius: 8px;
            transition: background .15s ease;
        }
        button.p-calendar-month::after {
            content: '▾';
            font-size: .7em;
            margin-left: 6px;
            opacity: .55;
        }
        button.p-calendar-month:hover,
        button.p-calendar-month:focus-visible {
            background: rgba(200, 169, 110, .22);
            outline: none;
        }
        /* ── Month picker (overlays the calendar) ── */
        .p-month-picker {
            position: absolute;
            inset: 0;
            z-index: 40;
            display: flex;
            flex-direction: column;
            gap: 12px;
            padding: 14px;
            background: var(--p-cal-bg, #fffdf7);
            border-radius: inherit;
            animation: pMpIn .18s ease;
        }
        @keyframes pMpIn {
            from { opacity: 0; transform: translateY(-6px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .p-mp-head { display: flex; align-items: center; justify-content: space-between; }
        .p-mp-year { font-weight: 700; font-size: 1.05rem; }
        .p-mp-nav {
            width: 30px; height: 30px;
            border-radius: 50%;
            border: 1px solid rgba(0, 0, 0, .14);
            background: transparent;
            color: inherit;
            font-size: 1.1rem;
            line-height: 1;
            cursor: pointer;
            transition: background .15s ease;
        }
        .p-mp-nav:hover { background: rgba(0, 0, 0, .07); }
        .p-mp-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            align-content: start;
            flex: 1;
        }
        .p-mp-month {
            position: relative;
            padding: 12px 0;
            border-radius: 10px;
            border: 1px solid rgba(0, 0, 0, .12);
            background: transparent;
            color: inherit;
            font: inherit;
            font-size: .85rem;
            cursor: pointer;
            transition: background .15s ease, color .15s ease, border-color .15s ease;
        }
        .p-mp-month:hover { background: #1f3a2a; border-color: #1f3a2a; color: #fdf6e3; }
        .p-mp-month.is-current { background: #C8A96E; border-color: #C8A96E; color: #1a1812; font-weight: 700; }
        .p-mp-month.has-event::after {
            content: '';
            position: absolute;
            top: 6px; right: 8px;
            width: 5px; height: 5px;
            border-radius: 50%;
            background: #C8A96E;
        }
        .p-mp-month.is-current.has-event::after { background: #1a1812; }
        .p-mp-month:hover.has-event::after { background: #C8A96E; }
        .p-mp-legend {
            margin: 0;
            font-size: .72rem;
            opacity: .7;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        /* ── Calendar: hover card on fiesta/event dates ── */
        .p-calendar-day.has-event {
            position: relative;
            cursor: pointer;
            transition: box-shadow .15s ease, filter .15s ease;
        }
        .p-calendar-day.has-event:hover,
        .p-calendar-day.has-event:focus-visible {
            z-index: 30;
            outline: none;
            filter: brightness(1.06);
            box-shadow: 0 0 0 2px #C8A96E, 0 4px 12px rgba(0, 0, 0, .18);
        }
        .p-cal-tip {
            position: absolute;
            bottom: calc(100% + 12px);
            left: 50%;
            transform: translate(-50%, 6px);
            display: block;
            min-width: 170px;
            max-width: 230px;
            padding: 10px 12px;
            border-radius: 12px;
            background: #1f3a2a;
            color: #fdf6e3;
            text-align: left;
            font-size: .75rem;
            font-weight: 400;
            line-height: 1.35;
            white-space: normal;
            box-shadow: 0 12px 28px rgba(0, 0, 0, .3);
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity .18s ease, transform .18s ease, visibility .18s;
            z-index: 50;
        }
        .p-cal-tip::after {
            content: '';
            position: absolute;
            top: 100%;
            left: 50%;
            margin-left: -6px;
            border: 6px solid transparent;
            border-top-color: #1f3a2a;
        }
        .p-calendar-day.has-event:hover .p-cal-tip,
        .p-calendar-day.has-event:focus-visible .p-cal-tip {
            opacity: 1;
            visibility: visible;
            transform: translate(-50%, 0);
        }
        /* Edge columns: anchor the card to the cell edge so it stays on screen */
        .p-calendar-day.tip-left .p-cal-tip { left: 0; transform: translate(0, 6px); }
        .p-calendar-day.tip-left .p-cal-tip::after { left: 14px; margin-left: 0; }
        .p-calendar-day.tip-left:hover .p-cal-tip,
        .p-calendar-day.tip-left:focus-visible .p-cal-tip { transform: translate(0, 0); }
        .p-calendar-day.tip-right .p-cal-tip { left: auto; right: 0; transform: translate(0, 6px); }
        .p-calendar-day.tip-right .p-cal-tip::after { left: auto; right: 14px; margin-left: 0; }
        .p-calendar-day.tip-right:hover .p-cal-tip,
        .p-calendar-day.tip-right:focus-visible .p-cal-tip { transform: translate(0, 0); }
        .p-cal-tip-date {
            display: block;
            margin-bottom: 6px;
            padding-bottom: 6px;
            border-bottom: 1px solid rgba(200, 169, 110, .35);
            color: #C8A96E;
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .p-cal-tip-item { display: block; }
        .p-cal-tip-item + .p-cal-tip-item { margin-top: 7px; }
        .p-cal-tip-name { display: block; font-size: .8rem; font-weight: 700; }
        .p-cal-tip-meta { display: block; margin-top: 1px; font-size: .7rem; opacity: .75; }
        .p-cal-tip-more { display: block; margin-top: 7px; font-size: .68rem; color: #C8A96E; }
    </style>
</head>
<body>
<header class="navbar navbar-solid">
    <?php if ($isLoggedIn): ?>
        <div class="user-greeting-left user-greeting-name"><span class="navbar-logo-icon navbar-logo-icon-salakot"><img src="../../assets/images/salakot.png?v=20261008" alt=""></span><span class="navbar-greeting-text">Mabuhay, <?php echo $userName; ?></span></div>
    <?php else: ?>
<div class="user-greeting-left navbar-brand-logo"><img src="../../assets/images/kultoura.png" alt="KulToura"></div>
    <?php endif; ?>
    <nav class="nav-links">
        <a href="/kultoura/index.php" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l9-7 9 7"/><path d="M5 10v9a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1v-9"/></svg></span><span>HOME</span></a>
        <div class="dropdown">
            <a href="../tourism.php" class="nav-item nav-active"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18L9 7l4 6"/><path d="M11 18l6-10 4 10"/></svg></span><span>EXPLORE MALVAR ▾</span></a>
            <div class="mega-menu">
                <div class="mega-column">
                    <h4>Local Products</h4>
                    <a href="products.php">Products</a>
                </div>
                <div class="mega-column">
                    <h4>Local Destinations</h4>
                    <a href="nature.php">Nature</a>
                    <a href="industry.php">Industry Zone</a>
                    <a href="resort.php">Resort</a>
                    <a href="churches.php">Churches</a>
                </div>
                <div class="mega-column">
                    <h4>Culture &amp; Services</h4>
                    <a href="fiestas.php">Fiestas</a>
                    <a href="people.php">People of Malvar</a>
                    <a href="services.php">Other Services</a>
                </div>
            </div>
        </div>
        <a href="restaurants.php" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3v6a2 2 0 0 0 2 2v10"/><path d="M5 3v6M9 3v6"/><path d="M17 3c-1.5 0-3 1.5-3 4v4c0 1 1 2 2 2v8"/></svg></span><span>RESTAURANTS</span></a>
        <a href="accommodation.php" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4v16"/><path d="M22 12v8"/><path d="M2 12h20"/><path d="M2 8h6a2 2 0 0 1 2 2v2"/><path d="M22 8h-6a2 2 0 0 0-2 2v2"/></svg></span><span>ACCOMMODATION</span></a>
        <a href="banks.php" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M4 10v11"/><path d="M20 10v11"/><path d="M2 10h20L12 4z"/><path d="M8 14v4M12 14v4M16 14v4"/></svg></span><span>BANKS</span></a>
        <div class="dropdown">
            <a href="#" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="5" cy="12" r="1.4" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.4" fill="currentColor" stroke="none"/><circle cx="19" cy="12" r="1.4" fill="currentColor" stroke="none"/></svg></span><span>MORE ▾</span></a>
            <div class="mega-menu mega-menu-simple">
                <div class="mega-column">
                    <a href="../foryou.php">For You</a>
                    <a href="../traveldiary.php">Travel Diary</a>
                    <?php if ($isLoggedIn): ?><a href="../profile.php">My Profile</a><?php endif; ?>
                    <a href="../favorites.php">Favorites</a>
                    <a href="../mostpopular.php">Most Popular</a>
                    <a href="../about.php">About</a>
                </div>
            </div>
        </div>
            <?php if (in_array(strtolower((string) ($_SESSION['role'] ?? '')), ['admin', 'super admin'], true)): ?><a href="../../admin/admindashboard.php" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg></span><span>ADMIN</span></a><?php endif; ?>
            <?php if ($isLoggedIn): ?><a href="../../auth/logout.php" class="nav-item nav-signout-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg></span><span>SIGN OUT</span></a><?php else: ?><a href="../../auth/login.php" class="nav-item nav-signin-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M15 21h4a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2h-4"/><path d="M8 7l-5 5 5 5"/><path d="M3 12h12"/></svg></span><span>SIGN IN</span></a><?php endif; ?>
    </nav>
        <div class="navbar-search" data-api="../search_api.php" data-results="../search.php">
        <button type="button" class="navbar-search-toggle" aria-label="Search" aria-expanded="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        </button>
        <form class="navbar-search-form" action="../search.php" method="GET">
            <input type="search" name="q" class="navbar-search-input" placeholder="Search KulToura…" autocomplete="off">
        </form>
        <div class="navbar-search-dropdown"></div>
    </div>
<button type="button" class="navbar-hamburger" aria-label="Toggle menu" aria-expanded="false">
        <span></span><span></span><span></span>
    </button>
</header>
<?php if (!$pageWidget): ?>
<section class="t-hero<?php echo $fiestasHeroPhoto ? ' t-hero-has-photo' : ''; ?>">
    <?php if ($fiestasHeroPhoto): ?>
        <img class="t-hero-photo" src="<?php echo htmlspecialchars($fiestasHeroPhoto); ?>" alt="">
        <div class="t-hero-scrim"></div>
    <?php else: ?>
        <div class="t-hero-orb t-orb-1"></div>
        <div class="t-hero-orb t-orb-2"></div>
    <?php endif; ?>
    <div class="t-hero-inner">
        <p class="t-eyebrow">CULTURE · MALVAR, BATANGAS</p>
        <h1 class="t-page-title">Fiestas</h1>
        <p class="t-page-sub">
            Barangay fiestas, patron saint celebrations, and the vibrant street culture of Malvar.
        </p>
    </div>
</section>
<?php endif; ?>
<?php kt_page_widget_render_from($pageWidget, 'fiestas'); ?>
<main class="t-main">
    <div class="p-page-layout">
        <aside class="p-calendar-col">
            <div class="p-calendar-wrap" id="pCalendarWrap">
                <?= renderCalendarHtml($calMonthLabel, $calFirstDow, $calDaysInMonth, $today, $calMonthParam, $prevMonth, $nextMonth, $calEventsByDay) ?>
            </div>
        </aside>
        <div class="p-content-col">
            <section class="p-search-row">
                <form class="p-search-bar" action="fiestas.php" method="get" onsubmit="return false;">
                    <input type="text" name="q" id="pSearchInput" placeholder="Search fiestas, barangays, dates…">
                    <select name="category" class="p-category-select" id="pCategorySelect">
                        <option value="">All Categories</option>
                        <option value="Fiesta">Fiesta</option>
                        <option value="Event">Event</option>
                    </select>
                </form>
            </section>
            <?php if (!empty($fiestas)): ?>
            <section class="p-month-filter">
                <p class="p-month-filter-label">When to visit</p>
                <div class="p-month-pills" id="pMonthPills">
                    <?php foreach (range(1, 12) as $m): ?>
                        <button type="button" class="p-month-pill<?= $m === $currentMonth ? ' is-active' : '' ?>" data-month="<?= $m ?>" aria-pressed="<?= $m === $currentMonth ? 'true' : 'false' ?>"><?= date('F', mktime(0, 0, 0, $m, 1)) ?></button>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="p-month-clear" id="pMonthClear" hidden>Clear All Filters</button>
            </section>
            <?php endif; ?>
            <section class="t-category" id="fiestas">
                <div class="t-category-header">
                    <div>
                        <p class="t-cat-label">Culture</p>
                        <h2 class="t-cat-title">Fiestas</h2>
                        <p class="t-cat-desc">Celebrations that bring Malvar's barangays together, throughout the year.</p>
                    </div>
                </div>
                <?php if (empty($fiestas)): ?>
                <div class="p-empty-state">
                    <h3>No fiestas added yet</h3>
                    <p>Once the admin adds listings, they'll show up here as cards.</p>
                </div>
                <?php else: ?>
                <div class="p-empty-state" id="pMonthEmptyState" hidden>
                    <h3>No fiestas in the selected month(s)</h3>
                    <p>Try a different month, or clear the filter to see all fiestas.</p>
                </div>
                <div class="p-card-grid" id="pFiestaGrid">
                    <?php foreach ($fiestas as $item):
                        $fid   = (int) $item['fiesta_id'];
                        $isFav = in_array((string) $fid, $favoritedFiestaIds, true);
                        $fMonth = !empty($item['celebration_date']) ? (int) date('n', strtotime($item['celebration_date'])) : '';
                        $fDate = !empty($item['celebration_date']) ? date('Y-m-d', strtotime($item['celebration_date'])) : '';
                    ?>
                    <?php
                        $searchBlob = mb_strtolower(trim(($item['fiesta_name'] ?? '') . ' ' . ($item['location'] ?? '') . ' ' . ($item['description'] ?? '')));
                    ?>
                    <article class="p-card" data-id="<?= $fid ?>" data-month="<?= $fMonth ?>" data-date="<?= htmlspecialchars($fDate) ?>" data-category="<?= htmlspecialchars($item['type'] ?? '') ?>" data-search="<?= htmlspecialchars($searchBlob) ?>" onclick="openViewDetails(<?= $fid ?>)">
                        <div class="p-card-media">
                            <?php if (!empty($item['image'])): ?>
                                <img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['fiesta_name']) ?>" class="p-card-img">
                            <?php endif; ?>
                            <button class="p-fav-btn<?= $isFav ? ' is-favorited' : '' ?>" type="button"
                                    data-fiesta-id="<?= $fid ?>"
                                    onclick="event.stopPropagation(); toggleFavoriteRequest(<?= $fid ?>)"
                                    aria-label="Save to favorites"><?= $isFav ? '&#9829;' : '&#9825;' ?></button>
                            <?php if (!empty($item['type'])): ?><span class="p-tag-pill"><?= htmlspecialchars($item['type']) ?></span><?php endif; ?>
                        </div>
                        <div class="p-card-body">
                            <?php if (!empty($item['celebration_date'])): ?><p class="p-card-category"><?= htmlspecialchars(date('F j, Y', strtotime($item['celebration_date']))) ?></p><?php endif; ?>
                            <h3 class="p-card-title"><?= htmlspecialchars($item['fiesta_name']) ?></h3>
                            <p class="p-card-location"><span aria-hidden="true">📍</span> <?= htmlspecialchars(trim((string) ($item['location'] ?? '')) ?: 'Location not provided yet') ?></p>
                            <p class="p-card-desc"><?= htmlspecialchars($item['summary'] ?: mb_strimwidth((string) ($item['description'] ?? ''), 0, 160, '…')) ?></p>
                            <div class="p-card-actions">
                                <button type="button" class="p-btn p-btn-primary" onclick="event.stopPropagation(); openViewDetails(<?= $fid ?>)">View Details</button>
                                <button type="button" class="p-btn p-btn-outline" onclick="event.stopPropagation(); openNavigate(<?= $fid ?>)">Navigate</button>
                            </div>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>
<div class="p-modal-overlay" id="pViewModal" onclick="if(event.target===this) closePModal('pViewModal')">
    <div class="p-modal-card">
        <button class="p-modal-close" onclick="closePModal('pViewModal')" aria-label="Close">&times;</button>
        <div class="p-modal-media" id="pvMedia">
            <button type="button" class="p-modal-fav-icon" id="pvFavIcon" onclick="toggleFavoriteFromModal()" aria-label="Save to favorites">&#9825;</button>
        </div>
        <p class="p-modal-eyebrow" id="pvType">Fiesta</p>
        <h3 class="p-modal-title" id="pvName">—</h3>
        <p class="p-modal-desc" id="pvDesc">—</p>
        <div class="p-modal-facts" id="pvFacts"></div>
        <div class="p-modal-actions">
            <button type="button" class="p-btn p-btn-primary" id="pvFavBtn" onclick="toggleFavoriteFromModal()">
                <span id="pvFavLabel">&#9825; Add to Favorites</span>
            </button>
            <button type="button" class="p-btn p-btn-outline" onclick="openNavigateFromView()">Navigate</button>
        </div>
    </div>
</div>
<div class="p-modal-overlay" id="pNavModal" onclick="if(event.target===this) closePModal('pNavModal')">
    <div class="p-modal-card p-modal-card-wide">
        <button class="p-modal-close" onclick="closePModal('pNavModal')" aria-label="Close">&times;</button>
        <p class="p-modal-eyebrow">Navigate to</p>
        <h3 class="p-modal-title" id="pnName">—</h3>
        <p class="p-nav-distance" id="pnDistance">Getting your location…</p>
        <iframe class="p-map-frame" id="pnFrame" src="" loading="lazy" allowfullscreen></iframe>
        <div class="p-modal-actions">
            <a href="#" target="_blank" rel="noopener" id="pnDirectLink" class="p-btn p-btn-primary" style="display:none;">Open Directions in Google Maps</a>
        </div>
    </div>
</div>
<div class="p-toast" id="pToast"></div>
<footer class="t-footer">
    <p>© KULTOURA · Malvar, Batangas ·
</footer>
<script src="../../assets/js/navbar.js?v=20261124-engaged"></script>
<script src="../../assets/js/navbar-search.js?v=20261101-2"></script>
<script>
// Data for every fiesta currently on the page (mirrors the eventsData
// pattern used in admineventandfiesta.php) so modals don't need extra
// round trips to the server.
const fiestasData  = <?php echo json_encode($fiestas); ?>;
const isLoggedIn    = <?php echo json_encode($isLoggedIn); ?>;
const favoritedIds  = new Set(<?php echo json_encode($favoritedFiestaIds); ?>);
const calEventMonths = new Set(<?php echo json_encode(array_keys($calEventMonths)); ?>);
function findFiesta(id) {
    return fiestasData.find(f => String(f.fiesta_id) === String(id));
}
function openPModal(id) { document.getElementById(id).classList.add('open'); }
function closePModal(id) { document.getElementById(id).classList.remove('open'); }
// ── Filtering — search box, category select, and month pills all combine
// (AND logic) over the cards already rendered, client-side, no page reload ──
(function () {
    const pillBar = document.getElementById('pMonthPills');
    const clearBtn = document.getElementById('pMonthClear');
    const grid = document.getElementById('pFiestaGrid');
    const emptyState = document.getElementById('pMonthEmptyState');
    const searchInput = document.getElementById('pSearchInput');
    const categorySelect = document.getElementById('pCategorySelect');
    if (!grid) return;
    const currentMonth = <?= json_encode((string) $currentMonth) ?>;
    const todayIso = <?= json_encode($today) ?>;
    const allCards = Array.from(grid.querySelectorAll('.p-card'));
    let focusMonth = currentMonth;
    let selectedMonth = currentMonth;
    function applyFilter() {
        const query = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const category = categorySelect ? categorySelect.value : '';
        if (clearBtn) clearBtn.hidden = selectedMonth === currentMonth && !query && !category;
        const cards = allCards.map((card) => {
            const matchesCategory = !category || card.dataset.category === category;
            const matchesSearch = !query || (card.dataset.search || '').includes(query);
            return { card, show: matchesCategory && matchesSearch };
        });
        // Fiestas repeat every year, so "upcoming this month" compares month and day only.
        // Other events happen once: one dated before today is a past event, never "upcoming".
        const isRecurring = (card) => (card.dataset.category || '').toLowerCase() === 'fiesta';
        const isPastEvent = (card) => !isRecurring(card) && !!card.dataset.date && card.dataset.date < todayIso;
        const isFocusCard = (card) => focusMonth !== null && card.dataset.month === focusMonth && !isPastEvent(card) &&
            (focusMonth !== currentMonth || !card.dataset.date || card.dataset.date.slice(5) >= todayIso.slice(5));
        const group = (card) => (isFocusCard(card) ? 0 : (isPastEvent(card) ? 2 : 1));
        cards.sort((a, b) => {
            const groupDifference = group(a.card) - group(b.card);
            if (groupDifference) return groupDifference;
            const dateA = a.card.dataset.date || '9999-12-31';
            const dateB = b.card.dataset.date || '9999-12-31';
            // past events: most recent first; everything else: in calendar order
            return group(a.card) === 2 ? dateB.localeCompare(dateA) : dateA.localeCompare(dateB);
        });
        const focused = cards.filter(({ card, show }) => show && group(card) === 0);
        const remaining = cards.filter(({ card, show }) => show && group(card) === 1);
        const past = cards.filter(({ card, show }) => show && group(card) === 2);
        const visibleCount = focused.length + remaining.length + past.length;
        const children = [];
        const addHeading = (text) => {
            const heading = document.createElement('h3');
            heading.className = 'p-fiesta-group-heading';
            heading.textContent = text;
            children.push(heading);
        };
        // Same layout for every month: "Upcoming in <Month>" (or a note when it has none), then the rest.
        if (focusMonth !== null && visibleCount) {
            const monthName = new Date(2000, Number(focusMonth) - 1, 1).toLocaleString('en-US', { month: 'long' });
            addHeading('Upcoming in ' + monthName);
            if (!focused.length) {
                const note = document.createElement('p');
                note.className = 'p-fiesta-group-empty';
                note.textContent = (focusMonth === currentMonth ? 'No more fiestas or events this ' : 'No fiestas or events in ') + monthName + '.';
                children.push(note);
            }
        }
        children.push(...focused.map(({ card }) => card));
        if (remaining.length && focusMonth !== null) {
            addHeading('Other fiestas and events');
        }
        children.push(...remaining.map(({ card }) => card));
        if (past.length) addHeading('Past events');
        children.push(...past.map(({ card }) => card));
        grid.replaceChildren(...children);
        allCards.forEach((card) => {
            card.style.display = '';
        });
        if (pillBar) pillBar.querySelectorAll('.p-month-pill').forEach((pill) => {
            const selected = selectedMonth === pill.dataset.month;
            pill.classList.toggle('is-active', selected);
            pill.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });
        if (emptyState) emptyState.hidden = visibleCount !== 0;
    }
    if (pillBar) {
        pillBar.addEventListener('click', (e) => {
            const pill = e.target.closest('.p-month-pill');
            if (!pill) return;
            const month = pill.dataset.month;
            if (selectedMonth === month) {
                selectedMonth = null;
                focusMonth = currentMonth;
            } else {
                selectedMonth = month;
                focusMonth = month;
            }
            applyFilter();
        });
    }
    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            selectedMonth = currentMonth;
            focusMonth = currentMonth;
            if (searchInput) searchInput.value = '';
            if (categorySelect) categorySelect.value = '';
            applyFilter();
        });
    }
    if (searchInput) searchInput.addEventListener('input', applyFilter);
    if (categorySelect) categorySelect.addEventListener('change', applyFilter);
    applyFilter();
})();
// ── Calendar month navigation (no page reload) ──
async function loadCalendarMonth(month) {
    const wrap = document.getElementById('pCalendarWrap');
    try {
        const res = await fetch('fiestas.php?ajax_calendar=1&cal_month=' + encodeURIComponent(month));
        const html = await res.text();
        wrap.innerHTML = html;
        history.replaceState(null, '', '?cal_month=' + encodeURIComponent(month));
    } catch (err) {
        console.error('Calendar load failed:', err);
    }
}
// ── Month picker — click the month name to jump to any month/year ──
const MP_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
function buildMonthPicker(year, curMonth) {
    let html = '<div class="p-mp-head">' +
        '<button type="button" class="p-mp-nav" data-year="' + (year - 1) + '" aria-label="Previous year">&#8249;</button>' +
        '<span class="p-mp-year">' + year + '</span>' +
        '<button type="button" class="p-mp-nav" data-year="' + (year + 1) + '" aria-label="Next year">&#8250;</button>' +
        '</div><div class="p-mp-grid">';
    MP_MONTHS.forEach(function (name, i) {
        const key = year + '-' + String(i + 1).padStart(2, '0');
        let cls = 'p-mp-month';
        if (calEventMonths.has(key)) cls += ' has-event';
        if (key === curMonth) cls += ' is-current';
        html += '<button type="button" class="' + cls + '" data-month="' + key + '">' + name + '</button>';
    });
    html += '</div><p class="p-mp-legend"><span class="p-calendar-dot"></span> Has a fiesta / event</p>';
    return html;
}
function closeMonthPicker() {
    const picker = document.querySelector('#pCalendarWrap .p-month-picker');
    if (picker) picker.remove();
}
function toggleMonthPicker() {
    const wrap = document.getElementById('pCalendarWrap');
    if (wrap.querySelector('.p-month-picker')) { closeMonthPicker(); return; }
    const header = wrap.querySelector('.p-calendar-header');
    const cur = header ? header.dataset.calMonth : '';
    const year = parseInt(cur.slice(0, 4), 10) || new Date().getFullYear();
    const picker = document.createElement('div');
    picker.className = 'p-month-picker';
    picker.innerHTML = buildMonthPicker(year, cur);
    picker.addEventListener('click', function (e) {
        e.stopPropagation();
        const nav = e.target.closest('.p-mp-nav');
        if (nav) { picker.innerHTML = buildMonthPicker(parseInt(nav.dataset.year, 10), cur); return; }
        const m = e.target.closest('.p-mp-month');
        if (m) loadCalendarMonth(m.dataset.month);
    });
    wrap.appendChild(picker);
}
// Click anywhere else (or press Esc) to close the picker.
document.addEventListener('click', function (e) {
    if (!e.target.closest('.p-calendar-month')) closeMonthPicker();
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeMonthPicker();
});
// ── Favorites ──
function isFavorited(id) { return favoritedIds.has(String(id)); }
function updateFavButtonState(btn, fav) {
    btn.classList.toggle('is-favorited', fav);
    btn.innerHTML = fav ? '&#9829;' : '&#9825;';
}
function refreshFavButtons(id) {
    document.querySelectorAll('[data-fiesta-id="' + id + '"]').forEach(btn => {
        updateFavButtonState(btn, isFavorited(id));
    });
    if (document.getElementById('pViewModal').dataset.fiestaId === String(id)) {
        const label = document.getElementById('pvFavLabel');
        if (label) label.textContent = isFavorited(id) ? '♥ Saved to Favorites' : '♡ Add to Favorites';
    }
}
async function toggleFavoriteRequest(fiestaId) {
    try {
        const res = await fetch('../favorites.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'toggle', item_type: 'fiesta', item_id: fiestaId })
        });
        const data = await res.json();
        if (data.needsLogin) {
            showPToast(data.message || 'Please sign in to save favorites.');
            return;
        }
        if (data.success) {
            if (data.favorited) favoritedIds.add(String(fiestaId));
            else favoritedIds.delete(String(fiestaId));
            refreshFavButtons(fiestaId);
            showPToast(data.favorited ? 'Added to favorites' : 'Removed from favorites');
        }
    } catch (err) {
        console.error('Favorite toggle failed:', err);
        showPToast('Something went wrong. Please try again.');
    }
}
function toggleFavoriteFromModal() {
    const id = document.getElementById('pViewModal').dataset.fiestaId;
    if (id) toggleFavoriteRequest(id);
}
// ── Per-item view tracking (fire-and-forget) ──
function ktTrackItemView(type, id) {
    if (!id) return;
    const body = new URLSearchParams({ item_type: type, item_id: id }).toString();
    const blob = new Blob([body], { type: 'application/x-www-form-urlencoded' });
    if (navigator.sendBeacon) {
        navigator.sendBeacon('../track_item_view.php', blob);
    } else {
        fetch('../track_item_view.php', { method: 'POST', body, headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, keepalive: true }).catch(() => {});
    }
}
// ── View Details ──
function openViewDetails(id) {
    const f = findFiesta(id);
    if (!f) return;
    ktTrackItemView('fiesta', id);
    const media = document.getElementById('pvMedia');
    media.style.backgroundImage = f.image ? `url('${f.image}')` : '';
    document.getElementById('pvType').textContent = f.type || 'Fiesta';
    document.getElementById('pvName').textContent = f.fiesta_name;
    document.getElementById('pvDesc').textContent = f.description || 'No description available yet.';
    const dateLabel = f.celebration_date
        ? new Date(f.celebration_date + 'T00:00:00').toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })
        : '';
    let facts = '';
    if (dateLabel) facts += `<div><p class="p-fact-label">Date</p><p class="p-fact-value">${dateLabel}</p></div>`;
    if (f.location) facts += `<div><p class="p-fact-label">Location</p><p class="p-fact-value">${f.location}</p></div>`;
    document.getElementById('pvFacts').innerHTML = facts;
    const fav = isFavorited(f.fiesta_id);
    const favIcon = document.getElementById('pvFavIcon');
    favIcon.dataset.fiestaId = f.fiesta_id;
    updateFavButtonState(favIcon, fav);
    document.getElementById('pvFavLabel').textContent = fav ? '♥ Saved to Favorites' : '♡ Add to Favorites';
    document.getElementById('pViewModal').dataset.fiestaId = f.fiesta_id;
    ktReviewsOpen('fiesta', f.fiesta_id);
    openPModal('pViewModal');
}
function openNavigateFromView() {
    const id = document.getElementById('pViewModal').dataset.fiestaId;
    closePModal('pViewModal');
    setTimeout(() => openNavigate(id), 200);
}
// ── Navigate (Google Maps embed) ──
function haversineDistanceKm(lat1, lon1, lat2, lon2) {
    const R = 6371;
    const dLat = (lat2 - lat1) * Math.PI / 180;
    const dLon = (lon2 - lon1) * Math.PI / 180;
    const a = Math.sin(dLat / 2) ** 2 +
              Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLon / 2) ** 2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}
function openNavigate(id) {
    const f = findFiesta(id);
    if (!f) return;
    document.getElementById('pnName').textContent = f.fiesta_name;
    const distEl = document.getElementById('pnDistance');
    const frame = document.getElementById('pnFrame');
    const directLink = document.getElementById('pnDirectLink');
    const hasCoords = f.latitude !== null && f.latitude !== '' && f.longitude !== null && f.longitude !== '';
    openPModal('pNavModal');
    if (!hasCoords) {
        distEl.textContent = 'This location has no map pin yet — the admin needs to set it when adding/editing the event.';
        frame.src = '';
        directLink.style.display = 'none';
        return;
    }
    const destLat = parseFloat(f.latitude);
    const destLng = parseFloat(f.longitude);
    frame.src = 'https://www.google.com/maps?q=' + destLat + ',' + destLng + '&z=15&output=embed';
    directLink.href = 'https://www.google.com/maps/dir/?api=1&destination=' + destLat + ',' + destLng;
    directLink.style.display = 'inline-block';
    distEl.textContent = 'Locating you…';
    if (!navigator.geolocation) {
        distEl.textContent = "Your browser doesn't support location — showing the event location only.";
        return;
    }
    navigator.geolocation.getCurrentPosition(function (pos) {
        const userLat = pos.coords.latitude;
        const userLng = pos.coords.longitude;
        const distanceKm = haversineDistanceKm(userLat, userLng, destLat, destLng);
        distEl.textContent = distanceKm.toFixed(1) + ' km away from your current location';
        frame.src = 'https://www.google.com/maps?saddr=' + userLat + ',' + userLng + '&daddr=' + destLat + ',' + destLng + '&output=embed';
        directLink.href = 'https://www.google.com/maps/dir/?api=1&origin=' + userLat + ',' + userLng + '&destination=' + destLat + ',' + destLng;
    }, function (err) {
        distEl.textContent = "Couldn't get your location (" + (err.message || 'permission denied') + ') — showing the event location only.';
    }, { enableHighAccuracy: true, timeout: 8000 });
}
// ── Toast ──
let _pToastTimer;
function showPToast(msg) {
    const t = document.getElementById('pToast');
    if (!t) return;
    t.textContent = msg;
    t.classList.add('show');
    clearTimeout(_pToastTimer);
    _pToastTimer = setTimeout(() => t.classList.remove('show'), 3200);
}
</script>
<script>document.body.dataset.loggedIn = '<?php echo isset($_SESSION['user_id']) ? '1' : '0'; ?>';</script><script src="../../assets/js/reviews.js?v=20261121-2"></script>
<script src="../../assets/js/open-popular-item.js?v=20261104-1"></script>
</body>
</html>
