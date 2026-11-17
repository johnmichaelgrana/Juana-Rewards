<?php
declare(strict_types=1);

// Cafe Juana — database-backed, read-only purchase history.
// Importing/crediting receipts happens through the separately protected adapter.
header('Content-Type: text/html; charset=utf-8');
date_default_timezone_set('Asia/Manila');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('The Purchase Transactions dashboard is read-only.');
}

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function db(): PDO
{
    $host = getenv('DB_HOST') ?: 'localhost';
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_NAME') ?: 'cafe_juana';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS');
    if ($pass === false) {
        $pass = getenv('DB_PASSWORD');
    }
    if ($pass === false) {
        $pass = '';
    }
    $pdo = new PDO(
        'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $name . ';charset=utf8mb4',
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    $pdo->exec("SET time_zone = '+08:00'");
    return $pdo;
}

function nameColumn(PDO $db): string
{
    $cols = $db->query('SHOW COLUMNS FROM `customers`')->fetchAll(PDO::FETCH_COLUMN, 0);
    if (in_array('username', $cols, true)) {
        return '`username`';
    }
    if (in_array('full_name', $cols, true)) {
        return '`full_name`';
    }
    throw new RuntimeException('The customers table needs a username or full_name column.');
}

function dateLabel($value): string
{
    if (!$value) {
        return '—';
    }
    $time = strtotime((string) $value);
    return $time ? date('M d, Y · g:i A', $time) : '—';
}

function moneyLabel($amount, $currency): string
{
    $code = strtoupper((string) $currency);
    $prefix = $code === 'PHP' ? '₱' : $code . ' ';
    return $prefix . number_format((float) $amount, 2);
}

function queryUrl(array $changes = []): string
{
    global $q, $sync, $period, $sort;
    return 'purchase-transactions.php?' . http_build_query(array_merge(
        ['q' => $q, 'sync' => $sync, 'period' => $period, 'sort' => $sort],
        $changes
    ));
}

$q = trim((string) ($_GET['q'] ?? ''));
$q = substr($q, 0, 120);
$sync = (string) ($_GET['sync'] ?? 'all');
$period = (string) ($_GET['period'] ?? '30d');
$sort = (string) ($_GET['sort'] ?? 'default');
$page = max(1, (int) ($_GET['page'] ?? 1));

if (!in_array($sync, ['all', 'synced', 'exception', 'pending'], true)) {
    $sync = 'all';
}
if (!in_array($period, ['7d', '30d', 'year', 'all'], true)) {
    $period = '30d';
}
if (!in_array($sort, ['default', 'oldest', 'asc', 'desc'], true)) {
    $sort = 'default';
}

$errorMessage = '';
$loaded = false;
$stats = ['purchases' => 0, 'exceptions' => 0, 'stamps' => 0, 'last_sync' => null];
$rows = [];
$exceptionsByPurchase = [];
$ledgerByPurchase = [];
$eventsByPurchase = [];
$totalRows = 0;
$lastPage = 1;
$perPage = 10;

try {
    $db = db();
    $nameField = nameColumn($db);
    $stats = $db->query("SELECT
        (SELECT COUNT(*) FROM purchase_transactions) AS purchases,
        (SELECT COUNT(*) FROM purchase_exceptions WHERE status = 'open') AS exceptions,
        (SELECT COALESCE(SUM(stamps_delta), 0) FROM purchase_stamp_ledger) AS stamps,
        (SELECT MAX(last_synced_at) FROM purchase_transactions) AS last_sync")
        ->fetch() ?: $stats;

    $where = [];
    $params = [];
    if ($q !== '') {
        $where[] = "(p.receipt_number LIKE :receipt_query OR p.external_id LIKE :external_query
            OR c.{$nameField} LIKE :name_query)";
        $params[':receipt_query'] = '%' . $q . '%';
        $params[':external_query'] = '%' . $q . '%';
        $params[':name_query'] = '%' . $q . '%';
    }
    if ($sync !== 'all') {
        $where[] = 'p.sync_status = :sync';
        $params[':sync'] = $sync;
    }
    if ($period === '7d') {
        $where[] = 'p.purchased_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
    } elseif ($period === '30d') {
        $where[] = 'p.purchased_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)';
    } elseif ($period === 'year') {
        $where[] = 'YEAR(p.purchased_at) = YEAR(CURDATE())';
    }
    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $baseFrom = ' FROM purchase_transactions p LEFT JOIN customers c ON c.id = p.customer_id ';

    $countSql = 'SELECT COUNT(*)' . $baseFrom . $whereSql;
    $countStmt = $db->prepare($countSql);
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();
    $lastPage = max(1, (int) ceil($totalRows / $perPage));
    $page = min($page, $lastPage);
    $offset = ($page - 1) * $perPage;

    $sortSql = [
        'default' => 'p.purchased_at DESC, p.id DESC',
        'oldest' => 'p.purchased_at ASC, p.id ASC',
        'asc' => 'c.' . $nameField . ' ASC, p.purchased_at DESC',
        'desc' => 'c.' . $nameField . ' DESC, p.purchased_at DESC',
    ][$sort];
    $sql = 'SELECT p.*, c.' . $nameField . ' AS customer_name'
        . $baseFrom . $whereSql . ' ORDER BY ' . $sortSql
        . ' LIMIT :per_page OFFSET :offset';
    $stmt = $db->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':per_page', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    // Load activity only for receipts currently on this page.
    if ($rows) {
        $ids = array_map('intval', array_column($rows, 'id'));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $detailQueries = [
            'exceptions' => "SELECT * FROM purchase_exceptions WHERE purchase_id IN ({$placeholders}) ORDER BY first_seen_at DESC, id DESC",
            'ledger' => "SELECT * FROM purchase_stamp_ledger WHERE purchase_id IN ({$placeholders}) ORDER BY created_at DESC, id DESC",
            'events' => "SELECT * FROM purchase_transaction_events WHERE purchase_id IN ({$placeholders}) ORDER BY created_at DESC, id DESC",
        ];
        foreach ($detailQueries as $kind => $query) {
            $d = $db->prepare($query);
            $d->execute($ids);
            foreach ($d->fetchAll() as $entry) {
                $id = (int) $entry['purchase_id'];
                if ($kind === 'exceptions') {
                    $exceptionsByPurchase[$id][] = $entry;
                } elseif ($kind === 'ledger') {
                    $ledgerByPurchase[$id][] = $entry;
                } else {
                    $eventsByPurchase[$id][] = $entry;
                }
            }
        }
    }
    $loaded = true;
} catch (Throwable $e) {
    error_log('Cafe Juana purchase-transactions: ' . $e->getMessage());
    $errorMessage = 'Unable to load purchase records. Verify that MySQL is running and import the provided purchase table schema.';
}
?>
<!DOCTYPE html>

<html lang="en"><head><meta charset="utf-8"/><meta content="width=device-width,initial-scale=1" name="viewport"/><meta content="light dark" name="color-scheme"/><title>Purchase Transactions — Cafe Juana Juana Rewards</title><link href="https://fonts.googleapis.com" rel="preconnect"/><link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=Manrope:wght@400;500;600;700&amp;family=Playfair+Display:wght@400;500;600;700&amp;display=swap" rel="stylesheet"/><link href="styles.css" rel="stylesheet"/><style>
/* Purchase transaction-specific additions, designed to reuse Cafe Juana's original CSS. */
.purchase-alert { margin: 10px 0 20px; padding: 13px 17px; border-radius: 10px; background: #fff3e8; color: #843f22; font-size: 14px; }
.purchase-nowrap { white-space: nowrap; }
.purchase-empty { text-align: center; padding: 34px 14px !important; color: var(--admin-muted, #6b796d); }
.purchase-table td { vertical-align: middle; }
.purchase-table th { white-space: nowrap; }
.purchase-pagination { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; padding-top: 18px; color: var(--admin-muted, #6b796d); font-size: 13px; }
.purchase-page-links { display: flex; align-items: center; gap: 10px; }
.purchase-page-links a { text-decoration: none; }
.purchase-modal { width: min(670px, calc(100vw - 32px)); max-height: min(84vh, 760px); overflow: hidden; padding: 0; border: 1px solid var(--admin-line, #e4e7df); border-radius: 15px; background: var(--pane, #fffdf9); color: var(--admin-text, #172d21); box-shadow: 0 14px 55px #0003; }
.purchase-modal::backdrop { background: #0b281baa; }
.purchase-modal-header { display: flex; align-items: center; justify-content: space-between; padding: 22px 24px; border-bottom: 1px solid var(--admin-line, #e4e7df); }
.purchase-modal-header h2 { font-size: 20px; margin: 0; }
.purchase-modal-scroll { overflow: auto; padding: 22px 24px; max-height: calc(84vh - 85px); }
.purchase-detail-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin-bottom: 26px; }
.purchase-detail-grid > div { display: flex; flex-direction: column; gap: 5px; min-width: 0; }
.purchase-detail-grid small { font-size: 11px; letter-spacing: .05em; text-transform: uppercase; color: var(--admin-muted, #6b796d); }
.purchase-detail-grid strong { font-size: 14px; overflow-wrap: anywhere; }
.purchase-modal-scroll h3 { font-size: 15px; margin: 22px 0 11px; }
.purchase-muted { font-size: 13px; color: var(--admin-muted, #6b796d); line-height: 1.6; }
.purchase-activity-list { display: grid; gap: 9px; }
.purchase-activity-item { padding: 10px 12px; border-radius: 9px; border: 1px solid var(--admin-line, #e4e7df); }
.purchase-activity-item strong { display: block; font-size: 13px; }
.purchase-activity-item small { display: block; margin: 3px 0; font-size: 11px; color: var(--admin-muted, #6b796d); }
.purchase-activity-item p { margin: 5px 0 0; font-size: 13px; line-height: 1.5; }
@media (max-width: 700px) { .purchase-detail-grid { grid-template-columns: 1fr; } .purchase-modal-header, .purchase-modal-scroll { padding: 15px; } }
</style>

</head><body class="admin-body"><div class="admin-shell sidebar-closed" data-state="purchase-transactions"><aside aria-label="Admin sidebar" class="sidebar is-closed" id="sidebar"><div class="sidebar-top"><a aria-label="Cafe Juana Dashboard" class="sidebar-logo" href="dashboard.php"><img alt="" src="assets/Asymmetrical Twin Leaf Logo.webp"/><span class="sidebar-brand">CAFE JUANA</span></a></div><nav class="sidebar-links"><a class="nav-item" data-nav-name="Dashboard" href="dashboard.php" title="Dashboard"><svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"></path></svg><span class="nav-label">Dashboard</span></a><a class="nav-item" data-nav-name="Customers" href="customer-management.php" title="Customers"><svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"></path></svg><span class="nav-label">Customers</span></a><a aria-current="page" class="nav-item active" data-nav-name="Purchases &amp; Stamps" href="purchase-transactions.php" title="Purchases &amp; Stamps"><svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20"><path d="M10 2v2M14 2v2M4 7h14v8a6 6 0 0 1-6 6h-2a6 6 0 0 1-6-6zM18 8h2a3 3 0 0 1 0 6h-2M2 22h20"></path></svg><span class="nav-label">Purchases &amp; Stamps</span></a><a class="nav-item" data-nav-name="Rewards &amp; Redemptions" href="reward-catalog.php" title="Rewards &amp; Redemptions"><svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20"><rect height="13" rx="2" width="18" x="3" y="8"></rect><path d="M12 8v13M3 12h18M12 8H7.5a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8zm0 0h4.5a2.5 2.5 0 0 0 0-5C13 3 12 8 12 8z"></path></svg><span class="nav-label">Rewards &amp; Redemptions</span></a><a class="nav-item" data-nav-name="Promotions &amp; Events" href="promotional-offers.php" title="Promotions &amp; Events"><svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20"><rect height="16" rx="2" width="18" x="3" y="5"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h2v2H8z"></path></svg><span class="nav-label">Promotions &amp; Events</span></a><a class="nav-item" data-nav-name="Reports &amp; Analytics" href="customer-reports.php" title="Reports &amp; Analytics"><svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20"><path d="M3 21h18M5 19v-5h4v5M11 19V9h4v10M17 19V4h4v15"></path></svg><span class="nav-label">Reports &amp; Analytics</span></a><div class="nav-divider"></div><a class="nav-item" data-nav-name="Account Settings" href="account-settings.php" title="Account Settings"><svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20"><circle cx="12" cy="12" r="3"></circle><path d="m19.4 15 1.4 1.1-2.1 3.7-1.7-.6a8 8 0 0 1-2 1.2l-.3 1.8h-4.3l-.3-1.8a8 8 0 0 1-2-1.2l-1.7.6-2.1-3.7L5.7 15a8 8 0 0 1 0-2l-1.4-1.1 2.1-3.7 1.7.6a8 8 0 0 1 2-1.2l.3-1.8h4.3l.3 1.8a8 8 0 0 1 2 1.2l1.7-.6 2.1 3.7L19.4 13a8 8 0 0 1 0 2z"></path></svg><span class="nav-label">Account Settings</span></a><a class="nav-item" data-nav-name="Log Out" href="login.php" title="Log Out"><svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20"><path d="M10 17l5-5-5-5M15 12H3M13 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"></path></svg><span class="nav-label">Log out</span></a></nav><img alt="" class="sidebar-foliage" src="assets/Elegant Greenery and Gold Botanical Corner.webp"/></aside><div class="admin-workspace"><header class="topbar"><a class="top-brand" href="dashboard.php"><img alt="" src="assets/White and Evergreen Leaf Emblems.webp"/><span><strong>Cafe Juana</strong><small>J U A N A  R E W A R D S</small></span></a><div class="top-search"><svg aria-hidden="true" class="icon" fill="none" height="17" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="17"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path></svg><input aria-label="Search" autocomplete="off" id="global-search" placeholder="Search customers, rewards, purchases, and more..." type="search"/></div><div class="top-actions"><div class="popover-wrap"><button aria-label="Notifications" class="top-icon bell-btn" id="bell-button"><svg aria-hidden="true" class="icon" fill="none" height="19" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="19"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"></path></svg><b class="notif-dot"></b></button><div class="popover" hidden="" id="notifications-menu"><strong>Notifications</strong><p>You're all caught up.</p></div></div><div class="top-separator"></div><div class="popover-wrap"><button class="profile-button" id="profile-button"><span class="user-avatar"><svg aria-hidden="true" class="icon" fill="none" height="19" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="19"><circle cx="12" cy="8" r="4"></circle><path d="M4 21v-2a8 8 0 0 1 16 0v2"></path></svg></span><span class="profile-text"><strong>Admin User</strong><small>Cafe Juana</small></span><svg aria-hidden="true" class="chev" fill="none" height="14" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="14"><path d="m6 9 6 6 6-6"></path></svg></button><div class="popover profile-menu" hidden="" id="profile-menu"><button data-theme-toggle=""><svg aria-hidden="true" class="icon" fill="none" height="16" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="16"><path d="M20.2 15.3A9 9 0 0 1 8.7 3.8 9 9 0 1 0 20.2 15.3z"></path></svg> Toggle dark mode</button><a href="login.php"><svg aria-hidden="true" class="icon" fill="none" height="16" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="16"><path d="M10 17l5-5-5-5M15 12H3M13 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"></path></svg> Log out</a></div></div></div></header><main class="dashboard-main module-main" id="dashboard-main">
    <section class="module-titlebar">
        <div>
            <div class="eyebrow">ADMIN / LOYVERSE PURCHASES &amp; STAMPS</div>
            <h1>Purchase Transactions</h1>
            <p>View imported POS receipts, stamp credits, sync exceptions, and complete transaction histories.</p>
        </div>
        <div class="module-title-actions">
            <button class="ui-btn primary" type="button" id="sync-status-button">↻ Sync Status</button>
        </div>
    </section>

    <?php if ($errorMessage): ?>
        <div class="purchase-alert" role="alert">
            <strong>Database records unavailable.</strong> <?= h($errorMessage) ?>
        </div>
    <?php endif; ?>

    <nav aria-label="Section tabs" class="module-tabs">
        <a class="chosen" href="purchase-transactions.php">Purchase Transactions</a>
        <a href="stamp-history.php">Stamp History</a>
    </nav>

    <section class="module-stats" aria-label="Purchase summary">
        <article class="module-stat">
            <div class="stat-icon stat-icon-0">◉</div>
            <div><span class="stat-label">Purchase Transactions</span>
                <strong><?= number_format((int) $stats['purchases']) ?></strong>
                <small>All imported receipts</small></div>
        </article>
        <article class="module-stat">
            <div class="stat-icon stat-icon-1">!</div>
            <div><span class="stat-label">Transaction Exceptions</span>
                <strong><?= number_format((int) $stats['exceptions']) ?></strong>
                <small>Open sync or credit issues</small></div>
        </article>
        <article class="module-stat">
            <div class="stat-icon stat-icon-2">✦</div>
            <div><span class="stat-label">Stamps Credited</span>
                <strong><?= number_format((int) $stats['stamps']) ?></strong>
                <small>Net awarded after reversals</small></div>
        </article>
    </section>

    <section class="module-panel purchase-history-panel">
        <div class="panel-title">
            <div>
                <h2>Loyverse Transaction History</h2>
                <p>Database records from imported POS transactions. Select View to inspect sync events, exceptions and stamp entries.</p>
            </div>
        </div>
        <form class="filter-toolbar" id="transaction-filters" method="get" action="purchase-transactions.php">
            <label class="search-field">
                <span>⌕</span>
                <input name="q" type="search" value="<?= h($q) ?>" maxlength="120"
                       aria-label="Search receipts or customers" placeholder="Search receipts or customer...">
            </label>
            <select name="sync" aria-label="Filter by sync status">
                <option value="all"<?= $sync === 'all' ? ' selected' : '' ?>>All statuses</option>
                <option value="synced"<?= $sync === 'synced' ? ' selected' : '' ?>>Synced</option>
                <option value="exception"<?= $sync === 'exception' ? ' selected' : '' ?>>Sync issue</option>
                <option value="pending"<?= $sync === 'pending' ? ' selected' : '' ?>>Pending sync</option>
            </select>
            <select name="sort" aria-label="Sort transactions">
                <option value="default"<?= $sort === 'default' ? ' selected' : '' ?>>Newest first</option>
                <option value="oldest"<?= $sort === 'oldest' ? ' selected' : '' ?>>Oldest first</option>
                <option value="asc"<?= $sort === 'asc' ? ' selected' : '' ?>>Customer A–Z</option>
                <option value="desc"<?= $sort === 'desc' ? ' selected' : '' ?>>Customer Z–A</option>
            </select>
            <select name="period" aria-label="Filter by purchase date">
                <option value="30d"<?= $period === '30d' ? ' selected' : '' ?>>Last 30 days</option>
                <option value="7d"<?= $period === '7d' ? ' selected' : '' ?>>Last 7 days</option>
                <option value="year"<?= $period === 'year' ? ' selected' : '' ?>>This year</option>
                <option value="all"<?= $period === 'all' ? ' selected' : '' ?>>All time</option>
            </select>
            <button type="submit" class="ui-btn soft mini">Search</button>
        </form>

        <div class="module-table-scroll">
            <table class="module-table purchase-table">
                <thead>
                <tr>
                    <th>LOYVERSE RECEIPT</th><th>CUSTOMER</th><th>AMOUNT</th>
                    <th>STAMPS</th><th>PURCHASE DATE</th><th>PURCHASE STATUS</th>
                    <th>SYNC STATUS</th><th>DETAILS</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $syncStatus = (string) $row['sync_status'];
                    $purchaseStatus = (string) $row['purchase_status'];
                    $syncClass = $syncStatus === 'synced' ? 'positive' : ($syncStatus === 'exception' ? 'negative' : 'gold');
                    $purchaseClass = $purchaseStatus === 'completed' ? 'positive' : ($purchaseStatus === 'pending' ? 'gold' : 'negative');
                    $id = (int) $row['id'];
                    ?>
                    <tr>
                        <td><strong><?= h($row['receipt_number']) ?></strong></td>
                        <td><?= h($row['customer_name'] ?: 'Unlinked customer') ?></td>
                        <td class="purchase-nowrap"><?= h(moneyLabel($row['amount_total'], $row['currency'])) ?></td>
                        <td><strong><?= number_format((int) $row['stamps_credited']) ?></strong></td>
                        <td class="purchase-nowrap"><?= h(dateLabel($row['purchased_at'])) ?></td>
                        <td><span class="ui-status <?= $purchaseClass ?>"><?= h(ucfirst($purchaseStatus)) ?></span></td>
                        <td><span class="ui-status <?= $syncClass ?>"><?= h($syncStatus === 'exception' ? 'Sync issue' : ucfirst($syncStatus)) ?></span></td>
                        <td><button class="ui-btn <?= $syncStatus === 'exception' ? 'primary' : 'soft' ?> mini" type="button" data-show-purchase="<?= $id ?>"><?= $syncStatus === 'exception' ? 'Review' : 'View' ?></button></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?>
                    <tr><td colspan="8" class="purchase-empty">
                        <?= $errorMessage ? 'Transaction history could not be loaded.' : 'No transactions match your filters. Imported receipts will appear here.' ?>
                    </td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="purchase-pagination" aria-label="Transaction pages">
            <span>
                <?php if ($totalRows > 0): ?>
                    Showing <?= number_format(($page - 1) * $perPage + 1) ?>–<?= number_format(($page - 1) * $perPage + count($rows)) ?> of <?= number_format($totalRows) ?> transactions
                <?php else: ?>
                    Showing 0 transactions
                <?php endif; ?>
            </span>
            <div class="purchase-page-links">
                <?php if ($page > 1): ?><a href="<?= h(queryUrl(['page' => $page - 1])) ?>" class="ui-btn soft mini">Previous</a><?php endif; ?>
                <span>Page <?= number_format($page) ?> of <?= number_format($lastPage) ?></span>
                <?php if ($page < $lastPage): ?><a href="<?= h(queryUrl(['page' => $page + 1])) ?>" class="ui-btn soft mini">Next</a><?php endif; ?>
            </div>
        </div>
    </section>
</main>

<?php foreach ($rows as $row): ?>
    <?php $id = (int) $row['id']; ?>
    <template id="purchase-template-<?= $id ?>">
        <div class="purchase-detail-grid">
            <div><small>Receipt</small><strong><?= h($row['receipt_number']) ?></strong></div>
            <div><small>Customer</small><strong><?= h($row['customer_name'] ?: 'Unlinked customer') ?></strong></div>
            <div><small>Receipt ID (POS)</small><strong><?= h($row['external_id']) ?></strong></div>
            <div><small>Customer ID</small><strong><?= $row['customer_id'] !== null ? (int) $row['customer_id'] : 'Not matched' ?></strong></div>
            <div><small>Purchase Amount</small><strong><?= h(moneyLabel($row['amount_total'], $row['currency'])) ?></strong></div>
            <div><small>Current stamps from receipt</small><strong><?= number_format((int) $row['stamps_credited']) ?></strong></div>
            <div><small>Purchase Date</small><strong><?= h(dateLabel($row['purchased_at'])) ?></strong></div>
            <div><small>Last Import</small><strong><?= h(dateLabel($row['last_synced_at'])) ?></strong></div>
            <div><small>Purchase Status</small><strong><?= h(ucfirst((string) $row['purchase_status'])) ?></strong></div>
            <div><small>Sync Status</small><strong><?= h(ucfirst((string) $row['sync_status'])) ?></strong></div>
            <div><small>Source</small><strong><?= h($row['source']) ?></strong></div>
            <div><small>Database ID</small><strong>#<?= $id ?></strong></div>
        </div>
        <h3>Stamp History</h3>
        <?php if (empty($ledgerByPurchase[$id])): ?>
            <p class="purchase-muted">No stamps have been credited or reversed for this receipt.</p>
        <?php else: ?>
            <div class="purchase-activity-list">
                <?php foreach ($ledgerByPurchase[$id] as $entry): ?>
                    <div class="purchase-activity-item">
                        <strong><?= h(ucfirst($entry['entry_type'])) ?>: <?= (int) $entry['stamps_delta'] > 0 ? '+' : '' ?><?= (int) $entry['stamps_delta'] ?> stamps</strong>
                        <small><?= h(dateLabel($entry['created_at'])) ?></small>
                        <p><?= h($entry['note']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <h3>Transaction Exceptions</h3>
        <?php if (empty($exceptionsByPurchase[$id])): ?>
            <p class="purchase-muted">No recorded exceptions.</p>
        <?php else: ?>
            <div class="purchase-activity-list">
                <?php foreach ($exceptionsByPurchase[$id] as $exception): ?>
                    <div class="purchase-activity-item">
                        <strong><?= h($exception['exception_code']) ?> — <?= h(ucfirst($exception['status'])) ?></strong>
                        <small><?= h(dateLabel($exception['last_seen_at'])) ?> · <?= (int) $exception['occurrences'] ?> occurrence(s)</small>
                        <p><?= h($exception['message']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <h3>Sync and Transaction History</h3>
        <?php if (empty($eventsByPurchase[$id])): ?>
            <p class="purchase-muted">No additional events recorded.</p>
        <?php else: ?>
            <div class="purchase-activity-list">
                <?php foreach ($eventsByPurchase[$id] as $event): ?>
                    <div class="purchase-activity-item">
                        <strong><?= h(ucwords(str_replace('_', ' ', (string) $event['event_type']))) ?></strong>
                        <small><?= h(dateLabel($event['created_at'])) ?></small>
                        <p><?= h($event['description']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </template>
<?php endforeach; ?>

<dialog id="purchase-details-dialog" class="purchase-modal" aria-labelledby="purchase-modal-heading">
    <div class="purchase-modal-header">
        <h2 id="purchase-modal-heading">Transaction Details</h2>
        <button type="button" class="ui-btn soft mini" data-close-purchase>Close</button>
    </div>
    <div class="purchase-modal-scroll" id="purchase-modal-content"></div>
</dialog>

<dialog id="purchase-sync-dialog" class="purchase-modal" aria-labelledby="purchase-sync-heading">
    <div class="purchase-modal-header">
        <h2 id="purchase-sync-heading">POS Import Status</h2>
        <button type="button" class="ui-btn soft mini" data-close-purchase>Close</button>
    </div>
    <div class="purchase-modal-scroll">
        <div class="purchase-detail-grid">
            <div><small>Last Imported Receipt</small><strong><?= h(dateLabel($stats['last_sync'])) ?></strong></div>
            <div><small>Open Exceptions</small><strong><?= number_format((int) $stats['exceptions']) ?></strong></div>
            <div><small>Imported Transactions</small><strong><?= number_format((int) $stats['purchases']) ?></strong></div>
            <div><small>Database Access</small><strong><?= $loaded ? 'Available' : 'Unavailable' ?></strong></div>
        </div>
        <p class="purchase-muted">This status reflects transactions saved to the database. Clicking this button does not contact Loyverse directly. A configured POS integration must send receipts through the secure import endpoint.</p>
    </div>
</dialog>
</div></div><div class="toast" hidden="" id="toast" role="status"></div><script defer="" src="app.js"></script><script src="modules.js"></script><script>
(() => {
    // Keep filtering on the server, not on the first page of loaded table rows.
    const filters = document.getElementById('transaction-filters');
    if (filters) {
        filters.addEventListener('change', event => {
            if (event.target.matches('select')) filters.requestSubmit();
        });
    }
    const detailDialog = document.getElementById('purchase-details-dialog');
    const syncDialog = document.getElementById('purchase-sync-dialog');
    document.addEventListener('click', event => {
        const receiptButton = event.target.closest('[data-show-purchase]');
        if (receiptButton) {
            const template = document.getElementById('purchase-template-' + receiptButton.dataset.showPurchase);
            const content = document.getElementById('purchase-modal-content');
            if (template && content && detailDialog) {
                content.replaceChildren(template.content.cloneNode(true));
                detailDialog.showModal();
            }
            return;
        }
        if (event.target.closest('#sync-status-button') && syncDialog) {
            syncDialog.showModal();
            return;
        }
        const closeButton = event.target.closest('[data-close-purchase]');
        if (closeButton) closeButton.closest('dialog').close();
    });
    [detailDialog, syncDialog].forEach(dialog => {
        if (dialog) dialog.addEventListener('click', event => {
            if (event.target === dialog) dialog.close();
        });
    });
})();
</script>

</body></html>