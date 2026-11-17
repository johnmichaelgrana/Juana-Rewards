<?php
declare(strict_types=1);

// Read-only Redemptions page. No claim confirmation, cancellation, or stamp
// deduction endpoints are exposed here. Rewards are managed elsewhere.
header('Content-Type: text/html; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed. The Redemptions page is read-only.');
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// The original schema.sql uses full_name; the separate customer migration
// renames that column to username. Both table versions are supported.
function customerNameColumn(PDO $db): string
{
    $columns = $db->query('SHOW COLUMNS FROM `customers`')->fetchAll(PDO::FETCH_COLUMN, 0);
    if (!in_array('id', $columns, true)) {
        throw new RuntimeException('The customers table must contain id.');
    }
    foreach (['username', 'full_name'] as $candidate) {
        if (in_array($candidate, $columns, true)) {
            return $candidate;
        }
    }
    throw new RuntimeException('The customers table must contain username or full_name.');
}

$dbNotice = '';
$dataLoaded = false;
$stats = ['pending' => 0, 'completed' => 0, 'stamps_used' => 0];
$recent = [];

try {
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
    $db = new PDO(
        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $nameColumn = customerNameColumn($db);
    // Only completed claims count as used stamps, not pending/cancelled claims.
    $stats = $db->query("SELECT
        COALESCE(SUM(status = 'pending'), 0) AS pending,
        COALESCE(SUM(status = 'completed'), 0) AS completed,
        COALESCE(SUM(CASE WHEN status = 'completed' THEN stamps_used ELSE 0 END), 0) AS stamps_used
        FROM reward_claims")->fetch() ?: $stats;

    // Most recent activity first, with name fetched by matching customer_id to id.
    $recent = $db->query('SELECT r.id, r.customer_id,
                c.`' . $nameColumn . '` AS username,
                r.reward_name, r.stamps_used, r.status,
                COALESCE(r.completed_at, r.claimed_at) AS activity_at
            FROM reward_claims r
            LEFT JOIN customers c ON c.id = r.customer_id
            ORDER BY activity_at DESC, r.id DESC
            LIMIT 30')->fetchAll();
    $dataLoaded = true;
} catch (Throwable $error) {
    error_log('Cafe Juana redemptions read-only: ' . $error->getMessage());
    $dbNotice = 'Could not load reward data. Check that MySQL is running and the cafe_juana database contains the customers and reward_claims tables. The page can still be viewed while the database is unavailable.';
}
?>
<!DOCTYPE html>
<html lang="en">
 <head>
  <meta charset="utf-8"/>
  <meta content="width=device-width,initial-scale=1" name="viewport"/>
  <meta content="light dark" name="color-scheme"/>
  <title>
   Reward Redemptions — Cafe Juana SalesMate
  </title>
  <link href="https://fonts.googleapis.com" rel="preconnect"/>
  <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=Manrope:wght@400;500;600;700&amp;family=Playfair+Display:wght@400;500;600;700&amp;display=swap" rel="stylesheet"/>
  <link href="styles.css" rel="stylesheet"/>
  <style>
   /* Read-only redemption history: existing styling comes from styles.css. */
   .redemption-notice {
     padding: 12px 16px;
     border-radius: 10px;
     margin: 12px 0 18px;
     background: #fff0e9;
     color: #963b26;
     font-size: 14px;
   }
   .redemption-muted {
     color: var(--admin-muted, #697b70);
     font-size: 13px;
   }
   .redemption-table-empty {
     text-align: center;
     padding: 30px 12px;
   }
   .redemption-history-panel .module-table td {
     vertical-align: middle;
   }
  </style>
 </head>
 <body class="admin-body">
  <div class="admin-shell sidebar-closed" data-state="reward-redemptions">
   <aside aria-label="Admin sidebar" class="sidebar is-closed" id="sidebar">
    <div class="sidebar-top">
     <a aria-label="Cafe Juana Dashboard" class="sidebar-logo" href="dashboard.php">
      <img alt="" src="assets/Asymmetrical Twin Leaf Logo.webp"/>
      <span class="sidebar-brand">
       CAFE JUANA
      </span>
     </a>
    </div>
    <nav class="sidebar-links">
     <a class="nav-item" data-nav-name="Dashboard" href="dashboard.php" title="Dashboard">
      <svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20">
       <path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z">
       </path>
      </svg>
      <span class="nav-label">
       Dashboard
      </span>
     </a>
     <a class="nav-item" data-nav-name="Customers" href="customer-management.php" title="Customers">
      <svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20">
       <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2">
       </path>
       <circle cx="9" cy="7" r="4">
       </circle>
       <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75">
       </path>
      </svg>
      <span class="nav-label">
       Customers
      </span>
     </a>
     <a class="nav-item" data-nav-name="Purchases &amp; Stamps" href="purchase-transactions.php" title="Purchases &amp; Stamps">
      <svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20">
       <path d="M10 2v2M14 2v2M4 7h14v8a6 6 0 0 1-6 6h-2a6 6 0 0 1-6-6zM18 8h2a3 3 0 0 1 0 6h-2M2 22h20">
       </path>
      </svg>
      <span class="nav-label">
       Purchases &amp; Stamps
      </span>
     </a>
     <a aria-current="page" class="nav-item active" data-nav-name="Rewards &amp; Redemptions" href="reward-catalog.php" title="Rewards &amp; Redemptions">
      <svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20">
       <rect height="13" rx="2" width="18" x="3" y="8">
       </rect>
       <path d="M12 8v13M3 12h18M12 8H7.5a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8zm0 0h4.5a2.5 2.5 0 0 0 0-5C13 3 12 8 12 8z">
       </path>
      </svg>
      <span class="nav-label">
       Rewards &amp; Redemptions
      </span>
     </a>
     <a class="nav-item" data-nav-name="Promotions &amp; Events" href="promotional-offers.php" title="Promotions &amp; Events">
      <svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20">
       <rect height="16" rx="2" width="18" x="3" y="5">
       </rect>
       <path d="M16 3v4M8 3v4M3 10h18M8 14h2v2H8z">
       </path>
      </svg>
      <span class="nav-label">
       Promotions &amp; Events
      </span>
     </a>
     <a class="nav-item" data-nav-name="Reports &amp; Analytics" href="customer-reports.php" title="Reports &amp; Analytics">
      <svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20">
       <path d="M3 21h18M5 19v-5h4v5M11 19V9h4v10M17 19V4h4v15">
       </path>
      </svg>
      <span class="nav-label">
       Reports &amp; Analytics
      </span>
     </a>
     <div class="nav-divider">
     </div>
     <a class="nav-item" data-nav-name="Account Settings" href="account-settings.php" title="Account Settings">
      <svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20">
       <circle cx="12" cy="12" r="3">
       </circle>
       <path d="m19.4 15 1.4 1.1-2.1 3.7-1.7-.6a8 8 0 0 1-2 1.2l-.3 1.8h-4.3l-.3-1.8a8 8 0 0 1-2-1.2l-1.7.6-2.1-3.7L5.7 15a8 8 0 0 1 0-2l-1.4-1.1 2.1-3.7 1.7.6a8 8 0 0 1 2-1.2l.3-1.8h4.3l.3 1.8a8 8 0 0 1 2 1.2l1.7-.6 2.1 3.7L19.4 13a8 8 0 0 1 0 2z">
       </path>
      </svg>
      <span class="nav-label">
       Account Settings
      </span>
     </a>
     <a class="nav-item" data-nav-name="Log Out" href="login.php" title="Log Out">
      <svg aria-hidden="true" class="icon" fill="none" height="20" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="20">
       <path d="M10 17l5-5-5-5M15 12H3M13 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6">
       </path>
      </svg>
      <span class="nav-label">
       Log out
      </span>
     </a>
    </nav>
    <img alt="" class="sidebar-foliage" src="assets/Elegant Greenery and Gold Botanical Corner.webp"/>
   </aside>
   <div class="admin-workspace">
    <header class="topbar">
     <a class="top-brand" href="dashboard.php">
      <img alt="" src="assets/White and Evergreen Leaf Emblems.webp"/>
      <span>
       <strong>
        Cafe Juana
       </strong>
       <small>
        S A L E S M A T E
       </small>
      </span>
     </a>
     <div class="top-search">
      <svg aria-hidden="true" class="icon" fill="none" height="17" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="17">
       <circle cx="11" cy="11" r="7">
       </circle>
       <path d="m20 20-4-4">
       </path>
      </svg>
      <input aria-label="Search" autocomplete="off" id="global-search" placeholder="Search customers, rewards, purchases, and more..." type="search"/>
     </div>
     <div class="top-actions">
      <div class="popover-wrap">
       <button aria-label="Notifications" class="top-icon bell-btn" id="bell-button">
        <svg aria-hidden="true" class="icon" fill="none" height="19" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="19">
         <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4">
         </path>
        </svg>
        <b class="notif-dot">
        </b>
       </button>
       <div class="popover" hidden="" id="notifications-menu">
        <strong>
         Notifications
        </strong>
        <p>
         You're all caught up.
        </p>
       </div>
      </div>
      <div class="top-separator">
      </div>
      <div class="popover-wrap">
       <button class="profile-button" id="profile-button">
        <span class="user-avatar">
         <svg aria-hidden="true" class="icon" fill="none" height="19" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="19">
          <circle cx="12" cy="8" r="4">
          </circle>
          <path d="M4 21v-2a8 8 0 0 1 16 0v2">
          </path>
         </svg>
        </span>
        <span class="profile-text">
         <strong>
          Admin User
         </strong>
         <small>
          Cafe Juana
         </small>
        </span>
        <svg aria-hidden="true" class="chev" fill="none" height="14" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="14">
         <path d="m6 9 6 6 6-6">
         </path>
        </svg>
       </button>
       <div class="popover profile-menu" hidden="" id="profile-menu">
        <button data-theme-toggle="">
         <svg aria-hidden="true" class="icon" fill="none" height="16" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="16">
          <path d="M20.2 15.3A9 9 0 0 1 8.7 3.8 9 9 0 1 0 20.2 15.3z">
          </path>
         </svg>
         Toggle dark mode
        </button>
        <a href="login.php">
         <svg aria-hidden="true" class="icon" fill="none" height="16" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewbox="0 0 24 24" width="16">
          <path d="M10 17l5-5-5-5M15 12H3M13 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6">
          </path>
         </svg>
         Log out
        </a>
       </div>
      </div>
     </div>
    </header>
    <main class="dashboard-main module-main" id="dashboard-main">
     <section class="module-titlebar">
      <div>
       <div class="eyebrow">
        ADMIN / REWARDS &amp; REDEMPTIONS
       </div>
       <h1>
        Reward Redemptions
       </h1>
       <p>
        View customer reward claims, redemption statuses, and stamps used.
       </p>
      </div>
      <div class="module-title-actions">
      </div>
     </section>
     <?php if ($dbNotice !== ''): ?>
     <p class="redemption-notice" role="alert"><?= e($dbNotice) ?></p>
     <?php endif; ?>

     <nav aria-label="Section tabs" class="module-tabs">
      <a class="" href="reward-catalog.php">
       Reward Catalog
      </a>
      <a class="chosen" href="redemptions.php">
       Redemptions
      </a>
     </nav>
     <section class="module-stats">
  <article class="module-stat">
    <div class="stat-icon stat-icon-0">◉</div>
    <div><span class="stat-label">Pending Reviews</span>
      <strong><?= $dataLoaded ? number_format((int) ($stats['pending'] ?? 0)) : '—' ?></strong>
      <small>Claims awaiting fulfillment</small></div>
  </article>
  <article class="module-stat">
    <div class="stat-icon stat-icon-1">✓</div>
    <div><span class="stat-label">Completed Claims</span>
      <strong><?= $dataLoaded ? number_format((int) ($stats['completed'] ?? 0)) : '—' ?></strong>
      <small>Successfully fulfilled</small></div>
  </article>
  <article class="module-stat">
    <div class="stat-icon stat-icon-2">✦</div>
    <div><span class="stat-label">All-time Stamps Used</span>
      <strong><?= $dataLoaded ? number_format((int) ($stats['stamps_used'] ?? 0)) : '—' ?></strong>
      <small>Completed reward redemptions only</small></div>
  </article>
</section>

     <section class="module-panel redemption-history-panel">
    <div class="panel-title">
      <div><h2>Recent Redemption Activity</h2>
        <p>Latest 30 claims, ordered by the most recent redemption activity.</p></div>
    </div>
    <div class="module-table-scroll">
      <table class="module-table">
        <thead><tr><th>CUSTOMER</th><th>REWARD</th><th>STAMPS</th><th>STATUS</th><th>ACTIVITY DATE</th></tr></thead>
        <tbody>
          <?php foreach ($recent as $claim): ?>
            <?php
              $status = (string) $claim['status'];
              $badge = $status === 'completed' ? 'positive' : ($status === 'pending' ? 'gold' : 'negative');
              $username = $claim['username'] !== null && $claim['username'] !== ''
                ? (string) $claim['username'] : 'Customer #' . $claim['customer_id'];
            ?>
            <tr>
              <td><?= e($username) ?></td>
              <td><?= e($claim['reward_name']) ?></td>
              <td><?= number_format((int) $claim['stamps_used']) ?></td>
              <td><span class="ui-status <?= e($badge) ?>"><?= e(ucfirst($status)) ?></span></td>
              <td><?= e(date('M j, Y g:i A', strtotime((string) $claim['activity_at']))) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($recent === []): ?>
            <tr><td colspan="5" class="redemption-table-empty">No redemptions recorded yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <p class="redemption-muted">Stamps are counted as used once a claim is completed.</p>
  </section>

    </main>
   </div>
  </div>
  <div class="toast" hidden="" id="toast" role="status">
  </div>
  <script defer="" src="app.js">
  </script>
  <script src="modules.js">
  </script>
 </body>
</html>
