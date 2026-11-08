(() => {
  const by = (s) => document.querySelector(s);
  const toast = by('#toast');
  let hideTimer;
  const notify = (message) => {
    if (!toast) return;
    toast.textContent = message;
    toast.hidden = false;
    clearTimeout(hideTimer);
    hideTimer = setTimeout(() => { toast.hidden = true; }, 3300);
  };
  const login = by('#login-form');
  if (login) login.addEventListener('submit', (e) => {
    e.preventDefault();
    if (login.reportValidity()) window.location.href = 'dashboard.html'; // Demo: no backend auth.
  });
  const recovery = by('#recovery-form');
  if (recovery) recovery.addEventListener('submit', (e) => {
    e.preventDefault();
    if (recovery.reportValidity()) window.location.href = 'account-recovery-confirmation.html'; // Demo: no email sent.
  });
  const dashboardRoutes = [
    ['.trend-card', 'customer-reports.html', 'Open Customer Reports'],
    ['.redemption-card', 'redemption-reports.html', 'Open Redemption Reports'],
    ['.recent-card', 'purchase-transactions.html', 'Open Purchases and Stamps'],
    ['.promos-card', 'promotional-offers.html', 'Open Promotions and Events']
  ];
  dashboardRoutes.forEach(([selector, href, label]) => {
    const card = by(`.dashboard-panels ${selector}`);
    if (!card) return;
    card.querySelector('.chart-heading-actions')?.remove();
    card.querySelector('.card-heading a.pill-btn')?.remove();
    card.querySelectorAll('.activity-chart-legend button').forEach(button => {
      const item = document.createElement('span');
      item.className = 'activity-chart-legend-item';
      item.replaceChildren(...button.childNodes);
      button.replaceWith(item);
    });
    const link = document.createElement('a');
    link.className = 'dashboard-card-link';
    link.href = href;
    link.setAttribute('aria-label', label);
    card.appendChild(link);
  });
  const passwordButton = by('[data-toggle-password]');
  if (passwordButton) passwordButton.addEventListener('click', () => {
    const input = by('#password');
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    passwordButton.setAttribute('aria-label',show?'Hide password':'Show password');
    passwordButton.setAttribute('aria-pressed', String(show));
  });
  const profileButton = by('#profile-button');
  const profileMenu = by('#profile-menu');
  const bellButton = by('#bell-button');
  const notificationsMenu = by('#notifications-menu');
  if (notificationsMenu) {
    notificationsMenu.innerHTML = `
      <div class="notifications-heading">
        <h2>Notifications</h2>
        <button type="button" class="notifications-read-all">Mark all as read</button>
      </div>
      <div class="notifications-list">
        <article class="notification-entry">
          <span class="notification-indicator notification-indicator-green"></span>
          <div><h3>New loyalty registration</h3><p>A customer joined the rewards program.</p><time>Just now</time></div>
        </article>
        <article class="notification-entry">
          <span class="notification-indicator notification-indicator-gold"></span>
          <div><h3>Purchase awaiting verification</h3><p>Review a qualifying purchase record.</p><time>12 min ago</time></div>
        </article>
        <article class="notification-entry">
          <span class="notification-indicator notification-indicator-gold"></span>
          <div><h3>Reward redemption recorded</h3><p>A customer reward was redeemed.</p><time>1 hour ago</time></div>
        </article>
      </div>
      <button type="button" class="notifications-view-all">View all notifications</button>`;
  }
  if (profileMenu) {
    profileMenu.innerHTML = `
      <div class="profile-menu-header"><strong>Administrator</strong><small>Owner / Administrator</small></div>
      <div class="profile-menu-divider"></div>
      <a href="account-settings.html" class="profile-menu-item"><strong>My Profile</strong><small>View personal details</small></a>
      <a href="account-settings.html" class="profile-menu-item"><strong>Account Settings</strong><small>Manage security and staff</small></a>
      <a href="login.html" class="profile-menu-item profile-menu-logout"><strong>Log Out</strong><small>Sign out of SalesMate</small></a>`;
  }
  if (profileButton && profileMenu) profileButton.addEventListener('click', () => {
    profileMenu.hidden = !profileMenu.hidden;
    if (notificationsMenu) notificationsMenu.hidden = true;
  });
  if (bellButton && notificationsMenu) bellButton.addEventListener('click', () => {
    notificationsMenu.hidden = !notificationsMenu.hidden;
    if (profileMenu) profileMenu.hidden = true;
  });
  document.addEventListener('click', (e) => {
    if (profileMenu && !e.target.closest('#profile-button') && !e.target.closest('#profile-menu')) profileMenu.hidden = true;
    if (notificationsMenu && !e.target.closest('#bell-button') && !e.target.closest('#notifications-menu')) notificationsMenu.hidden = true;
  });
  try {
    if (localStorage.getItem('cafe-juana-dark-mode') === 'true' && document.body.classList.contains('admin-body')) document.body.classList.add('dark');
  } catch (_e) {}
  document.querySelectorAll('[data-theme-toggle]').forEach((b) => b.addEventListener('click', () => {
    document.body.classList.toggle('dark');
    try { localStorage.setItem('cafe-juana-dark-mode', String(document.body.classList.contains('dark'))); } catch (_e) {}
    if (profileMenu) profileMenu.hidden = true;
  }));
  const logoutLinks = Array.from(document.querySelectorAll('a[href="login.html"]'));
  if (logoutLinks.length) {
    logoutLinks.forEach((link) => {
      link.addEventListener('click', (event) => {
        event.preventDefault();
        const backdrop = document.createElement('div');
        backdrop.className = 'modal-backdrop cj-logout-backdrop';
        backdrop.innerHTML = '<div class="modal-box cj-logout-modal" role="dialog" aria-modal="true" aria-labelledby="cj-logout-title"><button class="modal-close cj-logout-close" type="button" aria-label="Close logout confirmation">&times;</button><div class="cj-logout-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28"><path d="M10 17l5-5-5-5M15 12H3M13 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></div><h2 id="cj-logout-title">Log out of Cafe Juana?</h2><p>Are you sure you want to log out of SalesMate?</p><div class="modal-actions"><button type="button" class="ui-btn soft cj-logout-cancel">Cancel</button><button type="button" class="ui-btn cj-logout-confirm">Log out</button></div></div>';
        document.body.appendChild(backdrop);
        const close = () => backdrop.remove();
        backdrop.querySelector('.cj-logout-close').addEventListener('click', close);
        backdrop.querySelector('.cj-logout-cancel').addEventListener('click', close);
        backdrop.querySelector('.cj-logout-confirm').addEventListener('click', () => {
          window.location.href = 'login.html';
        });
        backdrop.addEventListener('click', (clickEvent) => {
          if (clickEvent.target === backdrop) close();
        });
        backdrop.querySelector('.cj-logout-confirm').focus();
      });
    });
  }
  document.querySelectorAll('[data-coming-soon]').forEach((b) => b.addEventListener('click', (e) => {
    e.preventDefault();
    notify('This admin module is not yet implemented in this six-screen preview.');
  }));
  // Global module search is handled by modules.js.
})();
