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

/**
 * Registrations per month from $start up to $today, zero-filled.
 * Reads the registered_at column of the customers table.
 *
 * @return array{labels: string[], values: int[]}
 */
function registration_series(PDO $pdo, DateTimeImmutable $start, DateTimeImmutable $today): array
{
    $stmt = $pdo->prepare(
        "SELECT DATE_FORMAT(registered_at, '%Y-%m') AS bucket, COUNT(*) AS total
           FROM customers
          WHERE registered_at >= :start AND registered_at <= :today
          GROUP BY bucket"
    );
    $stmt->execute([':start' => $start->format('Y-m-d'), ':today' => $today->format('Y-m-d')]);
    $counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // Add the year to month labels when the range spans more than one year
    $labelFormat = $start->format('Y') !== $today->format('Y') ? 'M y' : 'M';

    $labels = [];
    $values = [];
    for ($d = $start; $d <= $today; $d = $d->modify('+1 month')) {
        $labels[] = $d->format($labelFormat);
        $values[] = (int) ($counts[$d->format('Y-m')] ?? 0);
    }
    return ['labels' => $labels, 'values' => $values];
}

/**
 * Everything the page shows for one Report Period: customers who registered
 * from the first day of the window up to today.
 */
function period_report(PDO $pdo, DateTimeImmutable $today, DateTimeImmutable $monthStart, int $months): array
{
    $start     = $monthStart->modify('-' . ($months - 1) . ' months');
    $prevStart = $start->modify("-{$months} months");   // same-length window just before
    $range     = [':start' => $start->format('Y-m-d'), ':today' => $today->format('Y-m-d')];

    // Headline numbers for customers registered in this window
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)                                AS total,
                COALESCE(SUM(status = 'active'), 0)     AS active,
                COALESCE(SUM(stamp_count >= 2), 0)      AS repeat_visitors
           FROM customers
          WHERE registered_at >= :start AND registered_at <= :today"
    );
    $stmt->execute($range);
    $row    = $stmt->fetch() ?: [];
    $total  = (int) ($row['total'] ?? 0);
    $active = (int) ($row['active'] ?? 0);
    $repeat = (int) ($row['repeat_visitors'] ?? 0);

    // Registrations in the previous window, for the growth figure
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM customers WHERE registered_at >= :prev_start AND registered_at < :start'
    );
    $stmt->execute([':prev_start' => $prevStart->format('Y-m-d'), ':start' => $start->format('Y-m-d')]);
    $prevTotal = (int) $stmt->fetchColumn();

    if ($prevTotal > 0) {
        $growth     = (int) round(($total - $prevTotal) / $prevTotal * 100);
        $growthText = ($growth > 0 ? '+' : '') . $growth . '%';
    } else {
        $growthText = $total > 0 ? 'New' : '0%';
    }

    // Membership mix, grouped by stamp-card progress
    $stmt = $pdo->prepare(
        "SELECT CASE
                    WHEN stamp_count >= stamp_goal       THEN 'Reward-ready'
                    WHEN stamp_count >= stamp_goal * 0.7 THEN 'Almost there'
                    WHEN stamp_count > 0                 THEN 'Building stamps'
                    ELSE 'Just started'
                END AS tier,
                COUNT(*) AS total
           FROM customers
          WHERE registered_at >= :start AND registered_at <= :today
          GROUP BY tier"
    );
    $stmt->execute($range);
    $tiers = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $mix = [];
    foreach (['Reward-ready', 'Almost there', 'Building stamps', 'Just started'] as $tier) {
        $count = (int) ($tiers[$tier] ?? 0);
        $mix[] = [
            'label'   => $tier,
            'count'   => $count,
            'percent' => $total > 0 ? round($count / $total * 100, 1) : 0,
        ];
    }

    // Registrations per month, and the busiest month
    $series    = registration_series($pdo, $start, $today);
    $peakCount = $series['values'] ? max($series['values']) : 0;
    $peakIndex = $peakCount > 0 ? array_search($peakCount, $series['values'], true) : false;

    return [
        'months'      => $months,
        'total'       => $total,
        'active'      => $active,
        'avg'         => round($total / $months, 1),
        'repeat_pct'  => $total > 0 ? (int) round($repeat / $total * 100) : 0,
        'growth'      => $growthText,
        'peak_count'  => $peakCount,
        'peak_label'  => $peakIndex !== false ? $series['labels'][$peakIndex] : '—',
        'mix'         => $mix,
        'series'      => $series,
    ];
}

/** 1 decimal at most, no trailing ".0" (e.g. 3.4, 12) */
function fmt_avg(float $value): string
{
    return rtrim(rtrim(number_format($value, 1), '0'), '.');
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
    error_log('customer-reports: ' . $ex->getMessage());
    $error = 'Unable to load customer data right now.';
}

// What the page shows before the visitor changes the period
$current = $reports[$defaultPeriod] ?? [
    'months' => $periods[$defaultPeriod], 'total' => 0, 'active' => 0, 'avg' => 0.0, 'repeat_pct' => 0,
    'growth' => '0%', 'peak_count' => 0, 'peak_label' => '—', 'mix' => [],
    'series' => ['labels' => [], 'values' => []],
];

// Passed to the page script through the #cj-report-data tag below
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
    <title>Customer Reports — Cafe Juana SalesMate</title>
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
<div class="admin-shell sidebar-closed" data-state="customer-reports">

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
                    <div class="eyebrow">ADMIN / REPORTS &amp; ANALYTICS / CUSTOMERS</div>
                    <h1>Customer Reports</h1>
                    <p>Understand customer growth, engagement, and loyalty participation.</p>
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
                <a class="chosen" href="customer-reports.php">Customers</a>
                <a href="stamp-reports.php">Stamp Activity</a>
                <a href="redemption-reports.php">Redemptions</a>
                <a href="ratings-report.php">Ratings</a>
            </nav>

            <section class="module-stats">
                <article class="module-stat">
                    <div class="stat-icon stat-icon-0">◉</div>
                    <div><span class="stat-label">Total Customers</span><strong data-stat="total"><?= number_format($current['total']) ?></strong><small data-stat="total-note">Registered in the last <?= (int) $current['months'] ?> months</small></div>
                </article>
                <article class="module-stat">
                    <div class="stat-icon stat-icon-1">✓</div>
                    <div><span class="stat-label">Avg. New / Month</span><strong data-stat="avg"><?= e(fmt_avg($current['avg'])) ?></strong><small data-stat="avg-note">Per month, last <?= (int) $current['months'] ?> months</small></div>
                </article>
                <article class="module-stat">
                    <div class="stat-icon stat-icon-2">✦</div>
                    <div><span class="stat-label">Active Members</span><strong data-stat="active"><?= number_format($current['active']) ?></strong><small>Active among these customers</small></div>
                </article>
                <article class="module-stat">
                    <div class="stat-icon stat-icon-3">▣</div>
                    <div><span class="stat-label">Repeat Visitors</span><strong data-stat="repeat"><?= (int) $current['repeat_pct'] ?>%</strong><small>Customers with 2+ stamps</small></div>
                </article>
            </section>

            <div class="report-grid">
                <section class="module-panel">
                    <div class="panel-title">
                        <div>
                            <h2>Customer Growth &amp; Retention</h2>
                            <p>Monthly member registrations</p>
                        </div>
                        <select class="chart-style-select" aria-label="Chart display type" data-chart-type="customer-growth">
                            <option value="bar">Bar</option>
                            <option value="line" selected>Line</option>
                            <option value="area">Area</option>
                        </select>
                    </div>
                    <div class="cj-report-chart" data-cj-chart="customer-growth" role="img" aria-label="Interactive sample data chart"></div>
                </section>

                <section class="module-panel">
                    <div class="panel-title">
                        <div>
                            <h2>Membership Mix</h2>
                            <p>Share of customers by stamp progress</p>
                        </div>
                    </div>
                    <div class="donut-zone">
                        <div class="cj-mix-visual" data-cj-chart="customer-mix" role="img" aria-label="Interactive category breakdown"></div>
                        <div class="donut-legend" data-chart-legend="customer-mix"></div>
                    </div>
                </section>
            </div>

            <div class="report-summary">
                <div><small>RETENTION SNAPSHOT</small></div>
                <div class="report-summary-item"><strong data-stat="repeat-summary"><?= (int) $current['repeat_pct'] ?>%</strong><span>Returning visitors</span></div>
                <div class="report-summary-item"><strong data-stat="peak"><?= number_format($current['peak_count']) ?></strong><span data-stat="peak-label">Busiest month (<?= e($current['peak_label']) ?>)</span></div>
                <div class="report-summary-item"><strong data-stat="growth"><?= e($current['growth']) ?></strong><span data-stat="growth-label">Growth vs previous <?= (int) $current['months'] ?> months</span></div>
            </div>
        </main>
    </div>
</div>

<div class="toast" id="toast" role="status" hidden></div>
<script type="application/json" id="cj-report-data"><?= $reportJson ?></script>
<script src="app.js" defer></script>
<script src="modules.js"></script>
<script src="charts.js" defer></script>
<script>
/* Replace charts.js sample data with database values, and refresh every number on
   the page whenever the Report Period changes. Deferred scripts run before
   DOMContentLoaded, so CafeJuanaCharts exists by then. */
document.addEventListener('DOMContentLoaded', () => {
    const charts = window.CafeJuanaCharts;
    const tag    = document.getElementById('cj-report-data');
    const select = document.querySelector('[data-report-period]');
    if (!charts || !tag || !select) return;

    let report;
    try { report = JSON.parse(tag.textContent); } catch (err) { return; }
    const periods = report.periods || {};

    // Charts: one data set per period
    Object.entries(periods).forEach(([key, p]) => {
        charts.setData('customer-growth', key, {
            labels: p.series.labels,
            series: [{ label: 'New members', values: p.series.values }]
        });
        charts.setData('customer-mix', key, {
            labels: p.mix.map(m => m.label),
            values: p.mix.map(m => m.count)
        });
    });

    // Numbers and captions
    const num = n => Number(n).toLocaleString('en-US');
    const avg = n => Number(n).toLocaleString('en-US', { maximumFractionDigits: 1 });
    const set = (name, text) =>
        document.querySelectorAll('[data-stat="' + name + '"]').forEach(el => { el.textContent = text; });

    const update = () => {
        const p = periods[select.value];
        if (!p) return;
        set('total', num(p.total));
        set('total-note', 'Registered in the last ' + p.months + ' months');
        set('avg', avg(p.avg));
        set('avg-note', 'Per month, last ' + p.months + ' months');
        set('active', num(p.active));
        set('repeat', p.repeat_pct + '%');
        set('repeat-summary', p.repeat_pct + '%');
        set('peak', num(p.peak_count));
        set('peak-label', 'Busiest month (' + p.peak_label + ')');
        set('growth', p.growth);
        set('growth-label', 'Growth vs previous ' + p.months + ' months');
    };

    select.addEventListener('change', update);
    update();
});
</script>
</body>
</html>