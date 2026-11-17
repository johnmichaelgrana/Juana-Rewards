<?php
declare(strict_types=1);

// Keep this file beside styles.css, app.js, modules.js, and the assets folder.
// XAMPP defaults work for a local MySQL installation; override with DB_* environment variables.
session_start();
header('Content-Type: text/html; charset=utf-8');

function e(mixed $value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function validLength(string $value, int $max): bool {
    return (function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value)) <= $max;
}

if (empty($_SESSION['reward_csrf'])) {
    $_SESSION['reward_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['reward_csrf'];
$dbError = '';
$formError = '';
$rewards = [];
$reopenForm = false;
$posted = [];
$pdo = null;

try {
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $user = getenv('DB_USER') ?: 'root';
    $password = getenv('DB_PASSWORD');
    $password = $password === false ? '' : $password;
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname=cafe_juana;charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $exception) {
    error_log('Cafe Juana reward catalog database connection: ' . $exception->getMessage());
    $dbError = 'Database connection failed. Ensure MySQL is running, the cafe_juana database exists, and the DB credentials are correct.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reopenForm = true;
    $posted = [
        'reward_id' => trim((string) ($_POST['reward_id'] ?? '')),
        'name' => trim((string) ($_POST['name'] ?? '')),
        'description' => trim((string) ($_POST['description'] ?? '')),
        'category' => trim((string) ($_POST['category'] ?? '')),
        'stamps_required' => trim((string) ($_POST['stamps_required'] ?? '')),
        'status' => trim((string) ($_POST['status'] ?? '')),
        'icon' => trim((string) ($_POST['icon'] ?? '')),
    ];

    if (!hash_equals($csrfToken, (string) ($_POST['csrf_token'] ?? ''))) {
        $formError = 'The form expired. Refresh this page and try again.';
    } elseif (($_POST['action'] ?? '') !== 'save_reward') {
        $formError = 'Invalid request.';
    } elseif ($dbError !== '' || $pdo === null) {
        $formError = 'Cannot save a reward until the database connection is working.';
    } else {
        $rewardId = $posted['reward_id'] === '' ? null : filter_var($posted['reward_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $stamps = filter_var($posted['stamps_required'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
        if ($posted['reward_id'] !== '' && $rewardId === false) {
            $formError = 'Invalid reward ID.';
        } elseif ($posted['name'] === '' || !validLength($posted['name'], 120)) {
            $formError = 'Reward name must be between 1 and 120 characters.';
        } elseif (!validLength($posted['description'], 500)) {
            $formError = 'Description cannot exceed 500 characters.';
        } elseif ($posted['category'] === '' || !validLength($posted['category'], 60)) {
            $formError = 'Category must be between 1 and 60 characters.';
        } elseif ($stamps === false) {
            $formError = 'Required stamps must be a whole number between 1 and 1,000,000.';
        } elseif (!in_array($posted['status'], ['available', 'limited', 'unavailable'], true)) {
            $formError = 'Choose a valid availability status.';
        } elseif (!validLength($posted['icon'], 24)) {
            $formError = 'The icon is too long.';
        } else {
            try {
                $values = [
                    'name' => $posted['name'],
                    'description' => $posted['description'],
                    'category' => $posted['category'],
                    'stamps_required' => $stamps,
                    'status' => $posted['status'],
                    'icon' => $posted['icon'] !== '' ? $posted['icon'] : '🎁',
                ];
                if ($rewardId === null) {
                    $statement = $pdo->prepare('INSERT INTO rewards (name, description, category, stamps_required, status, icon) VALUES (:name, :description, :category, :stamps_required, :status, :icon)');
                    $statement->execute($values);
                    $savedAction = 'added';
                } else {
                    $statement = $pdo->prepare('UPDATE rewards SET name = :name, description = :description, category = :category, stamps_required = :stamps_required, status = :status, icon = :icon WHERE reward_id = :reward_id');
                    $statement->execute($values + ['reward_id' => $rewardId]);
                    // A no-change update can affect zero rows; check that the ID exists.
                    $check = $pdo->prepare('SELECT reward_id FROM rewards WHERE reward_id = :reward_id');
                    $check->execute(['reward_id' => $rewardId]);
                    if (!$check->fetch()) {
                        throw new RuntimeException('Reward no longer exists. Refresh the page.');
                    }
                    $savedAction = 'updated';
                }
                header('Location: reward-catalog.php?saved=' . $savedAction, true, 303);
                exit;
            } catch (Throwable $exception) {
                error_log('Cafe Juana reward catalog save: ' . $exception->getMessage());
                $formError = $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'Unable to save the reward. Check that the rewards table exists and try again.';
            }
        }
    }
}

if ($pdo !== null) {
    try {
        $rewards = $pdo->query('SELECT reward_id, name, description, category, stamps_required, status, icon, created_at FROM rewards ORDER BY created_at DESC, reward_id DESC')->fetchAll();
    } catch (PDOException $exception) {
        error_log('Cafe Juana reward catalog read: ' . $exception->getMessage());
        $dbError = 'Unable to load rewards. Import cafe_juana_rewards.sql to create the rewards table.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="utf-8"/>
    <meta content="width=device-width,initial-scale=1" name="viewport"/>
    <meta content="light dark" name="color-scheme"/>
    <title>Reward Catalog — Cafe Juana SalesMate</title>
    <link href="https://fonts.googleapis.com" rel="preconnect"/>
    <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/>
    <link
      href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=Manrope:wght@400;500;600;700&amp;family=Playfair+Display:wght@400;500;600;700&amp;display=swap"
      rel="stylesheet"/>
    <link href="styles.css" rel="stylesheet"/>
    <style>
      /* Reward management only: preserves the rest of the existing Cafe Juana UI. */
      .reward-notice {
        padding:12px 16px;
        border-radius:10px;
        margin:12px 0;
        background:#e5f3e8;
        color:#16472d;
        font-size:14px
      }

      .reward-notice-error {
        background:#fff0e9;
        color:#923e24
      }

      .reward-empty {
        margin:28px 0;
        color:var(--admin-muted,#778379);
        text-align:center;
        font-size:14px
      }

      .reward-editor {
        border:1px solid var(--admin-line,#e1e5dc);
        border-radius:18px;
        background:var(--pane,#fffdf9);
        color:var(--admin-text,#172d21);
        width:min(480px,calc(100vw - 32px));
        max-height:calc(100vh - 36px);
        padding:0;
        box-shadow:0 20px 70px rgba(0,0,0,.22);
        overflow:auto
      }

      .reward-editor::backdrop {
        background:rgba(14,35,23,.58)
      }

      .reward-editor-header {
        padding:22px 24px 14px;
        border-bottom:1px solid var(--admin-line,#e8e7de);
        display:flex;
        align-items:flex-start;
        justify-content:space-between;
        gap:12px
      }

      .reward-editor-header h2 {
        margin:0 0 4px;
        font-size:21px;
        color:inherit
      }

      .reward-editor-header p {
        margin:0;
        color:var(--admin-muted,#788279);
        font-size:13px
      }

      .reward-close {
        border:0;
        background:transparent;
        color:inherit;
        font-size:25px;
        cursor:pointer;
        line-height:1
      }

      .reward-form-body {
        padding:18px 24px 10px;
        display:flex;
        flex-direction:column;
        gap:13px
      }

      .reward-field {
        display:flex;
        flex-direction:column;
        gap:5px;
        min-width:0
      }

      .reward-field label {
        font-weight:650;
        font-size:13px
      }

      .reward-field input,.reward-field textarea,.reward-field select {
        font:inherit;
        color:inherit;
        background:var(--card,#fff);
        border:1px solid var(--admin-line,#d7dcd1);
        border-radius:9px;
        padding:10px 11px;
        box-sizing:border-box;
        width:100%;
        min-width:0
      }

      .reward-field textarea {
        resize:vertical;
        min-height:66px
      }

      .reward-field input:focus,.reward-field textarea:focus,.reward-field select:focus {
        outline:2px solid #207a51;
        outline-offset:1px
      }

      .reward-form-cols {
        display:grid;
        grid-template-columns:1fr 1fr;
        gap:12px
      }

      .reward-form-footer {
        display:flex;
        justify-content:flex-end;
        gap:10px;
        padding:16px 24px 22px
      }

      .reward-form-error {
        margin:12px 24px 0;
        padding:11px;
        background:#fff0e9;
        color:#923e24;
        border-radius:8px;
        font-size:13px
      }

      @media(max-width:520px) {
        .reward-form-cols {
          grid-template-columns:1fr
        }
      }
    </style>
  </head>
  <body class="admin-body">
    <div class="admin-shell sidebar-closed" data-state="reward-catalog">
      <aside aria-label="Admin sidebar" class="sidebar is-closed" id="sidebar">
        <div class="sidebar-top">
          <a aria-label="Cafe Juana Dashboard" class="sidebar-logo" href="dashboard.php">
            <img alt="" src="assets/Asymmetrical Twin Leaf Logo.webp"/>
            <span class="sidebar-brand">CAFE JUANA</span>
          </a>
        </div>
        <nav class="sidebar-links">
          <a class="nav-item" data-nav-name="Dashboard" href="dashboard.php" title="Dashboard">
            <svg
              aria-hidden="true"
              class="icon"
              fill="none"
              height="20"
              stroke="currentColor"
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="1.8"
              viewbox="0 0 24 24"
              width="20">
              <path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z">
              </path>
            </svg>
            <span class="nav-label">Dashboard</span>
          </a>
          <a class="nav-item" data-nav-name="Customers" href="customer-management.php" title="Customers">
            <svg
              aria-hidden="true"
              class="icon"
              fill="none"
              height="20"
              stroke="currentColor"
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="1.8"
              viewbox="0 0 24 24"
              width="20">
              <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2">
              </path>
              <circle cx="9" cy="7" r="4">
              </circle>
              <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75">
              </path>
            </svg>
            <span class="nav-label">Customers</span>
          </a>
          <a class="nav-item" data-nav-name="Purchases &amp; Stamps" href="purchase-transactions.php" title="Purchases &amp; Stamps">
            <svg
              aria-hidden="true"
              class="icon"
              fill="none"
              height="20"
              stroke="currentColor"
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="1.8"
              viewbox="0 0 24 24"
              width="20">
              <path d="M10 2v2M14 2v2M4 7h14v8a6 6 0 0 1-6 6h-2a6 6 0 0 1-6-6zM18 8h2a3 3 0 0 1 0 6h-2M2 22h20">
              </path>
            </svg>
            <span class="nav-label">Purchases &amp; Stamps</span>
          </a>
          <a
            aria-current="page"
            class="nav-item active"
            data-nav-name="Rewards &amp; Redemptions"
            href="reward-catalog.php"
            title="Rewards &amp; Redemptions">
            <svg
              aria-hidden="true"
              class="icon"
              fill="none"
              height="20"
              stroke="currentColor"
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="1.8"
              viewbox="0 0 24 24"
              width="20">
              <rect height="13" rx="2" width="18" x="3" y="8">
              </rect>
              <path d="M12 8v13M3 12h18M12 8H7.5a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8zm0 0h4.5a2.5 2.5 0 0 0 0-5C13 3 12 8 12 8z">
              </path>
            </svg>
            <span class="nav-label">Rewards &amp; Redemptions</span>
          </a>
          <a class="nav-item" data-nav-name="Promotions &amp; Events" href="promotional-offers.php" title="Promotions &amp; Events">
            <svg
              aria-hidden="true"
              class="icon"
              fill="none"
              height="20"
              stroke="currentColor"
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="1.8"
              viewbox="0 0 24 24"
              width="20">
              <rect height="16" rx="2" width="18" x="3" y="5">
              </rect>
              <path d="M16 3v4M8 3v4M3 10h18M8 14h2v2H8z">
              </path>
            </svg>
            <span class="nav-label">Promotions &amp; Events</span>
          </a>
          <a class="nav-item" data-nav-name="Reports &amp; Analytics" href="customer-reports.php" title="Reports &amp; Analytics">
            <svg
              aria-hidden="true"
              class="icon"
              fill="none"
              height="20"
              stroke="currentColor"
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="1.8"
              viewbox="0 0 24 24"
              width="20">
              <path d="M3 21h18M5 19v-5h4v5M11 19V9h4v10M17 19V4h4v15">
              </path>
            </svg>
            <span class="nav-label">Reports &amp; Analytics</span>
          </a>
          <div class="nav-divider">
          </div>
          <a class="nav-item" data-nav-name="Account Settings" href="account-settings.php" title="Account Settings">
            <svg
              aria-hidden="true"
              class="icon"
              fill="none"
              height="20"
              stroke="currentColor"
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="1.8"
              viewbox="0 0 24 24"
              width="20">
              <circle cx="12" cy="12" r="3">
              </circle>
              <path d="m19.4 15 1.4 1.1-2.1 3.7-1.7-.6a8 8 0 0 1-2 1.2l-.3 1.8h-4.3l-.3-1.8a8 8 0 0 1-2-1.2l-1.7.6-2.1-3.7L5.7 15a8 8 0 0 1 0-2l-1.4-1.1 2.1-3.7 1.7.6a8 8 0 0 1 2-1.2l.3-1.8h4.3l.3 1.8a8 8 0 0 1 2 1.2l1.7-.6 2.1 3.7L19.4 13a8 8 0 0 1 0 2z">
              </path>
            </svg>
            <span class="nav-label">Account Settings</span>
          </a>
          <a class="nav-item" data-nav-name="Log Out" href="login.php" title="Log Out">
            <svg
              aria-hidden="true"
              class="icon"
              fill="none"
              height="20"
              stroke="currentColor"
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="1.8"
              viewbox="0 0 24 24"
              width="20">
              <path d="M10 17l5-5-5-5M15 12H3M13 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6">
              </path>
            </svg>
            <span class="nav-label">Log out</span>
          </a>
        </nav>
        <img alt="" class="sidebar-foliage" src="assets/Elegant Greenery and Gold Botanical Corner.webp"/>
      </aside>
      <div class="admin-workspace">
        <header class="topbar">
          <a class="top-brand" href="dashboard.php">
            <img alt="" src="assets/White and Evergreen Leaf Emblems.webp"/>
            <span>
              <strong>Cafe Juana</strong>
              <small>S A L E S M A T E</small>
            </span>
          </a>
          <div class="top-search">
            <svg
              aria-hidden="true"
              class="icon"
              fill="none"
              height="17"
              stroke="currentColor"
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="1.8"
              viewbox="0 0 24 24"
              width="17">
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
                <svg
                  aria-hidden="true"
                  class="icon"
                  fill="none"
                  height="19"
                  stroke="currentColor"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="1.8"
                  viewbox="0 0 24 24"
                  width="19">
                  <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4">
                  </path>
                </svg>
                <b class="notif-dot">
                </b>
              </button>
              <div class="popover" hidden="" id="notifications-menu">
                <strong>Notifications</strong>
                <p>You're all caught up.</p>
              </div>
            </div>
            <div class="top-separator">
            </div>
            <div class="popover-wrap">
              <button class="profile-button" id="profile-button">
                <span class="user-avatar">
                  <svg
                    aria-hidden="true"
                    class="icon"
                    fill="none"
                    height="19"
                    stroke="currentColor"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="1.8"
                    viewbox="0 0 24 24"
                    width="19">
                    <circle cx="12" cy="8" r="4">
                    </circle>
                    <path d="M4 21v-2a8 8 0 0 1 16 0v2">
                    </path>
                  </svg>
                </span>
                <span class="profile-text">
                  <strong>Admin User</strong>
                  <small>Cafe Juana</small>
                </span>
                <svg
                  aria-hidden="true"
                  class="chev"
                  fill="none"
                  height="14"
                  stroke="currentColor"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="1.8"
                  viewbox="0 0 24 24"
                  width="14">
                  <path d="m6 9 6 6 6-6">
                  </path>
                </svg>
              </button>
              <div class="popover profile-menu" hidden="" id="profile-menu">
                <button data-theme-toggle="">
                  <svg
                    aria-hidden="true"
                    class="icon"
                    fill="none"
                    height="16"
                    stroke="currentColor"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="1.8"
                    viewbox="0 0 24 24"
                    width="16">
                    <path d="M20.2 15.3A9 9 0 0 1 8.7 3.8 9 9 0 1 0 20.2 15.3z">
                    </path>
                  </svg>
                  Toggle dark mode
                </button>
                <a href="login.php">
                  <svg
                    aria-hidden="true"
                    class="icon"
                    fill="none"
                    height="16"
                    stroke="currentColor"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="1.8"
                    viewbox="0 0 24 24"
                    width="16">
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
              <div class="eyebrow">ADMIN / REWARDS &amp; REDEMPTIONS</div>
              <h1>Reward Catalog</h1>
              <p>Manage reward offerings, stamp requirements, and availability.</p>
            </div>
            <div class="module-title-actions">
              <button class="ui-btn primary" data-reward-add type="button">+ Add Reward</button>
            </div>
          </section>
          <nav aria-label="Section tabs" class="module-tabs">
            <a class="chosen" href="reward-catalog.php">Reward Catalog</a>
            <a class="" href="redemptions.php">Redemptions</a>
          </nav>
          <div class="filter-toolbar">
            <label class="search-field">
              <span>⌕</span>
              <input aria-label="Filter records" id="reward-search" placeholder="Search rewards by name or category..." type="search"/>
            </label>
            <select aria-label="Filter by status" id="reward-status-filter">
              <option value="all">All statuses</option>
              <option value="available">Available</option>
              <option value="limited">Limited</option>
              <option value="unavailable">Unavailable</option>
            </select>
            <select aria-label="Sort records" id="reward-sort">
              <option value="default">Newest first</option>
              <option value="oldest">Oldest first</option>
              <option value="asc">Name A–Z</option>
              <option value="desc">Name Z–A</option>
            </select>
          </div>
          <?php if ($dbError !== ''): ?>
            <div class="reward-notice reward-notice-error" role="alert">
              <?= e($dbError) ?>
            </div>
          <?php endif; ?>
          <?php if (isset($_GET['saved']) && in_array($_GET['saved'], ['added', 'updated'], true)): ?>
            <div class="reward-notice reward-notice-success" role="status">
              Reward
              <?= $_GET['saved'] === 'added' ? 'added' : 'updated' ?>
              successfully.
            </div>
          <?php endif; ?>
          <div class="reward-grid" id="reward-grid">
            <?php foreach ($rewards as $index => $reward):
                $status = in_array($reward['status'], ['available', 'limited', 'unavailable'], true) ? $reward['status'] : 'unavailable';
                $statusLabel = ucfirst($status);
                $statusStyle = ['available' => 'positive', 'limited' => 'gold', 'unavailable' => 'negative'][$status];
            ?>
              <article
                class="reward-tile"
                data-reward-row
                data-name="<?= e($reward['name']) ?>"
                data-search="<?= e($reward['name'] . ' ' . $reward['category'] . ' ' . $reward['description']) ?>"
                data-status="<?= e($status) ?>"
                data-created="<?= e(strtotime($reward['created_at']) ?: 0) ?>"
                data-id="<?= (int) $reward['reward_id'] ?>">
                <div class="reward-top">
                  <span class="reward-emoji reward-em-<?= $index % 4 ?>">
                    <?= e($reward['icon'] ?: '🎁') ?>
                  </span>
                  <div class="reward-descriptor">
                    <h3>
                      <?= e($reward['name']) ?>
                    </h3>
                    <p>
                      <?= e($reward['description']) ?>
                    </p>
                    <span class="ui-status <?= e($statusStyle) ?>">
                      <?= e($statusLabel) ?>
                    </span>
                  </div>
                </div>
                <footer>
                  <div>
                    <small>REQUIRED STAMPS</small>
                    <strong>
                      <?= (int) $reward['stamps_required'] ?>
                      stamps
                    </strong>
                  </div>
                  <button
                    class="ui-btn primary mini"
                    type="button"
                    data-reward-edit
                    data-id="<?= (int) $reward['reward_id'] ?>"
                    data-name="<?= e($reward['name']) ?>"
                    data-description="<?= e($reward['description']) ?>"
                    data-category="<?= e($reward['category']) ?>"
                    data-stamps="<?= (int) $reward['stamps_required'] ?>"
                    data-status="<?= e($status) ?>"
                    data-icon="<?= e($reward['icon']) ?>">
                    Edit Reward
                  </button>
                </footer>
              </article>
            <?php endforeach; ?>
          </div>
          <p class="module-caption" id="reward-count">Showing <?= count($rewards) ?> reward<?= count($rewards) === 1 ? '' : 's' ?> from the database.</p>
          <p class="reward-empty" id="reward-empty" <?= count($rewards) ? 'hidden' : '' ?>>
            <?= $dbError !== '' ? 'Rewards could not be loaded.' : 'No rewards found. Click + Add Reward to create your first one.' ?>
          </p>
        </main>
      </div>
    </div>
    <dialog id="reward-editor" class="reward-editor" aria-labelledby="reward-editor-title">
      <form id="reward-form" method="post" action="reward-catalog.php">
        <input type="hidden" name="action" value="save_reward">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="reward_id" id="reward-id" value="<?= e($posted['reward_id'] ?? '') ?>">
        <div class="reward-editor-header">
          <div>
            <h2 id="reward-editor-title">Add Reward</h2>
            <p>Set the reward details and number of stamps needed.</p>
          </div>
          <button class="reward-close" type="button" data-reward-close aria-label="Close form">&times;</button>
        </div>
        <?php if ($formError !== ''): ?>
          <div class="reward-form-error" role="alert">
            <?= e($formError) ?>
          </div>
        <?php endif; ?>
        <div class="reward-form-body">
          <div class="reward-field">
            <label for="reward-name">Reward name *</label>
            <input
              type="text"
              id="reward-name"
              name="name"
              maxlength="120"
              required
              placeholder="e.g. Free Brewed Coffee"
              value="<?= e($posted['name'] ?? '') ?>">
          </div>
          <div class="reward-field">
            <label for="reward-description">Description</label>
            <textarea id="reward-description" name="description" maxlength="500" rows="3" placeholder="Describe what the customer receives"><?= e($posted['description'] ?? '') ?></textarea>
          </div>
          <div class="reward-form-cols">
            <div class="reward-field">
              <label for="reward-category">Category *</label>
              <input
                type="text"
                id="reward-category"
                name="category"
                maxlength="60"
                required
                placeholder="Coffee, Pastry, etc."
                value="<?= e($posted['category'] ?? '') ?>">
            </div>
            <div class="reward-field">
              <label for="reward-stamps">Required stamps *</label>
              <input
                type="number"
                id="reward-stamps"
                name="stamps_required"
                min="1"
                max="1000000"
                step="1"
                required
                placeholder="10"
                value="<?= e($posted['stamps_required'] ?? '') ?>">
            </div>
          </div>
          <div class="reward-form-cols">
            <div class="reward-field">
              <label for="reward-status">Availability</label>
              <select id="reward-status" name="status">
                <option value="available" <?= ($posted['status'] ?? 'available') === 'available' ? 'selected' : '' ?>>
                  Available
                </option>
                <option value="limited" <?= ($posted['status'] ?? '') === 'limited' ? 'selected' : '' ?>>
                  Limited
                </option>
                <option value="unavailable" <?= ($posted['status'] ?? '') === 'unavailable' ? 'selected' : '' ?>>
                  Unavailable
                </option>
              </select>
            </div>
            <div class="reward-field">
              <label for="reward-icon">Icon (emoji)</label>
              <input type="text" id="reward-icon" name="icon" maxlength="24" placeholder="☕" value="<?= e($posted['icon'] ?? '🎁') ?>">
            </div>
          </div>
        </div>
        <div class="reward-form-footer">
          <button class="ui-btn" type="button" data-reward-close>Cancel</button>
          <button class="ui-btn primary" type="submit" id="reward-submit">Save Reward</button>
        </div>
      </form>
    </dialog>
    <div class="toast" hidden="" id="toast" role="status">
    </div>
    <script defer="" src="app.js"></script>
    <script src="modules.js"></script>
    <script>
      (() => {
        const dialog = document.getElementById('reward-editor');
        const form = document.getElementById('reward-form');
        const title = document.getElementById('reward-editor-title');
        const submit = document.getElementById('reward-submit');
        const field = (id) => document.getElementById(id);
        const openEditor = () => {
          if (typeof dialog.showModal === 'function') dialog.showModal();
          else dialog.setAttribute('open', '');
        };
        const closeEditor = () => {
          if (typeof dialog.close === 'function') dialog.close();
          else dialog.removeAttribute('open');
        };
        document.querySelector('[data-reward-add]').addEventListener('click', () => {
          form.reset();
          field('reward-id').value = '';
          field('reward-icon').value = '🎁';
          title.textContent = 'Add Reward';
          submit.textContent = 'Save Reward';
          openEditor();
        });
        document.querySelectorAll('[data-reward-edit]').forEach(button => {
          button.addEventListener('click', () => {
            field('reward-id').value = button.dataset.id;
            field('reward-name').value = button.dataset.name;
            field('reward-description').value = button.dataset.description;
            field('reward-category').value = button.dataset.category;
            field('reward-stamps').value = button.dataset.stamps;
            field('reward-status').value = button.dataset.status;
            field('reward-icon').value = button.dataset.icon;
            title.textContent = 'Edit Reward';
            submit.textContent = 'Update Reward';
            openEditor();
          });
        });
        document.querySelectorAll('[data-reward-close]').forEach(b => b.addEventListener('click', closeEditor));
        dialog.addEventListener('click', event => { if (event.target === dialog) closeEditor(); });
      
        const grid = field('reward-grid');
        const rows = [...grid.querySelectorAll('[data-reward-row]')];
        const search = field('reward-search');
        const status = field('reward-status-filter');
        const sort = field('reward-sort');
        const empty = field('reward-empty');
        const count = field('reward-count');
        function filterRewards() {
          const query = search.value.trim().toLocaleLowerCase();
          let visible = 0;
          rows.forEach(row => {
            const matches = row.dataset.search.toLocaleLowerCase().includes(query) &&
              (status.value === 'all' || status.value === row.dataset.status);
            row.hidden = !matches;
            if (matches) visible++;
          });
          empty.hidden = visible > 0;
          if (!visible) empty.textContent = rows.length ? 'No rewards match your filters.' : 'No rewards found. Click + Add Reward to create your first one.';
          count.textContent = `Showing ${visible} of ${rows.length} reward${rows.length === 1 ? '' : 's'} from the database.`;
        }
        function sortRewards() {
          const selected = sort.value;
          rows.sort((a,b) => {
            if (selected === 'asc') return a.dataset.name.localeCompare(b.dataset.name);
            if (selected === 'desc') return b.dataset.name.localeCompare(a.dataset.name);
            const dateDiff = Number(b.dataset.created) - Number(a.dataset.created);
            const idDiff = Number(b.dataset.id) - Number(a.dataset.id);
            const diff = dateDiff || idDiff;
            return selected === 'oldest' ? -diff : diff;
          });
          rows.forEach(row => grid.appendChild(row));
        }
        [search, status].forEach(control => control.addEventListener('input', filterRewards));
        sort.addEventListener('change', sortRewards);
        <?php if ($reopenForm): ?>
        title.textContent = <?= json_encode(($posted['reward_id'] ?? '') !== '' ? 'Edit Reward' : 'Add Reward') ?>;
        submit.textContent = <?= json_encode(($posted['reward_id'] ?? '') !== '' ? 'Update Reward' : 'Save Reward') ?>;
        openEditor();
        <?php endif; ?>
      })();
    </script>
  </body>
</html>
