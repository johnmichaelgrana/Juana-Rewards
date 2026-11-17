<?php
declare(strict_types=1);

// ---- Database connection (PDO + MySQL) --------------------------------------
// Edit these values, or set the matching environment variables.
const DB_HOST_DEFAULT = 'localhost';
const DB_NAME_DEFAULT = 'cafe_juana';
const DB_USER_DEFAULT = 'root';
const DB_PASS_DEFAULT = '';

function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $host    = getenv('DB_HOST') ?: DB_HOST_DEFAULT;
        $name    = getenv('DB_NAME') ?: DB_NAME_DEFAULT;
        $user    = getenv('DB_USER') ?: DB_USER_DEFAULT;
        $pass    = getenv('DB_PASS') ?: DB_PASS_DEFAULT;

        $pdo = new PDO(
            "mysql:host={$host};dbname={$name};charset=utf8mb4",
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }

    return $pdo;
}


function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Everything the page shows for one Report Period (first day of the window up to today). */
function period_report(PDO $pdo, DateTimeImmutable $today, DateTimeImmutable $monthStart, int $months): array
{
    $start = $monthStart->modify('-' . ($months - 1) . ' months');
    $range = [':start' => $start->format('Y-m-d'), ':end' => $today->modify('+1 day')->format('Y-m-d')];
    $where = "status = 'published' AND published_at >= :start AND published_at < :end";

    // Headline numbers (published ratings only)
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)                                                       AS reviews,
                COALESCE(AVG(rating), 0)                                       AS average,
                COALESCE(SUM(rating >= 4), 0)                                  AS positive,
                COALESCE(SUM(comment IS NOT NULL AND comment <> ''), 0)        AS commented
           FROM customer_ratings
          WHERE {$where}"
    );
    $stmt->execute($range);
    $row = $stmt->fetch() ?: [];

    $reviews   = (int) ($row['reviews'] ?? 0);
    $positive  = (int) ($row['positive'] ?? 0);
    $commented = (int) ($row['commented'] ?? 0);

    // Rating distribution: how many 1, 2, 3, 4 and 5 star ratings
    $stmt = $pdo->prepare("SELECT rating, COUNT(*) AS total FROM customer_ratings WHERE {$where} GROUP BY rating");
    $stmt->execute($range);
    $stars = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $distribution = ['labels' => [], 'values' => []];
    for ($star = 1; $star <= 5; $star++) {
        $distribution['labels'][] = $star . ' ★';
        $distribution['values'][] = (int) ($stars[$star] ?? 0);
    }

    // Feedback categories
    $stmt = $pdo->prepare("SELECT category, COUNT(*) AS total FROM customer_ratings WHERE {$where} GROUP BY category");
    $stmt->execute($range);
    $categories = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $mix = [];
    foreach (['service' => 'Service', 'coffee_food' => 'Coffee & food', 'ambience' => 'Ambience'] as $key => $label) {
        $mix[] = ['label' => $label, 'count' => (int) ($categories[$key] ?? 0)];
    }

    return [
        'months'       => $months,
        'reviews'      => $reviews,
        'average'      => round((float) ($row['average'] ?? 0), 1),
        'positive_pct' => $reviews > 0 ? (int) round($positive / $reviews * 100) : 0,
        'coverage_pct' => $reviews > 0 ? (int) round($commented / $reviews * 100) : 0,
        'mix'          => $mix,
        'distribution' => $distribution,
    ];
}

// ---- Gather report data ------------------------------------------------------
$today      = new DateTimeImmutable('today');
$monthStart = $today->modify('first day of this month');

// Report Period options: key => number of months shown (ending with the current month)
$periods       = ['3m' => 3, '6m' => 6, '7m' => 7, '12m' => 12];
$defaultPeriod = '7m';

$reports = [];
$error   = null;

try {
    $pdo = db();
    foreach ($periods as $key => $months) {
        $reports[$key] = period_report($pdo, $today, $monthStart, $months);
    }
} catch (PDOException $ex) {
    error_log('ratings-report: ' . $ex->getMessage());
    $error = 'Unable to load ratings right now.';
}

// What the page shows before the visitor changes the period
$current = $reports[$defaultPeriod] ?? [
    'months' => $periods[$defaultPeriod], 'reviews' => 0, 'average' => 0.0, 'positive_pct' => 0, 'coverage_pct' => 0,
    'mix' => [], 'distribution' => ['labels' => [], 'values' => []],
];

// Passed to the page script through the #ratings-report-data tag below
$reportJson = json_encode(
    ['default' => $defaultPeriod, 'periods' => $reports],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Ratings Summary — Cafe Juana SalesMate</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=Manrope:wght@400;500;600;700&amp;family=Playfair+Display:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
    <?php $css = __DIR__ . '/styles.css'; ?>
    <?php if (is_readable($css)): ?>
    <style><?php readfile($css); ?></style>
    <?php else: ?>
    <link rel="stylesheet" href="styles.css">
    <?php endif; ?>
</head>
<body class="admin-body">
<div class="admin-shell sidebar-closed" data-state="ratings-summary">

    <aside class="sidebar is-closed" id="sidebar" aria-label="Admin sidebar">
        <div class="sidebar-top">
            <a class="sidebar-logo" href="dashboard.php" aria-label="Cafe Juana Dashboard">
                <img src="assets/Asymmetrical Twin Leaf Logo.webp" alt="">
                <span class="sidebar-brand">CAFE JUANA</span>
            </a>
        </div>
    
        <nav class="sidebar-links">
            <a class="nav-item" data-nav-name="Dashboard" href="dashboard.php" title="Dashboard">
                <svg class="icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"></path></svg>
                <span class="nav-label">Dashboard</span>
            </a>
            <a class="nav-item" data-nav-name="Customers" href="customer-management.php" title="Customers">
                <svg class="icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                <span class="nav-label">Customers</span>
            </a>
            <a class="nav-item" data-nav-name="Purchases &amp; Stamps" href="purchase-transactions.php" title="Purchases &amp; Stamps">
                <svg class="icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2v2M14 2v2M4 7h14v8a6 6 0 0 1-6 6h-2a6 6 0 0 1-6-6zM18 8h2a3 3 0 0 1 0 6h-2M2 22h20"></path></svg>
                <span class="nav-label">Purchases &amp; Stamps</span>
            </a>
            <a class="nav-item" data-nav-name="Rewards &amp; Redemptions" href="reward-catalog.php" title="Rewards &amp; Redemptions">
                <svg class="icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="13" rx="2"></rect><path d="M12 8v13M3 12h18M12 8H7.5a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8zm0 0h4.5a2.5 2.5 0 0 0 0-5C13 3 12 8 12 8z"></path></svg>
                <span class="nav-label">Rewards &amp; Redemptions</span>
            </a>
            <a class="nav-item" data-nav-name="Promotions &amp; Events" href="promotional-offers.php" title="Promotions &amp; Events">
                <svg class="icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h2v2H8z"></path></svg>
                <span class="nav-label">Promotions &amp; Events</span>
            </a>
            <a class="nav-item active" aria-current="page" data-nav-name="Reports &amp; Analytics" href="customer-reports.php" title="Reports &amp; Analytics">
                <svg class="icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 19v-5h4v5M11 19V9h4v10M17 19V4h4v15"></path></svg>
                <span class="nav-label">Reports &amp; Analytics</span>
            </a>
    
            <div class="nav-divider"></div>
    
            <a class="nav-item" data-nav-name="Account Settings" href="account-settings.php" title="Account Settings">
                <svg class="icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="m19.4 15 1.4 1.1-2.1 3.7-1.7-.6a8 8 0 0 1-2 1.2l-.3 1.8h-4.3l-.3-1.8a8 8 0 0 1-2-1.2l-1.7.6-2.1-3.7L5.7 15a8 8 0 0 1 0-2l-1.4-1.1 2.1-3.7 1.7.6a8 8 0 0 1 2-1.2l.3-1.8h4.3l.3 1.8a8 8 0 0 1 2 1.2l1.7-.6 2.1 3.7L19.4 13a8 8 0 0 1 0 2z"></path></svg>
                <span class="nav-label">Account Settings</span>
            </a>
            <a class="nav-item" data-nav-name="Log Out" href="login.php" title="Log Out">
                <svg class="icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 17l5-5-5-5M15 12H3M13 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"></path></svg>
                <span class="nav-label">Log out</span>
            </a>
        </nav>
    
        <img class="sidebar-foliage" src="assets/Elegant Greenery and Gold Botanical Corner.webp" alt="">
    </aside>
    
    <div class="admin-workspace">
        <header class="topbar">
            <a class="top-brand" href="dashboard.php">
                <img src="assets/White and Evergreen Leaf Emblems.webp" alt="">
                <span><strong>Cafe Juana</strong><small>S A L E S M A T E</small></span>
            </a>
    
            <div class="top-search">
                <svg class="icon" aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path></svg>
                <input id="global-search" type="search" aria-label="Search" placeholder="Search customers, rewards, purchases, and more..." autocomplete="off">
            </div>
    
            <div class="top-actions">
                <div class="popover-wrap">
                    <button class="top-icon bell-btn" id="bell-button" aria-label="Notifications">
                        <svg class="icon" aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"></path></svg>
                        <b class="notif-dot"></b>
                    </button>
                    <div class="popover" id="notifications-menu" hidden>
                        <strong>Notifications</strong>
                        <p>You're all caught up.</p>
                    </div>
                </div>
    
                <div class="top-separator"></div>
    
                <div class="popover-wrap">
                    <button class="profile-button" id="profile-button">
                        <span class="user-avatar">
                            <svg class="icon" aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"></circle><path d="M4 21v-2a8 8 0 0 1 16 0v2"></path></svg>
                        </span>
                        <span class="profile-text"><strong>Admin User</strong><small>Cafe Juana</small></span>
                        <svg class="chev" aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"></path></svg>
                    </button>
                    <div class="popover profile-menu" id="profile-menu" hidden>
                        <button data-theme-toggle>
                            <svg class="icon" aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20.2 15.3A9 9 0 0 1 8.7 3.8 9 9 0 1 0 20.2 15.3z"></path></svg>
                            Toggle dark mode
                        </button>
                        <a href="login.php">
                            <svg class="icon" aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 17l5-5-5-5M15 12H3M13 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"></path></svg>
                            Log out
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <main class="dashboard-main module-main" id="dashboard-main">
            <section class="module-titlebar">
                <div>
                    <div class="eyebrow">ADMIN / REPORTS &amp; ANALYTICS / RATINGS</div>
                    <h1>Ratings Summary</h1>
                    <p>See customer satisfaction, rating distribution, and feedback patterns.</p>
                    <?php if ($error): ?><p class="module-caption"><?= e($error) ?></p><?php endif; ?>
                </div>
                <div class="module-title-actions">
                    <select class="range-select" aria-label="Report period" data-report-period data-live-periods>
                        <option value="3m">Last 3 months</option>
                        <option value="6m">Last 6 months</option>
                        <option value="7m" selected>Last 7 months</option>
                        <option value="12m">Last 12 months</option>
                    </select>
                </div>
            </section>

            <nav class="module-tabs" aria-label="Section tabs">
                <a href="customer-reports.php">Customers</a>
                <a href="stamp-reports.php">Stamp Activity</a>
                <a href="redemption-reports.php">Redemptions</a>
                <a class="chosen" href="ratings-report.php">Ratings</a>
            </nav>

            <section class="module-stats">
                <article class="module-stat">
                    <div class="stat-icon stat-icon-0">◉</div>
                    <div><span class="stat-label">Reviews</span><strong data-stat="reviews"><?= number_format($current['reviews']) ?></strong><small data-stat="reviews-note">Published in last <?= (int) $current['months'] ?> months</small></div>
                </article>
                <article class="module-stat">
                    <div class="stat-icon stat-icon-1">✓</div>
                    <div><span class="stat-label">Average Rating</span><strong data-stat="average"><?= number_format($current['average'], 1) ?> / 5</strong><small>Average of published ratings</small></div>
                </article>
                <article class="module-stat">
                    <div class="stat-icon stat-icon-2">✦</div>
                    <div><span class="stat-label">Positive Feedback</span><strong data-stat="positive"><?= (int) $current['positive_pct'] ?>%</strong><small>Rated 4 or 5 stars</small></div>
                </article>
                <article class="module-stat">
                    <div class="stat-icon stat-icon-3">▣</div>
                    <div><span class="stat-label">Response Coverage</span><strong data-stat="coverage"><?= (int) $current['coverage_pct'] ?>%</strong><small>Reviews with a written comment</small></div>
                </article>
            </section>

            <div class="report-grid">
                <section class="module-panel">
                    <div class="panel-title">
                        <div>
                            <h2>Customer Rating Distribution</h2>
                            <p>Feedback scores from 1 to 5 stars</p>
                        </div>
                        <select class="chart-style-select" aria-label="Chart display type" data-chart-type="ratings-distribution">
                            <option value="bar" selected>Bar</option>
                            <option value="line">Line</option>
                            <option value="area">Area</option>
                        </select>
                    </div>
                    <div class="cj-report-chart" data-cj-chart="ratings-distribution" role="img" aria-label="Interactive rating distribution chart"></div>
                </section>

                <section class="module-panel">
                    <div class="panel-title">
                        <div>
                            <h2>Feedback Categories</h2>
                            <p>Share of customer reviews</p>
                        </div>
                    </div>
                    <div class="donut-zone">
                        <div class="cj-mix-visual" data-cj-chart="ratings-mix" role="img" aria-label="Interactive category breakdown"></div>
                        <div class="donut-legend" data-chart-legend="ratings-mix"></div>
                    </div>
                </section>
            </div>

            <div class="report-summary">
                <div><small>CUSTOMER SATISFACTION</small></div>
                <div class="report-summary-item"><strong data-stat="average-summary"><?= number_format($current['average'], 1) ?> / 5</strong><span>Average rating</span></div>
                <div class="report-summary-item"><strong data-stat="positive-summary"><?= (int) $current['positive_pct'] ?>%</strong><span>Positive feedback</span></div>
                <div class="report-summary-item"><strong data-stat="reviews-summary"><?= number_format($current['reviews']) ?></strong><span>Customer reviews</span></div>
            </div>
        </main>
    </div>
</div>

<div class="toast" id="toast" role="status" hidden></div>
<script type="application/json" id="ratings-report-data"><?= $reportJson ?></script>
<script src="app.js" defer></script>
<script src="modules.js"></script>
<script src="charts.js" defer></script>
<script>
/* Replace charts.js default data with database values, and refresh every number on
   the page whenever the Report Period changes. Deferred scripts run before
   DOMContentLoaded, so CafeJuanaCharts exists by then. */
document.addEventListener('DOMContentLoaded', () => {
    const charts = window.CafeJuanaCharts;
    const tag    = document.getElementById('ratings-report-data');
    const select = document.querySelector('[data-report-period]');
    if (!charts || !tag || !select) return;

    let report;
    try { report = JSON.parse(tag.textContent); } catch (err) { return; }
    const periods = report.periods || {};

    // Charts: one data set per period
    Object.entries(periods).forEach(([key, p]) => {
        charts.setData('ratings-distribution', key, {
            labels: p.distribution.labels,
            series: [{ label: 'Reviews', values: p.distribution.values }]
        });
        charts.setData('ratings-mix', key, {
            labels: p.mix.map(m => m.label),
            values: p.mix.map(m => m.count)
        });
    });

    // Numbers and captions
    const num = n => Number(n).toLocaleString('en-US');
    const set = (name, text) =>
        document.querySelectorAll('[data-stat="' + name + '"]').forEach(el => { el.textContent = text; });

    const update = () => {
        const p = periods[select.value];
        if (!p) return;
        const average = Number(p.average).toFixed(1) + ' / 5';
        set('reviews', num(p.reviews));
        set('reviews-note', 'Published in last ' + p.months + ' months');
        set('average', average);
        set('positive', p.positive_pct + '%');
        set('coverage', p.coverage_pct + '%');
        set('average-summary', average);
        set('positive-summary', p.positive_pct + '%');
        set('reviews-summary', num(p.reviews));
    };

    select.addEventListener('change', update);
    update();
});
</script>
</body>
</html>