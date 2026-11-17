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

const PER_PAGE = 6;

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function initials(string $username): string
{
    $parts = preg_split('/[\s._-]+/', trim($username), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($parts) >= 2) {
        return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 2));
}

/** Page numbers with "…" gaps, e.g. 1 2 3 … 208 */
function page_window(int $current, int $last): array
{
    if ($last <= 6) {
        return range(1, $last);
    }
    $pages = [1, 2, 3, $last];
    foreach ([$current - 1, $current, $current + 1] as $p) {
        if ($p >= 1 && $p <= $last) {
            $pages[] = $p;
        }
    }
    $pages = array_values(array_unique($pages));
    sort($pages);

    $out  = [];
    $prev = 0;
    foreach ($pages as $p) {
        if ($p - $prev > 1) {
            $out[] = '…';
        }
        $out[] = $p;
        $prev  = $p;
    }
    return $out;
}

// ---- Read filters from the query string -----------------------------------
$q      = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? 'all');
$sort   = (string) ($_GET['sort'] ?? 'default');
$page   = max(1, (int) ($_GET['page'] ?? 1));

if (!in_array($status, ['all', 'active', 'inactive'], true)) {
    $status = 'all';
}

$orderBy = [
    'default' => 'registered_at DESC, id DESC',
    'oldest'  => 'registered_at ASC, id ASC',
    'asc'     => 'username ASC',
    'desc'    => 'username DESC',
][$sort] ?? null;

if ($orderBy === null) {
    $sort    = 'default';
    $orderBy = 'registered_at DESC, id DESC';
}

// ---- Build WHERE clause ----------------------------------------------------
$where  = [];
$params = [];

if ($q !== '') {
    $where[] = '(username LIKE :q_user
                 OR loyalty_id LIKE :q_id
                 OR REPLACE(contact_number, " ", "") LIKE :q_phone)';
    $params[':q_user']  = '%' . $q . '%';
    $params[':q_id']    = '%' . $q . '%';
    $params[':q_phone'] = '%' . str_replace(' ', '', $q) . '%';
}
if ($status !== 'all') {
    $where[]           = 'status = :status';
    $params[':status'] = $status;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ---- Query the database ----------------------------------------------------
$error     = null;
$customers = [];
$totalAll  = 0;
$total     = 0;

try {
    $pdo = db();

    $totalAll = (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM customers {$whereSql}");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $lastPage = max(1, (int) ceil($total / PER_PAGE));
    $page     = min($page, $lastPage);
    $offset   = ($page - 1) * PER_PAGE;

    $stmt = $pdo->prepare(
        "SELECT loyalty_id, username, contact_number, registered_at,
                stamp_count, status
           FROM customers
           {$whereSql}
          ORDER BY {$orderBy}
          LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', PER_PAGE, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $customers = $stmt->fetchAll();
} catch (PDOException $ex) {
    error_log('customer-management: ' . $ex->getMessage());
    $error    = 'Unable to load customers right now.';
    $lastPage = 1;
    $offset   = 0;
}

$shown     = count($customers);
$rangeFrom = $shown ? $offset + 1 : 0;
$rangeTo   = $offset + $shown;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Customers — Cafe Juana SalesMate</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=Manrope:wght@400;500;600;700&amp;family=Playfair+Display:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
    <?php $css = __DIR__ . '/styles.css'; ?>
    <?php if (is_readable($css)): ?>
    <style><?php readfile($css); ?></style>
    <?php else: ?>
    <link rel="stylesheet" href="styles.css">
    <?php endif; ?>
    <!-- Customer stamp totals: left-aligned, readable, no progress gauge -->
    <style>
        .customer-card .stamp-summary {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            justify-content: flex-start;
            gap: 5px;
            width: 100%;
            margin: 16px 0 12px;
            padding: 0;
            text-align: left;
        }
        .customer-card .stamp-summary-label {
            display: block;
            color: var(--admin-muted, #65776b);
            font-size: 15px;
            font-weight: 700;
            line-height: 1.35;
        }
        .customer-card .stamp-summary-count {
            display: block;
            color: var(--admin-text, #172d21);
            font-size: 32px;
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -0.7px;
            font-variant-numeric: tabular-nums;
        }
    </style>
</head>
<body class="admin-body">
<div class="admin-shell sidebar-closed" data-state="customers">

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
            <a class="nav-item active" aria-current="page" data-nav-name="Customers" href="customer-management.php" title="Customers">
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
            <a class="nav-item" data-nav-name="Reports &amp; Analytics" href="customer-reports.php" title="Reports &amp; Analytics">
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
                    <div class="eyebrow">ADMIN / CUSTOMER MANAGEMENT</div>
                    <h1>Customers</h1>
                    <p><?= number_format($totalAll) ?> self-registered customers · Showing <?= number_format($shown) ?> of <?= number_format($total) ?></p>
                </div>
                <div class="module-title-actions"></div>
            </section>

            <!-- Filters: submitted to this page and applied in SQL -->
            <form class="filter-toolbar" id="filter-form" method="get" action="customer-management.php">
                <button type="submit" hidden aria-hidden="true" tabindex="-1"></button>

                <label class="search-field">
                    <span>⌕</span>
                    <input type="search" name="q" value="<?= e($q) ?>" aria-label="Filter records" data-filter-text placeholder="Search by customer name, loyalty ID, or contact number...">
                </label>

                <select name="status" aria-label="Filter by status" data-filter-status>
                    <option value="all"<?= $status === 'all' ? ' selected' : '' ?>>All statuses</option>
                    <option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Active</option>
                    <option value="inactive"<?= $status === 'inactive' ? ' selected' : '' ?>>Inactive</option>
                </select>

                <select name="sort" aria-label="Sort records" data-sort>
                    <option value="default"<?= $sort === 'default' ? ' selected' : '' ?>>Newest first</option>
                    <option value="oldest"<?= $sort === 'oldest' ? ' selected' : '' ?>>Oldest first</option>
                    <option value="asc"<?= $sort === 'asc' ? ' selected' : '' ?>>Name A-Z</option>
                    <option value="desc"<?= $sort === 'desc' ? ' selected' : '' ?>>Name Z-A</option>
                </select>
            </form>

            <div class="customer-grid" data-filter-container>
                <?php foreach ($customers as $c):
                    $count    = max(0, (int) $c['stamp_count']);
                    $isActive = $c['status'] === 'active';
                    $label    = $isActive ? 'Active' : 'Inactive';
                    $date     = date('M d, Y', strtotime($c['registered_at']));
                ?>
                <article class="customer-card" data-filter-row
                         data-name="<?= e($c['username']) ?>"
                         data-search="<?= e("{$c['username']} {$c['loyalty_id']} {$c['contact_number']} {$label}") ?>"
                         data-status="<?= e($c['status']) ?>">
                    <div class="customer-top">
                        <div class="customer-avatar"><?= e(initials($c['username'])) ?></div>
                        <div class="customer-name">
                            <h3><?= e($c['username']) ?></h3>
                            <span>Loyalty ID: <?= e($c['loyalty_id']) ?></span>
                        </div>
                        <span class="ui-status <?= $isActive ? 'positive' : 'negative' ?>"><?= $label ?></span>
                    </div>
                    <div class="customer-meta">
                        <div><small>CONTACT</small><b><?= e($c['contact_number']) ?></b></div>
                        <div><small>REGISTERED</small><b><?= e($date) ?></b></div>
                    </div>
                    <div class="stamp-summary" aria-label="Current stamps: <?= number_format($count) ?>">
                        <span class="stamp-summary-label">Current stamps</span>
                        <strong class="stamp-summary-count"><?= number_format($count) ?></strong>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php if ($error || !$customers): ?>
                <div class="no-results customer-no-results">
                    <strong><?= $error ? e($error) : 'No customers found' ?></strong>
                    <span><?= $error ? 'Please check the database connection and try again.' : 'Try a different name, loyalty ID, contact number, or status.' ?></span>
                </div>
            <?php endif; ?>

            <div class="list-footer">
                <span>Showing <?= number_format($rangeFrom) ?>–<?= number_format($rangeTo) ?> of <?= number_format($total) ?> customers</span>
                <div class="pagination">
                    <button type="submit" form="filter-form" name="page" value="<?= max(1, $page - 1) ?>" data-page="prev" aria-label="Previous page"<?= $page <= 1 ? ' disabled' : '' ?>>‹</button>
                    <?php foreach (page_window($page, $lastPage) as $p): ?>
                        <?php if ($p === '…'): ?>
                            <span>…</span>
                        <?php else: ?>
                            <button type="submit" form="filter-form" name="page" value="<?= $p ?>" data-page="<?= $p ?>"<?= $p === $page ? ' class="is-current"' : '' ?>><?= $p ?></button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <button type="submit" form="filter-form" name="page" value="<?= min($lastPage, $page + 1) ?>" data-page="next" aria-label="Next page"<?= $page >= $lastPage ? ' disabled' : '' ?>>›</button>
                </div>
            </div>
        </main>
    </div>
</div>

<div class="toast" id="toast" role="status" hidden></div>
<script src="app.js" defer></script>
<script src="modules.js"></script>
<script>
/* Server-side filtering glue.
   modules.js filters/paginates only the cards already on screen. On this page
   the database does that work, so these capture-phase handlers run first,
   stop modules.js from hiding cards, and submit the filter form instead. */
(() => {
    const form = document.getElementById('filter-form');
    if (!form) return;

    // Status / sort dropdowns (modules.js fires a bubbling "change" event)
    form.addEventListener('change', (e) => {
        if (!e.target.matches('[data-filter-status], [data-sort]')) return;
        e.stopPropagation();
        form.requestSubmit();
    }, true);

    // Search box: no client-side filtering or suggestions; press Enter to search
    form.addEventListener('input', (e) => {
        if (e.target.matches('[data-filter-text]')) e.stopPropagation();
    }, true);

    // Pagination buttons: load the requested page from the server
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.pagination button[data-page]');
        if (!btn) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        if (!btn.disabled) form.requestSubmit(btn);
    }, true);
})();
</script>
</body>
</html>