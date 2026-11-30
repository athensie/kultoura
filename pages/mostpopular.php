<?php
require_once __DIR__ . '/../config/session_boot.php';
include '../config/dbmain.php';
require_once __DIR__ . '/../config/maintenance.php';
kt_maintenance_gate($conn);
include '../config/analytics.php';
include '../config/sitecontent.php';
require_once '../config/reviews.php';
kt_reviews_ensure_schema($conn);
analytics_track($conn, 'mostpopular');
$mostpopularHeroPhoto = sitecontent_get_photo($conn, 'mostpopular_hero');
$isLoggedIn = isset($_SESSION['user_id']);
$viewerIsAdmin = $isLoggedIn && in_array(strtolower((string) ($_SESSION['role'] ?? '')), ['admin', 'super admin'], true);
$userName   = htmlspecialchars($_SESSION['username'] ?? $_SESSION['user_name'] ?? '');
$popularRows = analytics_most_popular_items($conn, 24);
$idsByType = [];
foreach ($popularRows as $r) {
    $idsByType[$r['type']][] = (int) $r['id'];
}
$typeMap = [
    'product'     => ['table' => 'products',    'idCol' => 'product_id',     'nameCol' => 'product_name'],
    'restaurant'  => ['table' => 'restaurants',  'idCol' => 'restaurant_id',  'nameCol' => 'restaurant_name'],
    'nature'        => ['table' => 'destination', 'idCol' => 'destination_id', 'nameCol' => 'destination_name'],
    'resort'        => ['table' => 'destination', 'idCol' => 'destination_id', 'nameCol' => 'destination_name'],
    'industry'      => ['table' => 'destination', 'idCol' => 'destination_id', 'nameCol' => 'destination_name'],
    'accommodation' => ['table' => 'destination', 'idCol' => 'destination_id', 'nameCol' => 'destination_name'],
    'bank'          => ['table' => 'destination', 'idCol' => 'destination_id', 'nameCol' => 'destination_name'],
    'service'       => ['table' => 'destination', 'idCol' => 'destination_id', 'nameCol' => 'destination_name'],
    'church'        => ['table' => 'destination', 'idCol' => 'destination_id', 'nameCol' => 'destination_name'],
    'fiesta'      => ['table' => 'fiestas',      'idCol' => 'fiesta_id',      'nameCol' => 'fiesta_name'],
    'person'      => ['table' => 'people',       'idCol' => 'person_id',      'nameCol' => 'fullname'],
];
$typeLabels = [
    'product'     => 'Product',
    'restaurant'  => 'Restaurant',
    'nature' => 'Nature', 'resort' => 'Resort', 'industry' => 'Industry',
    'accommodation' => 'Accommodation', 'bank' => 'Bank', 'service' => 'Service', 'church' => 'Church',
    'fiesta'      => 'Fiesta',
    'person'      => 'People of Malvar',
];
$typeLabelsPlural = [
    'product'     => 'Products',
    'restaurant'  => 'Restaurants',
    'nature' => 'Nature', 'resort' => 'Resorts', 'industry' => 'Industry',
    'accommodation' => 'Accommodation', 'bank' => 'Banks', 'service' => 'Services', 'church' => 'Churches',
    'fiesta'      => 'Fiestas',
    'person'      => 'People',
];
$imageSubfolder = [
    'product'     => 'products',
    'restaurant'  => 'food',
    'nature' => 'destinations', 'resort' => 'destinations', 'industry' => 'destinations',
    'accommodation' => 'destinations', 'bank' => 'destinations', 'service' => 'destinations', 'church' => 'destinations',
    'fiesta'      => 'fiestas',
    'person'      => 'people',
];
$itemDetails = [];
foreach ($idsByType as $type => $ids) {
    if (!isset($typeMap[$type]) || empty($ids)) {
        continue;
    }
    $map = $typeMap[$type];
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT * FROM {$map['table']} WHERE {$map['idCol']} IN ($placeholders)";
    $stmt = $conn->prepare($sql);
    $types = str_repeat('i', count($ids));
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as $row) {
        $itemDetails[$type][(int) $row[$map['idCol']]] = $row;
    }
}
$destinationPageByCategory = [
    'nature'        => 'nature.php',
    'resort'        => 'resort.php',
    'industry'      => 'industry.php',
    'accommodation' => 'accommodation.php',
    'bank'          => 'banks.php',
    'service'       => 'services.php',
    'church'        => 'churches.php',
];
$popularItems = [];
// Competition ranking: equal score AND equal comment sentiment share a rank (1, 2, 2, 4).
$rank = 0;
$position = 0;
$previousRankKey = null;
foreach ($popularRows as $r) {
    $type = $r['type'];
    $id   = (int) $r['id'];
    if (!isset($typeMap[$type]) || !isset($itemDetails[$type][$id])) {
        continue;
    }
    $position++;
    $rankKey = (string) ($r['rank_key'] ?? $position);
    if ($rankKey !== $previousRankKey) $rank = $position;
    $previousRankKey = $rankKey;
    $map  = $typeMap[$type];
    $item = $itemDetails[$type][$id];
    $viewPage = match ($type) {
        'product'     => 'products.php',
        'restaurant'  => 'restaurants.php',
        'fiesta'      => 'fiestas.php',
        'person'      => 'people.php',
        'nature', 'resort', 'industry', 'accommodation', 'bank', 'service', 'church' => $destinationPageByCategory[$type] ?? 'tourism.php',
        default       => 'tourism.php',
    };
    $personSlug = strtolower(trim((string) ($item['fullname'] ?? '')));
    $personSlug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $personSlug), '-') . '-' . $id;
    $viewUrl = 'tourism/' . $viewPage . ($type === 'person'
        ? '?person=' . rawurlencode($personSlug)
        : '?open_item=' . $id);
    $rawImage = $item['image'] ?? '';
    $imageSrc = '';
    if ($rawImage !== '') {
        $imageSrc = '../assets/uploads/' . ($imageSubfolder[$type] ?? $type) . '/' . basename($rawImage);
    }
    $popularItems[] = [
        'rank'      => $rank,
        'rank_key'  => $rankKey,
        'rank_score' => (float) ($r['rank_score'] ?? 0),
        'comment_count' => (int) ($r['comment_count'] ?? 0),
        'type'      => $type,
        'typeLabel' => $typeLabels[$type],
        'id'        => $id,
        'name'      => $item[$map['nameCol']],
        'desc'      => $item['description'] ?? '',
        'summary'   => $item['summary'] ?: mb_strimwidth((string) ($item['description'] ?? ''), 0, 160, '…'),
        'image'     => $imageSrc,
        'views'     => (int) $r['views'],
        'views_30d' => (int) ($r['views_30d'] ?? 0),
        'review_count' => (int) ($r['review_count'] ?? 0),
        'average_rating' => (float) ($r['average_rating'] ?? 0),
        'sentiment' => (float) ($r['sentiment'] ?? 0),
        'engagement_score' => (float) ($r['engagement_score'] ?? 0),
        'engagement_counts' => (array) ($r['engagement_counts'] ?? []),
        'engagement_week_counts' => (array) ($r['engagement_week_counts'] ?? []),
        'viewPage'  => 'tourism/' . $viewPage,
        'viewUrl'   => $viewUrl,
    ];
}
$typeCounts = [];
foreach ($popularItems as $p) {
    $typeCounts[$p['type']] = ($typeCounts[$p['type']] ?? 0) + 1;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" type="image/png" href="/kultoura/assets/images/K.png?v=20261008">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Most Popular – KULTOURA</title>
    <link rel="stylesheet" href="../assets/css/index.css">
    <link rel="stylesheet" href="../assets/css/search.css?v=20261101-2">
    <link rel="stylesheet" href="../assets/css/tourism.css">
    <link rel="stylesheet" href="../assets/css/mostpopular.css?v=20261130-engagement">
</head>
<body>
<header class="navbar navbar-solid">
    <?php if ($isLoggedIn): ?>
        <div class="user-greeting-left user-greeting-name"><span class="navbar-logo-icon navbar-logo-icon-salakot"><img src="../assets/images/salakot.png?v=20261008" alt=""></span><span class="navbar-greeting-text">Mabuhay, <?php echo $userName; ?></span></div>
    <?php else: ?>
<div class="user-greeting-left navbar-brand-logo"><img src="../assets/images/kultoura.png" alt="KulToura"></div>
    <?php endif; ?>
    <nav class="nav-links">
        <a href="/kultoura/index.php" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l9-7 9 7"/><path d="M5 10v9a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1v-9"/></svg></span><span>HOME</span></a>
        <div class="dropdown">
            <a href="tourism.php" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18L9 7l4 6"/><path d="M11 18l6-10 4 10"/></svg></span><span>EXPLORE MALVAR ▾</span></a>
            <div class="mega-menu">
                <div class="mega-column">
                    <h4>Local Products</h4>
                    <a href="tourism/products.php">Products</a>
                </div>
                <div class="mega-column">
                    <h4>Local Destinations</h4>
                    <a href="tourism/nature.php">Nature</a>
                    <a href="tourism/industry.php">Industry Zone</a>
                    <a href="tourism/resort.php">Resort</a>
                    <a href="tourism/churches.php">Churches</a>
                </div>
                <div class="mega-column">
                    <h4>Culture &amp; Services</h4>
                    <a href="tourism/fiestas.php">Fiestas</a>
                    <a href="tourism/people.php">People of Malvar</a>
                    <a href="tourism/services.php">Other Services</a>
                </div>
            </div>
        </div>
        <a href="tourism/restaurants.php" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3v6a2 2 0 0 0 2 2v10"/><path d="M5 3v6M9 3v6"/><path d="M17 3c-1.5 0-3 1.5-3 4v4c0 1 1 2 2 2v8"/></svg></span><span>RESTAURANTS</span></a>
        <a href="tourism/accommodation.php" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4v16"/><path d="M22 12v8"/><path d="M2 12h20"/><path d="M2 8h6a2 2 0 0 1 2 2v2"/><path d="M22 8h-6a2 2 0 0 0-2 2v2"/></svg></span><span>ACCOMMODATION</span></a>
        <a href="tourism/banks.php" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M4 10v11"/><path d="M20 10v11"/><path d="M2 10h20L12 4z"/><path d="M8 14v4M12 14v4M16 14v4"/></svg></span><span>BANKS</span></a>
        <div class="dropdown">
            <a href="#" class="nav-item nav-active"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="5" cy="12" r="1.4" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.4" fill="currentColor" stroke="none"/><circle cx="19" cy="12" r="1.4" fill="currentColor" stroke="none"/></svg></span><span>MORE ▾</span></a>
            <div class="mega-menu mega-menu-simple">
                <div class="mega-column">
                    <a href="foryou.php">For You</a>
                    <a href="traveldiary.php">Travel Diary</a><?php if ($isLoggedIn): ?><a href="profile.php">My Profile</a><?php endif; ?>
                    <a href="favorites.php">Favorites</a>
                    <a href="mostpopular.php">Most Popular</a>
                    <a href="about.php">About</a>
                </div>
            </div>
        </div>
            <?php if (in_array(strtolower((string) ($_SESSION['role'] ?? '')), ['admin', 'super admin'], true)): ?><a href="../admin/admindashboard.php" class="nav-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg></span><span>ADMIN</span></a><?php endif; ?>
            <?php if ($isLoggedIn): ?><a href="../auth/logout.php" class="nav-item nav-signout-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg></span><span>SIGN OUT</span></a><?php else: ?><a href="../auth/login.php" class="nav-item nav-signin-item"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M15 21h4a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2h-4"/><path d="M8 7l-5 5 5 5"/><path d="M3 12h12"/></svg></span><span>SIGN IN</span></a><?php endif; ?>
    </nav>
        <div class="navbar-search" data-api="search_api.php" data-results="search.php">
        <button type="button" class="navbar-search-toggle" aria-label="Search" aria-expanded="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        </button>
        <form class="navbar-search-form" action="search.php" method="GET">
            <input type="search" name="q" class="navbar-search-input" placeholder="Search KulToura…" autocomplete="off">
        </form>
        <div class="navbar-search-dropdown"></div>
    </div>
<button type="button" class="navbar-hamburger" aria-label="Toggle menu" aria-expanded="false">
        <span></span><span></span><span></span>
    </button>
</header>
<section class="t-hero<?php echo $mostpopularHeroPhoto ? ' t-hero-has-photo' : ''; ?>">
    <?php if ($mostpopularHeroPhoto): ?>
        <img class="t-hero-photo" src="<?php echo htmlspecialchars($mostpopularHeroPhoto); ?>" alt="">
        <div class="t-hero-scrim"></div>
    <?php else: ?>
        <div class="t-hero-orb t-orb-1"></div>
        <div class="t-hero-orb t-orb-2"></div>
    <?php endif; ?>
    <div class="t-hero-inner">
        <p class="t-eyebrow">MALVAR, BATANGAS</p>
        <h1 class="t-page-title">Most Popular</h1>
        <p class="t-page-sub">
            Most popular and trending in one list: ranked by how visitors engage with each place (views, searches, ratings, comments, favourites and shares), with recent activity counting more.
        </p>
    </div>
    <?php if (!empty($popularItems)):
        $totalViews = array_sum(array_column($popularItems, 'views'));
    ?>
    <div class="m-stats-row">
        <div class="m-stat">
            <span class="m-stat-num"><?php echo count($popularItems); ?></span>
            <span class="m-stat-label">Content Ranked</span>
        </div>
        <div class="m-stat-divider"></div>
        <div class="m-stat">
            <span class="m-stat-num"><?php echo $totalViews; ?></span>
            <span class="m-stat-label">Total Views</span>
        </div>
        <div class="m-stat-divider"></div>
        <div class="m-stat">
            <span class="m-stat-num"><?php echo count($typeCounts); ?></span>
            <span class="m-stat-label">Categories</span>
        </div>
    </div>
    <?php endif; ?>
</section>
<main class="m-main">
    <div class="m-page-layout">
        <?php if (!empty($popularItems)): ?>
        <aside class="m-sidebar">
            <p class="m-sidebar-label">Category</p>
            <nav class="m-cat-list" id="popCategoryBar">
                <button type="button" class="m-cat-item is-active" data-type="all" onclick="filterPopularByType('all', this)">
                    <span>All</span> <span class="m-cat-count"><?php echo count($popularItems); ?></span>
                </button>
                <?php foreach ($typeLabels as $typeKey => $label):
                    if (empty($typeCounts[$typeKey])) continue;
                ?>
                <button type="button" class="m-cat-item" data-type="<?php echo htmlspecialchars($typeKey); ?>" onclick="filterPopularByType('<?php echo htmlspecialchars($typeKey); ?>', this)">
                    <span><?php echo htmlspecialchars($typeLabelsPlural[$typeKey]); ?></span> <span class="m-cat-count"><?php echo (int) $typeCounts[$typeKey]; ?></span>
                </button>
                <?php endforeach; ?>
            </nav>
        </aside>
        <?php endif; ?>
        <div class="m-content-col">
            <div class="m-toolbar">
                <input class="m-search" type="text" id="popSearch" placeholder="Search most popular…" oninput="filterPopular(this.value)">
            </div>
            <?php if (empty($popularItems)): ?>
                <div class="m-empty">
                    <div class="m-empty-icon">★</div>
                    <h3>No viewed content yet</h3>
                    <p>Once visitors open content pages, the most viewed destinations, products, restaurants, fiestas, and people will show up here.</p>
                    <a href="tourism.php" class="m-empty-cta">Explore Tourism</a>
                </div>
            <?php else: ?>
                <div class="m-grid" id="popGrid">
                    <?php $rankKeyCounts = array_count_values(array_column($popularItems, 'rank_key'));
                    foreach ($popularItems as $p):
                        $rankClass = $p['rank'] <= 3 ? ' m-rank-top' : '';
                        $isTie = ($rankKeyCounts[$p['rank_key']] ?? 0) > 1;
                        // Scores and their breakdown are for admins only; visitors just see the rank.
                        $rankTitle = $viewerIsAdmin
                            ? 'Engagement score ' . number_format($p['rank_score'], 1) . ' (last 90 days: ' . kt_engagement_counts_text($p['engagement_counts']) . ')'
                                . ($p['comment_count'] ? ' · comment sentiment ' . sprintf('%+.2f', $p['sentiment']) . ' from ' . $p['comment_count'] . ' comment' . ($p['comment_count'] === 1 ? '' : 's') : ' · no comments yet')
                                . ($isTie ? ' · tied: same score and comment sentiment' : '')
                            : ($isTie ? 'Shares this rank with another place' : '');
                    ?>
                        <div class="m-card" data-type="<?php echo htmlspecialchars($p['type']); ?>">
                            <div class="m-rank<?php echo $rankClass; ?>" title="<?php echo htmlspecialchars($rankTitle); ?>">#<?php echo (int) $p['rank']; ?><?php if ($isTie): ?><span class="m-rank-tie"> · tie</span><?php endif; ?></div>
                            <?php if (!empty($p['image'])): ?>
                                <div class="m-card-media">
                                    <img src="<?php echo htmlspecialchars($p['image']); ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" loading="lazy">
                                </div>
                            <?php endif; ?>
                            <div class="m-card-body">
                                <div class="m-card-top">
                                    <span class="m-badge"><?php echo htmlspecialchars($p['typeLabel']); ?></span>
                                    <span class="m-popular-metrics">
                                        <?php if ($p['review_count'] > 0): ?>
                                            <span class="m-review-rating" aria-label="<?php echo number_format($p['average_rating'], 1); ?> out of 5 from <?php echo $p['review_count']; ?> reviews"><span class="m-review-stars" aria-hidden="true"><?php echo str_repeat('★', (int) round($p['average_rating'])); ?></span> <?php echo number_format($p['average_rating'], 1); ?> <span class="m-review-count">(<?php echo $p['review_count']; ?>)</span></span>
                                        <?php endif; ?>
                                        <span class="m-fav-count"><?php echo (int) $p['views']; ?> views</span>
                                    </span>
                                </div>
                                <?php if ($viewerIsAdmin): ?><span class="m-engagement" title="<?php echo htmlspecialchars('Last 90 days: ' . kt_engagement_counts_text($p['engagement_counts']) . '. Recent days count more.'); ?>">Score <?php echo number_format($p['engagement_score'], 1); ?><?php $weekText = kt_engagement_counts_text($p['engagement_week_counts']); if ($weekText !== 'no interactions'): ?> · this week: <?php echo htmlspecialchars($weekText); ?><?php endif; ?> <small>(admin only)</small></span><?php endif; ?>
                                <h3 class="m-card-title"><?php echo htmlspecialchars($p['name']); ?></h3>
                                <?php if (!empty($p['summary'])): ?>
                                    <p class="m-card-desc"><?php echo htmlspecialchars($p['summary']); ?></p>
                                <?php endif; ?>
                                <?php if ($p['review_count'] > 0): ?>
                                    <span class="m-sentiment-label <?php echo $p['sentiment'] > 0.15 ? 'is-positive' : ($p['sentiment'] < -0.15 ? 'is-critical' : 'is-mixed'); ?>"><?php echo $p['sentiment'] > 0.15 ? 'Positive visitor feedback' : ($p['sentiment'] < -0.15 ? 'Critical visitor feedback' : 'Mixed visitor feedback'); ?></span>
                                <?php endif; ?>
                                <a href="<?php echo htmlspecialchars($p['viewUrl']); ?>" class="m-card-link">View →</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>
<footer class="t-footer">
    <p>© KULTOURA · Malvar, Batangas · </p>
</footer>
<script src="../assets/js/navbar.js?v=20261124-engaged"></script>
<script src="../assets/js/navbar-search.js?v=20261101-2"></script>
<script src="../assets/js/mostpopular.js"></script>
</body>
</html>
