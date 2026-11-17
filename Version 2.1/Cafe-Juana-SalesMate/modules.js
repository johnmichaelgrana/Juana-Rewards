/* Shared interactive front-end for all SalesMate admin modules. Sample data only. */
(() => {
  'use strict';
  const $ = (q, el=document) => el.querySelector(q);
  const $$ = (q, el=document) => Array.from(el.querySelectorAll(q));
  $$('.showcase-cup').forEach(cup=>{
    cup.replaceChildren();
    const image=document.createElement('img');
    image.src='assets/Minimal Botanical Coffee Cup Background.webp';
    image.alt='';
    cup.appendChild(image);
  });
  const toast = (message) => {
    const t = $('#toast');
    if (!t) return;
    t.textContent = message; t.hidden = false;
    clearTimeout(window.__cafeToastTimeout);
    window.__cafeToastTimeout = setTimeout(() => {t.hidden=true;},3400);
  };
  const shell=$('.admin-shell'), sidebar=$('.sidebar');
  if (shell && sidebar) {
    // Consistent collapsed state on EVERY admin route. No localStorage pinning.
    function setSidebar(open) {
      sidebar.classList.toggle('is-open', open);
      sidebar.classList.toggle('is-closed', !open);
      shell.classList.toggle('sidebar-open', open);
      shell.classList.toggle('sidebar-closed', !open);
      sidebar.setAttribute('data-expanded', String(open));
    }
    setSidebar(false);
    sidebar.addEventListener('pointerenter', (e) => {
      if (e.pointerType === 'mouse' || e.pointerType === 'pen') setSidebar(true);
    });
    sidebar.addEventListener('pointerleave', (e) => {
      if (e.pointerType === 'mouse' || e.pointerType === 'pen') setSidebar(false);
    });
    // Keyboard access uses focus instead of hover; it never pins the sidebar open.
    sidebar.addEventListener('focusin', () => setSidebar(true));
    sidebar.addEventListener('focusout', (e) => {
      if (!sidebar.contains(e.relatedTarget) && !sidebar.matches(':hover')) setSidebar(false);
    });
    // On touch screens, tapping the collapsed navigation region reveals the labels.
    sidebar.addEventListener('pointerdown', (e) => {
      if (e.pointerType === 'touch') setSidebar(true);
    });
    document.addEventListener('pointerdown', (e) => {
      if (!sidebar.contains(e.target) && !sidebar.matches(':hover') && !sidebar.contains(document.activeElement)) setSidebar(false);
    });
  }
  let originalCustomerRecords=null;
  function applyFilters(){
    const q=($('[data-filter-text]')?.value||'').trim().toLowerCase();
    const st=$('[data-filter-status]')?.value||'all';
    const sort=$('[data-sort]')?.value||'default';
    const container=$('[data-filter-container]')||$('.module-table tbody');
    if(!container)return;
    const records=$$('[data-filter-row]',container);
    if(!originalCustomerRecords)originalCustomerRecords=[...records];
    if(sort!=='default'){
      const ordered=[...records].sort((a,b)=>{
        if(sort==='oldest')return records.indexOf(a)-records.indexOf(b);
        const x=(a.dataset.name||a.dataset.search||a.textContent).toLowerCase();
        const y=(b.dataset.name||b.dataset.search||b.textContent).toLowerCase();
        if(sort==='asc')return x.localeCompare(y);
        if(sort==='desc')return y.localeCompare(x);
        return 0;
      });
      ordered.forEach(el=>container.appendChild(el));
    }else if(container.classList.contains('customer-grid')){
      originalCustomerRecords.forEach(el=>container.appendChild(el));
    }
    let count=0;
    for(const row of records){
      const text=(row.dataset.search||row.textContent||'').toLowerCase();
      const status=((row.dataset.status||'')+' '+text).toLowerCase();
      let inDateRange=true;
      const historyRange=$('[data-history-range]');
      if(historyRange){
        const rawDate=row.dataset.date||row.querySelector('time')?.dateTime||row.textContent.match(/\b(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s+\d{1,2},?\s+\d{4}\b/i)?.[0];
        const date=rawDate?new Date(rawDate):null;
        if(date && !Number.isNaN(date.valueOf())){
          const now=new Date();
          const start=new Date(now);
          if(historyRange.value==='7')start.setDate(now.getDate()-7);
          if(historyRange.value==='30')start.setDate(now.getDate()-30);
          if(historyRange.value==='year')start.setFullYear(now.getFullYear(),0,1);
          inDateRange=date>=start && date<=now;
        }
      }
      const show=(!q||text.includes(q))&&(st==='all'||status.includes(st))&&inDateRange;
      row.hidden=!show;if(show)count++;
    }
    let empty=$('.no-results');
    if(!empty&&container.classList.contains('customer-grid')){
      empty=document.createElement('div');
      empty.className='no-results customer-no-results';
      empty.innerHTML='<strong>No customers found</strong><span>Try a different name, loyalty ID, contact number, or status.</span>';
      container.insertAdjacentElement('afterend',empty);
    }
    if(!empty&&container.classList.contains('reward-grid')){
      empty=document.createElement('div');
      empty.className='no-results reward-no-results';
      empty.innerHTML='<strong>No rewards found</strong><span>Try a different reward name or category.</span>';
      container.insertAdjacentElement('afterend',empty);
    }
    if(empty)empty.hidden=count>0;
    const countText=$('.list-footer > span');
    if(countText&&container.classList.contains('customer-grid'))countText.textContent=count?`Showing 1-${count} of ${count} customers`:'Showing 0 customers';
  }
  function createCustomerDropdown(select){
    if(!select||select.nextElementSibling?.classList.contains('customer-dropdown'))return;
    const reportPeriod=select.matches('[data-report-period]');
    const reportChartType=select.matches('[data-chart-type]')&&!!select.closest('.report-grid');
    const inviteRole=select.matches('[name="role"]')&&!!select.closest('.settings-invite-form');
    const wrapper=document.createElement('div');
    wrapper.className=`customer-dropdown${inviteRole?' customer-dropdown-invite-role':reportChartType?' customer-dropdown-chart-type':reportPeriod?' customer-dropdown-report-period':select.matches('[data-sort]')?' customer-dropdown-sort':select.matches('[data-history-range]')?' customer-dropdown-history':' customer-dropdown-status'}`;
    const button=document.createElement('button');
    button.type='button';
    button.className='customer-dropdown-trigger';
    button.setAttribute('aria-haspopup','listbox');
    button.setAttribute('aria-expanded','false');
    const label=document.createElement('span');
    const chevron=document.createElement('span');
    chevron.className='customer-dropdown-chevron';
    chevron.textContent='⌄';
    button.append(label,chevron);
    const menu=document.createElement('div');
    menu.className='customer-dropdown-menu';
    menu.setAttribute('role','listbox');
    const heading=document.createElement('div');
    heading.className='customer-dropdown-heading';
    const pageState=document.querySelector('.admin-shell')?.dataset.state;
    const showcaseFilter=select.matches('[data-filter-status]')&&select.closest('.module-panel:has(.showcase-grid)');
    const showcaseFilterTitle={ 'promotional-offers':'FILTER OFFERS','event-announcements':'FILTER EVENTS','hall-packages':'FILTER HALL PACKAGES' }[pageState];
    heading.textContent=inviteRole?'SELECT ROLE':reportChartType?'CHART TYPE':reportPeriod?'REPORT PERIOD':showcaseFilter&&showcaseFilterTitle?showcaseFilterTitle:select.matches('[data-sort]')?(document.querySelector('[data-state="reward-catalog"]')?'SORT REWARDS':'SORT CUSTOMERS'):select.matches('[data-history-range]')?'HISTORY RANGE':select.name==='customer'?'SELECT CUSTOMER':select.name==='reward'?'SELECT REWARD':select.name==='status'?'AVAILABILITY':'FILTER BY STATUS';
    let closeMenuButton;
    if(showcaseFilter||reportPeriod||reportChartType){
      closeMenuButton=document.createElement('button');
      closeMenuButton.type='button';
      closeMenuButton.className='customer-dropdown-close';
      closeMenuButton.setAttribute('aria-label',reportChartType?'Close chart type menu':reportPeriod?'Close report period':'Close status filter');
      closeMenuButton.textContent='×';
      heading.appendChild(closeMenuButton);
    }
    wrapper.classList.toggle('eligibility-dropdown',select.closest('.eligibility-form')!==null);
    wrapper.classList.toggle('reward-modal-dropdown',select.closest('.modal-box')!==null&&select.name==='status');
    menu.appendChild(heading);
    let activeIndex=0;
    const options=[...select.options].filter(option=>!option.hidden).map((option)=>{
      const item=document.createElement('button');
      item.type='button';
      item.className='customer-dropdown-option';
      item.setAttribute('role','option');
      item.disabled=option.disabled;
      if(option.disabled){
        item.setAttribute('aria-disabled','true');
        item.title='This period is not available for illustrative charts.';
      }
      item.dataset.value=option.value;
      const check=document.createElement('span');
      check.className='customer-dropdown-check';
      const text=document.createElement('span');
      text.textContent=option.value==='all'&&showcaseFilter
        ?'All Status'
        :option.value==='all'&&select.matches('[data-filter-status]')
          ?(document.querySelector('[data-state="customer-management"]')?'All customers':option.textContent.trim())
          :option.textContent.trim();
      item.append(check,text);
      item.addEventListener('click',()=>{
        select.value=option.value;
        select.dispatchEvent(new Event('change',{bubbles:true}));
        close();
        button.focus();
      });
      menu.appendChild(item);
      return item;
    });
    if(reportPeriod&&!select.hasAttribute('data-live-periods')){
      const note=document.createElement('p');
      note.className='report-period-note';
      note.textContent='Illustrative chart · no live date filtering';
      menu.appendChild(note);
    }
    const sync=()=>{
      const option=select.options[select.selectedIndex];
      if(select.matches('[data-filter-status]')){
        label.textContent=option.value==='all'&&showcaseFilter?'All Status':option.value==='all'?(document.querySelector('[data-state="customer-management"]')?'Status: All':'Status: All statuses'):option.textContent.trim();
      }else{
        label.textContent=option.textContent.trim();
      }
      if(inviteRole)button.setAttribute('aria-label',`Role: ${option.textContent.trim()}`);
      options.forEach(item=>{
        const selected=item.dataset.value===option.value;
        item.classList.toggle('selected',selected);
        item.setAttribute('aria-selected',String(selected));
        item.querySelector('.customer-dropdown-check').textContent=selected?'✓':'';
      });
      activeIndex=options.findIndex(item=>item.dataset.value===option.value);
    };
    function close(){
      wrapper.classList.remove('open');
      button.setAttribute('aria-expanded','false');
      if(wrapper.closest('.promotion-create-content')){
        menu.style.setProperty('max-height','0px','important');
        menu.style.display='none';
        menu.style.setProperty('opacity','0','important');
        menu.style.setProperty('padding','0 8px','important');
        menu.style.setProperty('pointer-events','none','important');
      }
    }
    function open(){
      document.querySelectorAll('.customer-dropdown.open').forEach(opened=>{
        opened!==wrapper&&opened.classList.remove('open');
      });
      wrapper.classList.add('open');
      button.setAttribute('aria-expanded','true');
      if(inviteRole)positionInviteRoleMenu(wrapper);
      if(wrapper.closest('.promotion-create-content')){
        const rect=button.getBoundingClientRect();
        const menuHeight=Math.min(260,options.length*40+43);
        const spaceBelow=window.innerHeight-rect.bottom-12;
        const width=rect.width;
        const left=Math.max(8,Math.min(rect.left,window.innerWidth-width-8));
        menu.style.setProperty('--promotion-dropdown-width',`${width}px`);
        menu.style.width=`${width}px`;
        menu.style.left=`${left}px`;
        let menuTop=rect.bottom+5;
        if(menuTop+menuHeight>window.innerHeight){
          menuTop=Math.max(8,rect.top-menuHeight-5);
        }
        menuTop=Math.min(Math.max(8,menuTop),window.innerHeight-menuHeight-8);
        menu.style.top=`${menuTop}px`;
        menu.style.bottom='auto';
        menu.style.display='block';
        menu.style.setProperty('height','auto','important');
        menu.style.setProperty('max-height','none','important');
        menu.style.setProperty('padding','10px 8px 8px','important');
        menu.style.borderColor='#e9e7df';
        menu.style.setProperty('opacity','1','important');
        menu.style.overflowY='auto';
        menu.style.transform='none';
        menu.style.setProperty('pointer-events','auto','important');
      }
      options[Math.max(0,activeIndex)]?.focus();
    }
    closeMenuButton?.addEventListener('click',()=>{close();button.focus();});
    button.addEventListener('click',()=>wrapper.classList.contains('open')?close():open());
    button.addEventListener('keydown',event=>{
      if(['ArrowDown','ArrowUp','Enter',' ','Spacebar'].includes(event.key)){event.preventDefault();open();}
      if(event.key==='Escape'&&wrapper.classList.contains('open')){event.preventDefault();if(inviteRole)event.stopPropagation();close();}
    });
    menu.addEventListener('keydown',event=>{
      if(event.key==='Escape'){event.preventDefault();if(inviteRole)event.stopPropagation();close();button.focus();return;}
      const focused=options.indexOf(document.activeElement);
      if(event.key==='ArrowDown'||event.key==='ArrowUp'){
        event.preventDefault();
        const direction=event.key==='ArrowDown'?1:-1;
        let next=focused;
        do{next=(next+direction+options.length)%options.length;}while(options[next]?.disabled&&next!==focused);
        options[next]?.focus();
      }
      if(event.key==='Enter'||event.key===' '){event.preventDefault();document.activeElement?.click();}
    });
    select.addEventListener('change',sync);
    wrapper.append(button,menu);
    select.insertAdjacentElement('afterend',wrapper);
    select.classList.add('native-filter-control-hidden');
    sync();
  }
  const showcaseStatusOptions={
    'promotional-offers':[['all','All Status'],['published','Published'],['scheduled','Scheduled'],['draft','Draft']],
    'event-announcements':[['all','All Status'],['published','Published'],['scheduled','Scheduled'],['draft','Draft']],
    'hall-packages':[['all','All Status'],['available','Available'],['unavailable','Unavailable']]
  };
  const showcaseState=document.querySelector('.admin-shell')?.dataset.state;
  const showcaseStatusSelect=$('[data-filter-status]');
  if(showcaseStatusSelect&&showcaseStatusOptions[showcaseState]&&showcaseStatusSelect.closest('.module-panel:has(.showcase-grid)')){
    showcaseStatusSelect.replaceChildren(...showcaseStatusOptions[showcaseState].map(([value,label])=>new Option(label,value)));
  }
  const reportPeriodSelect=$('[data-report-period]');
  if(reportPeriodSelect&&!reportPeriodSelect.hasAttribute('data-live-periods')){
    [...reportPeriodSelect.options].forEach(option=>{if(option.value!=='7m')option.hidden=true;});
    const customerReport=location.pathname.endsWith('customer-reports.html');
    [['Last 3 months','3m'],['Last 12 months','12m'],[customerReport?'Custom range · preview':'Custom range…','custom']].forEach(([label,value])=>{
      const option=new Option(label,value);
      option.disabled=value!=='custom'||!customerReport;
      reportPeriodSelect.add(option);
    });
  }
  $$('[data-filter-status],[data-sort],[data-history-range],[data-report-period],.report-grid [data-chart-type],.eligibility-form select').forEach(createCustomerDropdown);
  if(reportPeriodSelect&&location.pathname.endsWith('customer-reports.html')){
    reportPeriodSelect.addEventListener('change',()=>{
      if(reportPeriodSelect.value!=='custom')return;
      reportPeriodSelect.value='7m';
      reportPeriodSelect.dispatchEvent(new Event('change',{bubbles:true}));
      openSystemFeedback('noData',reportPeriodSelect.nextElementSibling.querySelector('.customer-dropdown-trigger'));
    });
  }
  document.addEventListener('pointerdown',event=>{
    if(!event.target.closest('.customer-dropdown')){
      document.querySelectorAll('.customer-dropdown.open').forEach(dropdown=>dropdown.classList.remove('open'));
      document.querySelectorAll('.customer-dropdown-trigger[aria-expanded="true"]').forEach(trigger=>trigger.setAttribute('aria-expanded','false'));
    }
  });
  $$('[data-filter-text],[data-filter-status],[data-sort],[data-history-range]').forEach(el=>el.addEventListener(el.tagName==='INPUT'?'input':'change',applyFilters));
  const customerSearch=$('[data-filter-text]');
  const showcaseSearchPlaceholders={ 'promotional-offers':'Search offers...','event-announcements':'Search events...','hall-packages':'Search hall packages...' };
  if(customerSearch&&showcaseSearchPlaceholders[showcaseState]&&document.querySelector('.module-panel:has(.showcase-grid)')){
    const searchTerm=showcaseState;
    customerSearch.placeholder=showcaseSearchPlaceholders[searchTerm];
    customerSearch.setAttribute('aria-label',`Search ${searchTerm.replace(/-/g,' ')}`);
  }
  if(customerSearch&&$('[data-filter-container]')){
    const suggestions=document.createElement('div');
    suggestions.className='customer-search-suggestions';
    suggestions.hidden=true;
    customerSearch.closest('.search-field').appendChild(suggestions);
    const renderSuggestions=()=>{
      const query=customerSearch.value.trim().toLowerCase();
      const records=$$('[data-filter-row]',$('[data-filter-container]'));
      const matches=records.filter(record=>(record.dataset.search||record.dataset.name||'').toLowerCase().includes(query)).slice(0,5);
      suggestions.replaceChildren();
      if(!query||!matches.length){suggestions.hidden=true;return;}
      matches.forEach(record=>{
        const button=document.createElement('button');
        button.type='button';
        button.textContent=record.dataset.name||'Customer';
        button.addEventListener('click',()=>{
          customerSearch.value=button.textContent;
          suggestions.hidden=true;
          applyFilters();
          customerSearch.focus();
        });
        suggestions.appendChild(button);
      });
      suggestions.hidden=false;
    };
    customerSearch.addEventListener('input',renderSuggestions);
    customerSearch.addEventListener('keydown',(event)=>{
      if(event.key==='Escape'){suggestions.hidden=true;customerSearch.blur();}
      if(event.key==='Enter'){
        const first=suggestions.querySelector('button');
        if(first&&!suggestions.hidden){event.preventDefault();first.click();}
      }
    });
    customerSearch.closest('.filter-toolbar').addEventListener('click',event=>{
      if(!event.target.closest('.search-field'))suggestions.hidden=true;
    });
    document.addEventListener('pointerdown',event=>{
      if(!customerSearch.closest('.search-field').contains(event.target))suggestions.hidden=true;
    });
    $$('.pagination button[data-page]').forEach(button=>{
      button.addEventListener('click',event=>{
        const page=button.dataset.page;
        if(page==='prev'||page==='next'||Number(page)>1){
          event.preventDefault();
          event.stopPropagation();
          toast('Additional customer records are not available in this sample.');
          return;
        }
        event.preventDefault();
        event.stopPropagation();
        customerPage=Number(page);
        applyFilters();
      });
    });
  }
  let detail;
  let detailTrigger=null;
  function closeDetail(restoreFocus=true){
    if(detail){
      const closingDetail=detail;
      closingDetail.classList.remove('is-open');
      closingDetail.classList.add('is-closing');
      document.body.classList.remove('customer-detail-open');
      document.querySelectorAll('.customer-card.is-selected').forEach(card=>card.classList.remove('is-selected'));
      document.querySelectorAll('.customer-card.is-muted').forEach(card=>card.classList.remove('is-muted'));
      document.querySelectorAll('tr.is-selected,tr.is-muted').forEach(row=>row.classList.remove('is-selected','is-muted'));
      document.body.classList.remove('transaction-detail-open');
      document.body.classList.remove('stamp-detail-open');
      detail=null;
      window.setTimeout(()=>closingDetail.remove(),200);
      if(restoreFocus)detailTrigger?.focus();
      detailTrigger=null;
    }
  }
  function showDetail(button){
    closeDetail();
    if(button.dataset.kind==='customer'){showCustomerDetail(button);return;}
    if(document.querySelector('[data-state="purchase-transactions"]') && button.closest('[data-filter-row]')){
      if(button.closest('tr').querySelector('.ui-status')?.textContent.trim()==='Sync issue'){
        openSystemFeedback('syncIssue',button);
        return;
      }
      showTransactionDetail(button);
      return;
    }
    if(document.querySelector('[data-state^="stamp-tracking"]') && button.closest('[data-filter-row]')){
      showStampDetail(button);
      return;
    }
    const title=button.dataset.title||'Details';
    const desc=button.dataset.description||'This is a sample entry in the SalesMate prototype.';
    detail=document.createElement('div');detail.className='detail-popover';detail.setAttribute('role','dialog');detail.setAttribute('aria-label',title);
    const close=document.createElement('button');close.className='close-detail';close.textContent='×';close.setAttribute('aria-label','Close');close.addEventListener('click',closeDetail);
    const h=document.createElement('h3');h.textContent=title;
    const p=document.createElement('p');p.textContent=desc;
    const done=document.createElement('button');done.className='ui-btn soft';done.textContent='Close';done.addEventListener('click',closeDetail);
    detail.append(close,h,p,done);document.body.appendChild(detail);
    const rect=button.getBoundingClientRect();
    detail.style.top=Math.max(12,Math.min(window.innerHeight-detail.offsetHeight-14,rect.bottom+9))+'px';
    detail.style.left=Math.max(12,Math.min(window.innerWidth-detail.offsetWidth-12,rect.left+Math.min(18,rect.width)))+'px';
  }
  function showTransactionDetail(button){
    const row=button.closest('[data-filter-row]');
    const cells=[...row.querySelectorAll('td')].map(cell=>cell.textContent.trim());
    const status=row.querySelector('.ui-status')?.textContent.trim()||'Unavailable';
    const receipt=cells[0]||'Unavailable';
    const customer=cells[1]||'Unavailable';
    const amount=cells[2]||'Unavailable';
    const date=cells[3]||'Unavailable';
    detail=document.createElement('section');
    detail.className='detail-popover stamp-detail-popover';
    detail.setAttribute('role','dialog');
    detail.setAttribute('aria-modal','true');
    detail.setAttribute('aria-label',`Transaction ${receipt} details`);
    detail.tabIndex=-1;
    detail.innerHTML=`<div class="stamp-detail-accent"></div>
      <div class="stamp-detail-header"><h3>Transaction Details</h3><button class="close-detail" type="button" aria-label="Close transaction details">&times;</button></div>
      <div class="stamp-detail-body">
        <div class="stamp-identity">
          <div><span>Loyverse receipt</span><strong>${receipt}</strong></div>
          <div class="stamp-award-badge">${status}</div>
        </div>
        <div class="stamp-detail-divider"></div>
        <div class="stamp-detail-grid">
          <div><span>Customer</span><strong>${customer}</strong></div>
          <div><span>Purchase amount</span><strong>${amount}</strong></div>
          <div><span>Purchase date</span><strong>${date}</strong></div>
          <div><span>Stamp record</span><strong>${status==='Synced'?'Automatically recorded':'Pending reconciliation'}</strong></div>
        </div>
        <div class="stamp-detail-info">Loyverse is the source of truth. Stamp awards are automatic.</div>
      </div>`;
    document.body.appendChild(detail);
    detailTrigger=button;
    row.classList.add('is-selected');
    row.closest('tbody')?.querySelectorAll('[data-filter-row]').forEach(other=>{
      if(other!==row)other.classList.add('is-muted');
    });
    document.body.classList.add('transaction-detail-open');
    const close=()=>closeDetail();
    detail.querySelector('.close-detail').addEventListener('click',close);
    positionTransactionDetail(button);
    requestAnimationFrame(()=>requestAnimationFrame(()=>detail?.classList.add('is-open')));
    detail.focus({preventScroll:true});
  }
  function positionTransactionDetail(button){
    if(!detail)return;
    const margin=12;
    const width=Math.min(560,window.innerWidth-margin*2);
    const height=Math.min(494,window.innerHeight-margin*2);
    detail.style.width=`${width}px`;
    detail.style.height=`${height}px`;
    const left=(window.innerWidth-width)/2;
    const top=(window.innerHeight-height)/2;
    detail.style.left=`${Math.round(left)}px`;
    detail.style.top=`${Math.round(top)}px`;
  }
  function showStampDetail(button){
    const row=button.closest('[data-filter-row]');
    const cells=[...row.querySelectorAll('td')].map(cell=>cell.textContent.trim());
    const stampReference=cells[0]||'Unavailable';
    const customer=cells[1]||'Unavailable';
    const award=cells[2]||'+1 stamp';
    const date=cells[3]||'Unavailable';
    const source=cells[4]||'Unavailable';
    detail=document.createElement('section');
    detail.className='detail-popover stamp-detail-popover';
    detail.setAttribute('role','dialog');
    detail.setAttribute('aria-modal','true');
    detail.setAttribute('aria-label','Stamp Details');
    detail.tabIndex=-1;
    detail.innerHTML=`<div class="stamp-detail-accent"></div>
      <div class="stamp-detail-header"><h3>Stamp Details</h3><button class="close-detail" type="button" aria-label="Close stamp details">&times;</button></div>
      <div class="stamp-detail-body">
        <div class="stamp-identity"><div><span>Stamp reference</span><strong>${stampReference}</strong></div><div class="stamp-award-badge">${award}</div></div>
        <div class="stamp-detail-divider"></div>
        <div class="stamp-detail-grid">
          <div><span>Customer</span><strong>${customer}</strong></div>
          <div><span>Loyverse source</span><strong>${source}</strong></div>
          <div><span>Date awarded</span><strong>${date}</strong></div>
          <div><span>Award method</span><strong>Automatic</strong></div>
        </div>
        <div class="stamp-detail-info">Credited automatically after a qualifying Loyverse purchase.</div>
        <p class="stamp-detail-note">Illustrative read-only stamp record</p>
      </div>`;
    document.body.appendChild(detail);
    detailTrigger=button;
    row.classList.add('is-selected');
    row.closest('tbody')?.querySelectorAll('[data-filter-row]').forEach(other=>{
      if(other!==row)other.classList.add('is-muted');
    });
    document.body.classList.add('stamp-detail-open');
    detail.querySelector('.close-detail').addEventListener('click',()=>closeDetail());
    const width=Math.min(560,window.innerWidth-24);
    const height=Math.min(494,window.innerHeight-24);
    detail.style.width=`${width}px`;
    detail.style.height=`${height}px`;
    detail.style.left=`${Math.round((window.innerWidth-width)/2)}px`;
    detail.style.top=`${Math.round((window.innerHeight-height)/2)}px`;
    requestAnimationFrame(()=>requestAnimationFrame(()=>detail?.classList.add('is-open')));
    detail.focus({preventScroll:true});
  }
  window.addEventListener('resize',()=>{
    if(detail?.classList.contains('transaction-detail-popover')&&detailTrigger){
      positionTransactionDetail(detailTrigger);
    }
  });
  function showCustomerDetail(button){
    const card=button.closest('.customer-card');
    const text=card?.innerText||button.closest('article')?.innerText||'';
    const name=button.dataset.title||card?.querySelector('.customer-name h3')?.textContent.trim()||'Customer';
    const loyalty=text.match(/Loyalty ID:\s*([A-Z0-9-]+)/i)?.[1]||'';
    const phone=text.match(/(?:\+63|0\d{2,3})[\s\d-]{7,}/)?.[0].trim()||'Not available';
    const registered=text.match(/(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s+\d{1,2},\s+\d{4}/i)?.[0]||'Not available';
    const stampMatch=text.match(/(\d+)\s*\/\s*(\d+)/);
    const stamps=Math.min(Number(stampMatch?.[1]||0),Number(stampMatch?.[2]||10));
    const goal=Number(stampMatch?.[2]||10);
    const status=card?.querySelector('.ui-status')?.textContent.trim()||'Active';
    const initials=name.split(/\s+/).filter(Boolean).slice(0,2).map(part=>part[0]).join('').toUpperCase();
    detail=document.createElement('section');
    detail.className='detail-popover customer-detail-popover';
    detail.setAttribute('role','dialog');
    detail.setAttribute('aria-modal','true');
    detail.setAttribute('aria-label',`${name} customer details`);
    detail.tabIndex=-1;
    detail.innerHTML=`
      <div class="customer-detail-accent"></div>
      <div class="customer-detail-heading">
        <h3>Customer details</h3>
        <button class="close-detail" type="button" aria-label="Close customer details">&times;</button>
      </div>
      <div class="customer-detail-body">
        <div class="customer-detail-identity">
          <div class="customer-detail-avatar">${initials}</div>
          <div class="customer-detail-name">
            <strong>${name}</strong>
            <span>${loyalty} &nbsp;•&nbsp; Member since ${registered==='Not available'?'date unavailable':registered.replace(/(\w{3})\s+\d{1,2},\s+(\d{4})/,'$1 $2')}</span>
          </div>
        </div>
        <div class="customer-detail-status"><span class="status-dot"></span>${status}</div>
        <div class="customer-detail-divider"></div>
        <div class="customer-detail-info">
          <div><span>Contact number</span><strong>${phone}</strong></div>
          <div><span>Registered date</span><strong>${registered}</strong></div>
        </div>
        <div class="customer-detail-loyalty">
          <span>Loyalty stamps</span>
          <strong>${stamps} / ${goal}</strong>
          <div class="customer-detail-progress" role="progressbar" aria-valuemin="0" aria-valuemax="${goal}" aria-valuenow="${stamps}" aria-label="Customer stamp progress">
            <i style="width:${goal ? (stamps/goal*100) : 0}%"></i>
          </div>
        </div>
      </div>
      <p class="customer-detail-sync">Automatically synced from qualifying Loyverse purchases</p>`;
    document.body.appendChild(detail);
    detailTrigger=button;
    detail.querySelector('.close-detail').addEventListener('click',()=>closeDetail());
    positionCustomerDetail(button);
    card?.classList.add('is-selected');
    card?.closest('.customer-grid')?.querySelectorAll('.customer-card').forEach(other=>{
      if(other!==card)other.classList.add('is-muted');
    });
    document.body.classList.add('customer-detail-open');
    requestAnimationFrame(()=>requestAnimationFrame(()=>detail?.classList.add('is-open')));
    detail.focus({preventScroll:true});
  }
  function positionCustomerDetail(button){
    if(!detail)return;
    const gap=10, margin=12, rect=button.getBoundingClientRect();
    const popWidth=Math.min(detail.offsetWidth||620,window.innerWidth-margin*2);
    const popHeight=Math.min(detail.offsetHeight||556,window.innerHeight-margin*2);
    let left=rect.right+gap;
    if(left+popWidth>window.innerWidth-margin)left=rect.left-popWidth-gap;
    if(left<margin)left=margin+Math.max(0,(window.innerWidth-popWidth-margin*2)/2);
    let top=rect.top+(rect.height-popHeight)/2;
    top=Math.max(margin,Math.min(window.innerHeight-popHeight-margin,top));
    detail.style.setProperty('--customer-popover-origin',left>rect.right?'left top':'right top');
    detail.style.left=Math.round(left)+'px';
    detail.style.top=Math.round(top)+'px';
  }
  function formField(label, name, type='text', required=true){
    const safe=label.replace(/&/g,'&amp;').replace(/</g,'&lt;');
    return `<label>${safe}<input name="${name}" type="${type}" ${required?'required':''}></label>`;
  }
  const modalDefinitions={
    reward:{title:'Add New Reward',desc:'Create or edit a sample reward offering.',html:'<label>Reward name<input name="name" type="text" required placeholder="e.g., Free Iced Latte"></label><label>Description<textarea name="description" placeholder="Describe this reward"></textarea></label><label>Stamp cost<input name="stamps" type="number" min="1" required placeholder="10"></label><label>Availability<select name="status"><option>Available</option><option>Limited</option><option>Unavailable</option></select></label><p class="reward-form-note">Qualifying purchases and stamps are managed via Loyverse.</p>'},
    create:{title:'Create New',desc:'Choose the type of Cafe Juana announcement or package to create.',html:'<label>Type<select name="type"><option>Promotional Offer</option><option>Event Announcement</option><option>Hall Package</option></select></label>'+formField('Title','name')+formField('Start date','start','date',false)+'<label>Description<textarea name="description" placeholder="Add the announcement details"></textarea></label>'},
    offers:{title:'Edit Promotional Offer',desc:'Preview promotional details before publishing.',html:formField('Offer name','name')+'<label>Status<select name="status"><option>Published</option><option>Scheduled</option><option>Draft</option></select></label>'},
    events:{title:'Edit Event Announcement',desc:'Review event details and publishing status.',html:formField('Event title','name')+formField('Event date','date','date',false)+'<label>Status<select name="status"><option>Published</option><option>Scheduled</option><option>Draft</option></select></label>'},
    halls:{title:'Hall Package Details',desc:'Package rates are available upon inquiry.',html:formField('Package title','name')+formField('Guest capacity','guests','number',false)+'<label>Availability<select name="status"><option>Available</option><option>Unavailable</option></select></label>'},
    history:{title:'Reports History',desc:'Illustrative reporting periods from your Figma design.',html:'<label>Report type<select name="report"><option>Customer Reports</option><option>Stamp Activity</option><option>Redemptions</option><option>Ratings</option></select></label><label>Period<select name="period"><option>Last 7 months</option><option>Last 30 days</option><option>This year</option></select></label>'}
  };
  function closeModal(){
    document.querySelector('.modal-backdrop')?.remove();
    document.body.classList.remove('promotion-modal-open');
  }
  function promotionImageMarkup(){
    return `<div class="promotion-image-control"><div class="promotion-image-copy"><span>IMAGE <small>OPTIONAL</small></span><p>PNG, JPG or WebP · Maximum 2 MB</p></div><div class="promotion-image-actions"><button type="button" class="promotion-image-upload">Upload Image</button><button type="button" class="promotion-image-replace" hidden>Replace</button><button type="button" class="promotion-image-remove" hidden>Remove</button></div><input class="promotion-image-input" type="file" accept="image/png,image/jpeg,image/webp" hidden><p class="promotion-image-error" role="alert" aria-live="polite"></p></div>`;
  }
  function promotionImageStore(){
    try{return JSON.parse(localStorage.getItem('cj-promotion-images')||'{}');}catch(_error){return {};}
  }
  function promotionSaveImage(key,data){
    const store=promotionImageStore();
    if(data)store[key]=data;else delete store[key];
    try{localStorage.setItem('cj-promotion-images',JSON.stringify(store));}catch(_error){return false;}
    return true;
  }
  function setupPromotionImages(wrapper,type){
    const setPreview=(panel,data)=>{
      const previewImage=wrapper.querySelector('[data-preview-image]');
      const symbol=wrapper.querySelector('[data-preview-symbol]');
      previewImage.hidden=!data;
      symbol.hidden=Boolean(data);
      previewImage.src=data||'';
      panel.dataset.image=data||'';
      const remove=panel.querySelector('.promotion-image-remove');
      const replace=panel.querySelector('.promotion-image-replace');
      const upload=panel.querySelector('.promotion-image-upload');
      remove.hidden=!data;
      replace.hidden=!data;
      upload.hidden=Boolean(data);
    };
    wrapper.querySelectorAll('[data-promotion-fields]').forEach(panel=>{
      const input=panel.querySelector('.promotion-image-input');
      const upload=panel.querySelector('.promotion-image-upload');
      const replace=panel.querySelector('.promotion-image-replace');
      const remove=panel.querySelector('.promotion-image-remove');
      const error=panel.querySelector('.promotion-image-error');
      upload.addEventListener('click',()=>input.click());
      replace.addEventListener('click',()=>input.click());
      remove.addEventListener('click',()=>{setPreview(panel,'');error.textContent='';});
      input.addEventListener('change',()=>{
        const file=input.files?.[0];
        if(!file)return;
        if(!['image/png','image/jpeg','image/webp'].includes(file.type)){error.textContent='Choose a PNG, JPG or WebP image.';input.value='';return;}
        if(file.size>2*1024*1024){error.textContent='The image must be 2 MB or smaller.';input.value='';return;}
        error.textContent='';
        const reader=new FileReader();
        reader.onload=()=>{setPreview(panel,reader.result);};
        reader.onerror=()=>{error.textContent='This image could not be read. Please choose another file.';};
        reader.readAsDataURL(file);
      });
    });
    wrapper.promotionSetImagePreview=setPreview;
    return setPreview;
  }
  function openPromotionCreateModal(){
    const wrapper=document.createElement('div');
    wrapper.className='modal-backdrop promotion-create-backdrop';
    wrapper.innerHTML=`<section class="promotion-create-modal" role="dialog" aria-modal="true" aria-label="Create New Content"><header class="promotion-create-header"><div><small>+ CAFE JUANA / SALESMATE</small><h2>Create New Content</h2></div><button class="promotion-create-close" type="button" aria-label="Close">×</button></header><form class="promotion-create-form" novalidate><div class="promotion-create-type-heading"><strong>What would you like to create?</strong><span>SELECT CONTENT TYPE</span></div><div class="promotion-type-selector" role="radiogroup" aria-label="Content type"><button class="promotion-type-card selected" type="button" role="radio" aria-checked="true" data-promotion-type="offer"><b>01</b><span><strong>Promotional Offer</strong><small>Café discounts &amp; special offers</small></span><i>✓</i></button><button class="promotion-type-card" type="button" role="radio" aria-checked="false" data-promotion-type="event"><b>02</b><span><strong>Event Announcement</strong><small>Upcoming café experiences</small></span><i>✓</i></button><button class="promotion-type-card" type="button" role="radio" aria-checked="false" data-promotion-type="hall"><b>03</b><span><strong>Hall Package</strong><small>Venue packages &amp; inclusions</small></span><i>✓</i></button></div><div class="promotion-create-divider"></div><div class="promotion-create-content"><div class="promotion-content-fields"><h3><span>✦</span> Content Details</h3><div class="promotion-fields" data-promotion-fields="offer"><label>Promotion Name *<input name="name" required placeholder="e.g., Coffee &amp; Pastry Combo"></label><label>Description *<textarea name="description" required placeholder="Describe your offer and eligible items"></textarea></label><div class="promotion-field-row"><label>Start Date *<input name="start" type="date" required></label><label>End Date *<input name="end" type="date" required></label></div><label>Offer Label<input name="label" placeholder="e.g., 15% OFF"></label><label>Publication Status *<select name="status" required><option value="">Choose publication status</option><option>Draft</option><option>Scheduled</option><option>Published</option></select></label>${promotionImageMarkup()}</div><div class="promotion-fields" data-promotion-fields="event" hidden><label>Event Title *<input name="name" required placeholder="e.g., Coffee Tasting"></label><label>Description *<textarea name="description" required placeholder="Describe your upcoming café event"></textarea></label><div class="promotion-field-row"><label>Event Date *<input name="start" type="date" required></label><label>Venue *<input name="venue" required placeholder="e.g., Cafe Juana"></label></div><label>Event Highlight<input name="label" placeholder="e.g., TASTING DAY"></label><label>Publication Status *<select name="status" required><option value="">Choose publication status</option><option>Draft</option><option>Scheduled</option><option>Published</option></select></label>${promotionImageMarkup()}</div><div class="promotion-fields" data-promotion-fields="hall" hidden><label>Package Name *<input name="name" required placeholder="e.g., Intimate Gathering"></label><label>Inclusions &amp; Description *<textarea name="description" required placeholder="Describe the venue, setup and inclusions"></textarea></label><div class="promotion-field-row"><label>Guest Capacity *<input name="capacity" required placeholder="e.g., 20 guests"></label><label>Package Rate<input name="rate" placeholder="e.g., Inquire for details"></label></div><label>Setup / Features<input name="label" placeholder="e.g., Venue, tables and chairs"></label><label>Package Availability *<select name="status" required><option value="">Choose availability</option><option>Available</option><option>Unavailable</option></select></label>${promotionImageMarkup()}</div></div><aside class="promotion-preview"><div class="promotion-preview-heading"><span><i></i> Sample Preview</span><small>EXAMPLE ONLY</small></div><article class="promotion-preview-card"><div class="promotion-preview-art" data-preview-art><span data-preview-symbol>☕</span><img data-preview-image alt="" hidden></div><small data-preview-kicker>CAFE JUANA · PROMOTIONAL OFFER</small><h4 data-preview-label>15% OFF</h4><strong data-preview-name>YOUR PROMOTION</strong><p data-preview-description>Describe your offer and eligible items.</p><div></div><b data-preview-status>Scheduled</b></article><p>Illustrative sample only. This Figma preview does not update the stored record.</p></aside></div><footer class="promotion-create-footer"><p>Fields marked * are required.</p><div><button class="ui-btn soft promotion-create-cancel" type="button">Cancel</button><button class="ui-btn primary promotion-create-submit" type="submit">Create Promotion</button></div></footer></form></section>`;
    document.body.appendChild(wrapper);
    document.body.classList.add('promotion-modal-open');
    const form=wrapper.querySelector('form');
    let type='offer';
    const setImagePreview=setupPromotionImages(wrapper,type);
    const setType=(next)=>{type=next;wrapper.querySelectorAll('.promotion-type-card').forEach(card=>{const active=card.dataset.promotionType===type;card.classList.toggle('selected',active);card.setAttribute('aria-checked',String(active));});wrapper.querySelectorAll('[data-promotion-fields]').forEach(panel=>{panel.hidden=panel.dataset.promotionFields!==type;if(!panel.hidden)setImagePreview(panel,panel.dataset.image||'');});wrapper.querySelector('[data-preview-symbol]').textContent=type==='offer'?'☕':type==='event'?'✦':'⌂';wrapper.querySelector('[data-preview-kicker]').textContent=type==='offer'?'CAFE JUANA · PROMOTIONAL OFFER':type==='event'?'CAFE JUANA · EVENT ANNOUNCEMENT':'CAFE JUANA · HALL PACKAGE';wrapper.querySelector('.promotion-create-submit').textContent=type==='offer'?'Create Promotion':type==='event'?'Create Event':'Create Hall Package';};
    wrapper.querySelectorAll('select').forEach(createCustomerDropdown);
    wrapper.querySelectorAll('.promotion-type-card').forEach(card=>card.addEventListener('click',()=>setType(card.dataset.promotionType)));
    wrapper.querySelectorAll('.promotion-create-close,.promotion-create-cancel').forEach(button=>button.addEventListener('click',closeModal));
    wrapper.addEventListener('keydown',event=>{if(event.key==='Escape')closeModal();});
    form.addEventListener('input',()=>{const active=form.querySelector('[data-promotion-fields]:not([hidden])');wrapper.querySelector('[data-preview-name]').textContent=active.querySelector('[name="name"]')?.value.trim()||'YOUR PROMOTION';wrapper.querySelector('[data-preview-description]').textContent=active.querySelector('[name="description"]')?.value.trim()||'Describe your offer and eligible items.';wrapper.querySelector('[data-preview-label]').textContent=active.querySelector('[name="label"]')?.value.trim()||(type==='offer'?'15% OFF':type==='event'?'EVENT':'PACKAGE');wrapper.querySelector('[data-preview-status]').textContent=active.querySelector('[name="status"]')?.value||'Scheduled';});
    form.addEventListener('submit',event=>{event.preventDefault();if(wrapper.classList.contains('promotion-edit-backdrop'))return;const active=form.querySelector('[data-promotion-fields]:not([hidden])');const invalid=[...active.querySelectorAll('[required]')].filter(field=>!field.checkValidity());active.querySelectorAll('[required]').forEach(field=>field.classList.toggle('invalid',!field.checkValidity()));if(invalid.length){invalid[0].focus();return;}const itemName=active.querySelector('[name="name"]')?.value.trim();if(itemName)promotionSaveImage(`${type}:${itemName}`,active.dataset.image||'');closeModal();openPromotionSuccess(type);});
    wrapper.querySelector('.promotion-create-close').focus();
  }
  function openPromotionEditModal(type,trigger){
    openPromotionCreateModal();
    const wrapper=document.querySelector('.promotion-create-backdrop');
    wrapper.classList.add('promotion-edit-backdrop');
    const labels={offer:{singular:'Promotional Offer',verb:'Promotion'},event:{singular:'Event',verb:'Event'},hall:{singular:'Hall Package',verb:'Hall Package'}};
    wrapper.querySelector('.promotion-create-header h2').textContent=`Edit ${labels[type].singular}`;
    wrapper.querySelector('.promotion-create-type-heading strong').textContent='Update content details';
    wrapper.querySelector('.promotion-create-submit').textContent=`Save ${labels[type].verb}`;
    wrapper.querySelectorAll('.promotion-type-card').forEach(card=>card.hidden=true);
    wrapper.querySelector('.promotion-type-selector').style.display='none';
    wrapper.querySelector('.promotion-type-selector').classList.add('hidden');
    const card=trigger?.closest('article, .promotion-card');
    const cardTitles=[...(card?.querySelectorAll('h3')||[])];
    const name=(cardTitles.at(-1)?.textContent.trim()||'');
    const description=card?.querySelector('p')?.textContent.trim()||'';
    const active=wrapper.querySelector(`[data-promotion-fields="${type}"]`);
    active.querySelector('[name="name"]').value=name;
    active.querySelector('[name="description"]').value=description;
    if(type==='hall'){
      const capacity=card?.querySelector('p')?.textContent.match(/Up to[^·]+/i)?.[0]?.trim()||'';
      let rate='';
      if(card){
        const walker=document.createTreeWalker(card,NodeFilter.SHOW_TEXT);
        while(walker.nextNode()){
          const text=walker.currentNode.textContent.trim();
          if(/Package rate:/i.test(text)){
            rate=text.replace(/Package rate:\s*/i,'').replace(/^▦\s*/,'').trim();
            break;
          }
        }
      }
      const availability=card?.querySelector('.hall-card-status, .availability-pill')?.textContent.trim()||'Available';
      const setup=card?.querySelector('p')?.textContent.split('·').slice(1).join('·').trim()||'';
      if(active.querySelector('[name="capacity"]'))active.querySelector('[name="capacity"]').value=capacity;
      if(active.querySelector('[name="rate"]'))active.querySelector('[name="rate"]').value=rate;
      if(active.querySelector('[name="label"]'))active.querySelector('[name="label"]').value=setup;
      const status=active.querySelector('[name="status"]');
      if(status){
        const option=[...status.options].find(item=>item.text.trim().toLowerCase()===availability.toLowerCase());
        status.value=option?.value||availability;
        status.dispatchEvent(new Event('change',{bubbles:true}));
        const trigger=status.closest('.customer-dropdown')?.querySelector('.customer-dropdown-trigger');
        if(trigger)trigger.setAttribute('aria-label',`${trigger.textContent.trim()} ${availability}`);
      }
    }
    const currentImage=promotionImageStore()[`${type}:${name}`]||card?.querySelector('img[data-promotion-image]')?.src||'';
    active.dataset.image=currentImage;
    wrapper.promotionSetImagePreview(active,currentImage);
    wrapper.querySelectorAll('[data-promotion-fields]').forEach(panel=>{panel.hidden=panel.dataset.promotionFields!==type;});
    wrapper.querySelector('[data-preview-name]').textContent=name||'YOUR PROMOTION';
    wrapper.querySelector('[data-preview-description]').textContent=description||'Update the approved content details.';
    const submit=wrapper.querySelector('.promotion-create-submit');
    submit.classList.add('promotion-edit-submit');
    wrapper.querySelector('form').addEventListener('submit',event=>{event.preventDefault();const required=[...active.querySelectorAll('[required]')].filter(field=>!field.checkValidity());active.querySelectorAll('[required]').forEach(field=>field.classList.toggle('invalid',!field.checkValidity()));if(required.length){required[0].focus();return;}promotionSaveImage(`${type}:${name}`,active.dataset.image||'');closeModal();openPromotionEditSuccess(type);},{once:true});
  }
  function openPromotionEditSuccess(type){
    const labels={offer:'Promotional Offer',event:'Event',hall:'Hall Package'};
    const wrapper=document.createElement('div');
    wrapper.className='modal-backdrop promotion-success-backdrop';
    wrapper.innerHTML=`<section class="promotion-success-modal promotion-edit-success-modal" role="dialog" aria-modal="true" aria-label="${labels[type]} changes saved"><button class="promotion-success-close" type="button" aria-label="Close">×</button><div class="promotion-success-icon">✓</div><small>CAFE JUANA / SALESMATE</small><h2>${labels[type]} Updated</h2><p>Your changes have been saved in this prototype preview only.</p><button class="ui-btn primary promotion-success-done" type="button">Done</button></section>`;
    document.body.appendChild(wrapper);
    wrapper.querySelectorAll('.promotion-success-close,.promotion-success-done').forEach(button=>button.addEventListener('click',closeModal));
    wrapper.addEventListener('click',event=>{if(event.target===wrapper)closeModal();});
    wrapper.addEventListener('keydown',event=>{if(event.key==='Escape')closeModal();});
    wrapper.querySelector('.promotion-success-done').focus();
  }
  function openPromotionSuccess(type){
    const labels={offer:'Promotional Offer',event:'Event',hall:'Hall Package'};
    const wrapper=document.createElement('div');
    wrapper.className='modal-backdrop promotion-success-backdrop';
    wrapper.innerHTML=`<section class="promotion-success-modal" role="dialog" aria-modal="true" aria-label="${labels[type]} created"><button class="promotion-success-close" type="button" aria-label="Close">×</button><div class="promotion-success-icon">✓</div><small>CAFE JUANA / SALESMATE</small><h2>${labels[type]} Created</h2><p>Your ${labels[type].toLowerCase()} has been saved in this prototype preview only.</p><button class="ui-btn primary promotion-success-done" type="button">Done</button></section>`;
    document.body.appendChild(wrapper);
    wrapper.querySelectorAll('.promotion-success-close,.promotion-success-done').forEach(button=>button.addEventListener('click',closeModal));
    wrapper.addEventListener('click',event=>{if(event.target===wrapper)closeModal();});
    wrapper.addEventListener('keydown',event=>{if(event.key==='Escape')closeModal();});
    wrapper.querySelector('.promotion-success-done').focus();
  }
  const profileForm=$('[data-save-form]');
  let profileSavedValues=profileForm?Object.fromEntries(new FormData(profileForm).entries()):null;
  let profilePopup=null,profilePopupTrigger=null,profilePhotoUrl=null;
  let systemFeedback=null,systemFeedbackTrigger=null;
  function openSystemFeedback(kind,trigger){
    if(systemFeedback)return;
    closeProfilePopup(false);closeModal();closeDetail(false);
    systemFeedbackTrigger=trigger;
    const receipt=kind==='syncIssue'?trigger.closest('tr').cells[0].textContent.trim():'';
    const dialog=document.createElement('dialog');
    systemFeedback=dialog;
    dialog.className='system-feedback';
    dialog.addEventListener('close',()=>{
      dialog.remove();systemFeedback=null;
      if(systemFeedbackTrigger?.isConnected)systemFeedbackTrigger.focus({preventScroll:true});
      systemFeedbackTrigger=null;
    });
    dialog.addEventListener('click',event=>{if(event.target===dialog)dialog.close();});
    dialog.addEventListener('keydown',event=>{if(event.key==='Escape')event.stopPropagation();});
    function renderFeedback(state){
      dialog.dataset.kind=state;
      const content={
        syncIssue:{title:'Loyverse sync needs attention',kicker:'PURCHASES & STAMPS / SYNC STATUS',body:`<div class="system-feedback-message"><span class="system-feedback-icon warning" aria-hidden="true">!</span><div><h3 data-feedback-receipt></h3><p>A receipt update did not complete. Check the connection before retrying; do not award stamps manually.</p></div></div><div class="system-feedback-band">Retry should recheck the existing receipt without duplicating loyalty stamps.</div><p class="system-feedback-note">Prototype example · no actual Loyverse request is made.</p><div class="system-feedback-actions"><button type="button" class="system-feedback-secondary" data-feedback-close>Close</button><button type="button" class="system-feedback-primary" data-feedback-retry>Retry Sync</button></div>`},
        retry:{title:'Receipt recheck complete',kicker:'PURCHASES & STAMPS / RETRY EXAMPLE',body:`<div class="system-feedback-message"><span class="system-feedback-icon success" aria-hidden="true">✓</span><div><h3>Example retry response</h3><p>The retry route can show whether synchronization recovered. In this prototype no purchase or stamp record was changed.</p></div></div><div class="system-feedback-band neutral">Demonstration only · no live Loyverse connection.</div><div class="system-feedback-actions"><button type="button" class="system-feedback-primary" data-feedback-close>Back to Purchases</button></div>`},
        noData:{title:'No data for this date range',kicker:'REPORTS & ANALYTICS / DATE RANGE',body:`<div class="system-feedback-empty-icon" aria-hidden="true">▤</div><div class="system-feedback-empty-copy"><h3>No matching customer activity</h3><p>This is an illustrative custom-range preview. No date was selected or report data queried.</p></div><p class="system-feedback-note">Prototype example · the chart is not actually recalculated.</p><div class="system-feedback-actions"><button type="button" class="system-feedback-primary" data-feedback-close>Reset to Last 7 Months</button></div>`}
      }[state];
      dialog.setAttribute('aria-label',content.title);
      dialog.innerHTML=`<header><p>${content.kicker}</p><h2>${content.title}</h2><button class="system-feedback-close" type="button" data-feedback-close aria-label="Close">×</button></header><div class="system-feedback-body">${content.body}</div>`;
      const receiptTitle=dialog.querySelector('[data-feedback-receipt]');
      if(receiptTitle)receiptTitle.textContent=`Receipt ${receipt} · Sync issue`;
      dialog.querySelectorAll('[data-feedback-close]').forEach(button=>button.addEventListener('click',()=>dialog.close()));
      dialog.querySelector('[data-feedback-retry]')?.addEventListener('click',()=>renderFeedback('retry'));
      dialog.querySelector('.system-feedback-close').focus({preventScroll:true});
    }
    document.body.appendChild(dialog);
    renderFeedback(kind);
    dialog.showModal();
    dialog.querySelector('.system-feedback-close').focus({preventScroll:true});
  }
  function positionInviteRoleMenu(wrapper){
    const button=wrapper.querySelector('.customer-dropdown-trigger'),menu=wrapper.querySelector('.customer-dropdown-menu');
    const rect=button.getBoundingClientRect(),margin=8,gap=5;
    const styles=getComputedStyle(menu);
    const height=menu.scrollHeight+parseFloat(styles.borderTopWidth)+parseFloat(styles.borderBottomWidth);
    const below=window.innerHeight-rect.bottom-gap-margin,above=rect.top-gap-margin;
    const placeAbove=height>below&&above>below;
    const available=Math.max(0,placeAbove?above:below);
    const visibleHeight=Math.min(height,available);
    menu.style.left=`${Math.max(margin,Math.min(rect.left,window.innerWidth-rect.width-margin))}px`;
    menu.style.width=`${rect.width}px`;
    menu.style.top=`${placeAbove?rect.top-gap-visibleHeight:rect.bottom+gap}px`;
    menu.style.maxHeight=`${visibleHeight}px`;
  }
  function closeProfilePopup(restoreFocus=true){
    if(!profilePopup)return;
    profilePopup.remove();profilePopup=null;
    if(profilePhotoUrl){URL.revokeObjectURL(profilePhotoUrl);profilePhotoUrl=null;}
    if(restoreFocus&&profilePopupTrigger?.isConnected)profilePopupTrigger.focus({preventScroll:true});
    profilePopupTrigger=null;
  }
  function positionProfilePopup(){
    if(!profilePopup||!profilePopupTrigger?.isConnected)return;
    const gap=8,margin=12,rect=profilePopupTrigger.getBoundingClientRect();
    const width=profilePopup.offsetWidth,height=profilePopup.offsetHeight;
    const desiredLeft=profilePopup.dataset.kind==='activity'?rect.left+40:rect.right-width;
    const left=Math.max(margin,Math.min(desiredLeft,window.innerWidth-width-margin));
    let top=profilePopup.dataset.kind==='photo'?rect.bottom+gap:rect.top-height-gap;
    if(profilePopup.dataset.kind==='photo'&&top+height>window.innerHeight-margin)top=rect.top-height-gap;
    if(top<margin)top=Math.max(margin,Math.min(rect.bottom+gap,window.innerHeight-height-margin));
    top=Math.max(margin,Math.min(top,window.innerHeight-height-margin));
    profilePopup.style.left=`${Math.round(left)}px`;
    profilePopup.style.top=`${Math.round(top)}px`;
    const roleDropdown=profilePopup.querySelector('.customer-dropdown-invite-role.open');
    if(roleDropdown)positionInviteRoleMenu(roleDropdown);
  }
  function openProfilePopup(kind,trigger){
    closeProfilePopup(false);closeModal();closeDetail();
    const content={
      photo:{title:'Change Profile Photo',section:'ACCOUNT SETTINGS',body:`<div class="profile-popup-preview"><div class="profile-popup-avatar"><span>CJ</span><img alt="Selected profile preview" hidden></div><div><h3>Profile photo preview</h3><p>Choose a clear square photo representing the administrator.</p></div></div><label class="profile-popup-upload"><span aria-hidden="true">+</span><span><strong>Choose an image</strong><small>PNG or JPG · preview only</small></span><input type="file" accept="image/png,image/jpeg"></label><p class="profile-popup-note" aria-live="polite">Image selection is a local preview only; no photo is uploaded or saved.</p><div class="profile-popup-actions"><button type="button" class="profile-popup-primary" data-profile-close>Close</button></div>`},
      discard:{title:'Discard Profile Changes',section:'ACCOUNT SETTINGS',body:`<h3>Discard unsaved profile edits?</h3><p>Changes that have not been saved in this browser preview will be lost.</p><div class="profile-popup-actions"><button type="button" class="profile-popup-secondary" data-profile-close>Keep Editing</button><button type="button" class="profile-popup-primary" data-profile-discard>Discard Changes</button></div>`},
      review:{title:'Review Profile Changes',section:'MY PROFILE',body:`<div class="profile-popup-review-heading"><span aria-hidden="true">✓</span><h3>Changes ready for review</h3></div><p>The live application should validate your name and contact information before saving changes.</p><p class="profile-popup-review-note">Saved in this browser preview only · no profile data sent to a server.</p><div class="profile-popup-actions"><button type="button" class="profile-popup-primary" data-profile-close>Got it</button></div>`},
      preferenceSave:{title:'Preference Update',section:'PREFERENCES',body:`<div class="profile-popup-review-heading"><span aria-hidden="true">✓</span><h3>Preferences reviewed</h3></div><p>Notification and appearance choices are saved in this browser preview only.</p><p class="profile-popup-review-note">No account settings were changed on a server.</p><div class="profile-popup-actions"><button type="button" class="profile-popup-primary" data-profile-close>Done</button></div>`},
      preferenceReset:{title:'Preference Defaults',section:'ACCOUNT SETTINGS',body:`<div class="settings-popup-band">Example defaults: email alerts and loyalty updates enabled, weekly digest off, light theme.</div><p>Defaults have been restored in this browser preview only.</p><div class="profile-popup-actions"><button type="button" class="profile-popup-primary" data-profile-close>Done</button></div>`},
      activity:{title:'Activity Details',section:'ACCOUNT ACTIVITY',body:`<div class="activity-detail-summary"><small>SAMPLE ACCOUNT ACCESS EVENT</small><strong data-activity-name></strong></div><dl class="activity-detail-fields"><div><dt>EVENT TYPE</dt><dd data-activity-type></dd></div><div><dt>DATE</dt><dd data-activity-date></dd></div><div><dt>SOURCE</dt><dd>Administrator account</dd></div><div><dt>RECORD STATUS</dt><dd>Illustrative example</dd></div></dl><div class="profile-popup-actions"><button type="button" class="profile-popup-primary" data-profile-close>Close Details</button></div>`},
      password:{title:'Password Update',section:'SECURITY',body:`<div class="settings-popup-warning" role="status"><strong data-password-message>Complete the password fields</strong><span>Password updates require real validation and authentication.</span></div><ol class="settings-popup-steps"><li>Enter your current password</li><li>Choose a strong new password</li><li>Confirm both new password entries match</li></ol><div class="settings-popup-footer"><small>Illustrative security guidance only.</small><button type="button" class="profile-popup-primary" data-profile-close>Back to Security</button></div>`},
      cleared:{title:'Password Fields Cleared',section:'ACCOUNT SETTINGS',body:`<div class="settings-popup-band">The example password fields are clear. No account credentials were accessed or changed.</div><p>Reset behavior is illustrative in this prototype.</p><div class="profile-popup-actions"><button type="button" class="profile-popup-primary" data-profile-close>Done</button></div>`},
      invite:{title:'Invite a Staff Member',section:'STAFF ACCOUNTS',body:`<p>Invite a team member with an appropriate access role.</p><form class="settings-invite-form"><label>EMAIL ADDRESS<input name="email" type="email" required placeholder="e.g., staff@example.com"></label><div class="settings-invite-role"><span>ROLE</span><select name="role" aria-hidden="true" tabindex="-1"><option value="Staff Member">Staff Member (restricted)</option><option value="Owner / Administrator">Owner / Administrator</option></select></div><div class="settings-popup-band"><strong>OWNER AUTHORIZATION REQUIRED</strong><span>Invitations and permissions require an authorized owner.</span></div><p>Prototype only · no invitation is sent.</p><div class="profile-popup-actions"><button type="button" class="profile-popup-secondary" data-profile-close>Cancel</button><button type="submit" class="profile-popup-primary">Review Invite</button></div></form>`},
      permissions:{title:'Role Permissions',section:'STAFF ACCOUNTS',body:`<p>A read-only guide to example role capabilities.</p><div class="settings-permissions-scroll"><table class="settings-permissions"><thead><tr><th>CAPABILITY</th><th>OWNER</th><th>STAFF</th></tr></thead><tbody><tr><td>View transaction history</td><td>✓</td><td>✓</td></tr><tr><td>Manage reward catalog</td><td>✓</td><td>Restricted</td></tr><tr><td>Manage staff permissions</td><td>✓</td><td>—</td></tr><tr><td>Review report data</td><td>✓</td><td>Limited</td></tr><tr><td>Manually award stamps</td><td>Not allowed</td><td>Not allowed</td></tr></tbody></table></div><div class="settings-popup-footer"><small>Access is illustrative; Loyverse awards stamps automatically.</small><button type="button" class="profile-popup-primary" data-profile-close>Close</button></div>`},
      invitation:{title:'Staff Invitation Preview',section:'STAFF ACCOUNTS',body:`<div class="profile-popup-review-heading"><span aria-hidden="true">✦</span><h3>Invitation preview</h3></div><p>An authorized owner would review the email and role, then send an invitation using the live application.</p><p class="profile-popup-review-note">No invitation has been sent by this prototype.</p><div class="profile-popup-actions"><button type="button" class="profile-popup-primary" data-profile-close>Done</button></div>`}
    }[kind];
    if(!content)return;
    profilePopupTrigger=trigger;
    profilePopup=document.createElement('section');
    profilePopup.className=`profile-popup profile-popup-${kind}`;
    profilePopup.dataset.kind=kind;
    profilePopup.setAttribute('role','dialog');
    profilePopup.setAttribute('aria-label',content.title);
    profilePopup.innerHTML=`<header><p>CAFE JUANA / ${content.section}</p><h2>${content.title}</h2><button type="button" class="profile-popup-close" data-profile-close aria-label="Close">×</button></header><div class="profile-popup-body">${content.body}</div>`;
    if(kind==='activity'){
      const cells=trigger.closest('tr').cells;
      profilePopup.querySelector('[data-activity-name]').textContent=trigger.textContent.trim();
      profilePopup.querySelector('[data-activity-type]').textContent=cells[1].textContent.trim();
      profilePopup.querySelector('[data-activity-date]').textContent=cells[2].textContent.trim();
    }
    document.body.appendChild(profilePopup);
    profilePopup.querySelectorAll('.settings-invite-form select[name="role"]').forEach(createCustomerDropdown);
    profilePopup.querySelectorAll('[data-profile-close]').forEach(button=>button.addEventListener('click',()=>closeProfilePopup()));
    profilePopup.querySelector('[data-profile-discard]')?.addEventListener('click',()=>{
      if(profileForm&&profileSavedValues)Object.entries(profileSavedValues).forEach(([name,value])=>{const field=profileForm.elements.namedItem(name);if(field)field.value=value;});
      closeProfilePopup();
    });
    profilePopup.querySelector('.settings-invite-form')?.addEventListener('submit',event=>{
      event.preventDefault();
      const data=new FormData(event.currentTarget);
      openProfilePopup('invitation',profilePopupTrigger);
      const summary=document.createElement('p');
      summary.className='settings-invitation-details';
      summary.textContent=`${data.get('email')} · ${data.get('role')}`;
      profilePopup.querySelector('.profile-popup-review-note').before(summary);
      positionProfilePopup();
    });
    const imageInput=profilePopup.querySelector('input[type="file"]');
    imageInput?.addEventListener('change',()=>{
      const file=imageInput.files[0],note=profilePopup.querySelector('.profile-popup-note'),image=profilePopup.querySelector('.profile-popup-avatar img'),initials=profilePopup.querySelector('.profile-popup-avatar span');
      if(!file)return;
      if(!['image/png','image/jpeg'].includes(file.type)){
        note.textContent='Choose a PNG or JPG image for the preview.';imageInput.value='';return;
      }
      if(profilePhotoUrl)URL.revokeObjectURL(profilePhotoUrl);
      profilePhotoUrl=URL.createObjectURL(file);
      image.src=profilePhotoUrl;image.hidden=false;initials.hidden=true;
      note.textContent='Preview only; no photo is uploaded or saved.';
      image.onerror=()=>{image.hidden=true;initials.hidden=false;note.textContent='Unable to preview this image. Choose a valid PNG or JPG file.';};
    });
    positionProfilePopup();
    profilePopup.querySelector('.profile-popup-close').focus({preventScroll:true});
  }
  function openModal(kind,trigger){
    closeDetail();closeModal();
    if(kind==='photo'&&profileForm){openProfilePopup('photo',trigger);return;}
    if(kind==='staff'&&location.pathname.endsWith('staff-accounts.html')){openProfilePopup('invite',trigger);return;}
    if(kind==='create') {openPromotionCreateModal();return;}
    const isPromotionsPage=/promotional-offers|event-announcements|hall-packages/.test(location.pathname);
    if(isPromotionsPage&&(trigger?.dataset.edit || trigger?.textContent?.trim().toLowerCase().includes('edit') || trigger?.textContent?.trim().toLowerCase().includes('view details'))){
      const type=/event-announcements/.test(location.pathname)?'event':/hall-packages/.test(location.pathname)?'hall':'offer';
      openPromotionEditModal(type,trigger);
      return;
    }
    const model=modalDefinitions[kind];if(!model)return;
    const edit=trigger?.dataset.edit;
    const title=edit?'Edit Reward':model.title;
    const wrapper=document.createElement('div');wrapper.className='modal-backdrop reward-modal-backdrop';wrapper.innerHTML=`<div class="modal-box reward-modal" role="dialog" aria-modal="true" aria-label="${title}"><div class="reward-modal-title"><h2>${title}</h2><button class="modal-close" type="button" aria-label="Close">×</button></div><form class="modal-form reward-modal-form">${model.html}<div class="modal-actions"><button type="button" class="ui-btn soft modal-cancel">Cancel</button><button type="submit" class="ui-btn primary">${edit?'Save Changes':'Create Reward'}</button></div><p class="modal-status" aria-live="polite"></p></form></div>`;
    document.body.appendChild(wrapper);
    wrapper.querySelectorAll('select').forEach(createCustomerDropdown);
    wrapper.addEventListener('click',e=>{if(e.target===wrapper||e.target.closest('.modal-close,.modal-cancel'))closeModal();});
    if(edit){
      const tile=trigger.closest('.reward-tile');
      const description=tile?.querySelector('p')?.textContent.trim()||'';
      const stamps=Number(tile?.querySelector('.reward-stamps strong')?.textContent.match(/\d+/)?.[0]||0);
      const status=tile?.querySelector('.status-pill, .availability-pill')?.textContent.trim()||'Available';
      wrapper.querySelector('input[name="name"]').value=edit;
      wrapper.querySelector('textarea[name="description"]').value=description;
      wrapper.querySelector('input[name="stamps"]').value=stamps||10;
      const statusSelect=wrapper.querySelector('select[name="status"]');
      if(statusSelect){
        const matching=[...statusSelect.options].find(option=>option.textContent.trim()===status);
        if(matching)statusSelect.value=matching.value;
        statusSelect.dispatchEvent(new Event('change',{bubbles:true}));
      }
    }
    wrapper.querySelector('.modal-form')?.addEventListener('submit',e=>{
      e.preventDefault();const data=new FormData(e.currentTarget);const name=(data.get('name')||data.get('report')||data.get('type')||'').toString();
      const st=wrapper.querySelector('.modal-status');st.textContent=(kind==='history'?`Showing ${name} history preview.`:`${name||model.title} — saved in this prototype preview only. No backend record was changed.`);
      toast(kind==='history'?'History selection updated (sample data).':'Prototype preview saved; backend not connected.');
    });
  }
  const promotionPageType=location.pathname.includes('event-announcements')?'event':location.pathname.includes('hall-packages')?'hall':'offer';
  const storedPromotionImages=promotionImageStore();
  $$('.promotion-card').forEach(card=>{
    const title=[...(card.querySelectorAll('h3')||[])].at(-1)?.textContent.trim()||card.querySelector('h3')?.textContent.trim()||'';
    const image=storedPromotionImages[`${promotionPageType}:${title}`];
    const art=card.querySelector('.promotion-card-art')||card.querySelector('.event-card-art')||card.querySelector('.hall-card-art');
    if(!art)return;
    if(image){
      art.classList.add('has-custom-image');
      art.innerHTML=`<img data-promotion-image src="${image}" alt="${title}">`;
    }
  });
  document.addEventListener('click',e=>{
    if(profilePopup&&!profilePopup.contains(e.target)&&!e.target.closest('[data-open-modal="photo"],[data-form-reset],[data-save-form] button[type="submit"]'))closeProfilePopup(false);
    const modal=e.target.closest('[data-open-modal]');if(modal){e.preventDefault();openModal(modal.dataset.openModal,modal);return;}
    const settingsAction=e.target.closest('[data-settings-popup]');
    if(settingsAction){e.preventDefault();openProfilePopup(settingsAction.dataset.settingsPopup,settingsAction);return;}
    const activityRow=e.target.closest('[data-account-activity-row]');
    if(activityRow){e.preventDefault();openProfilePopup('activity',activityRow.querySelector('.activity-detail-trigger'));return;}
    const d=e.target.closest('[data-detail]');if(d){e.preventDefault();showDetail(d);return;}
    if(e.target.closest('[data-form-reset]')){e.preventDefault();const button=e.target.closest('[data-form-reset]'),f=button.closest('form');if(profileForm&&f===profileForm){openProfilePopup('discard',button);return;}if(f?.matches('[data-password-form]')){f.reset();openProfilePopup('cleared',button);return;}if(f)f.reset();toast('Fields reset.');return;}
    if(e.target.closest('[data-save-preferences]')){
      e.preventDefault();const prefs={};$$('[data-pref]').forEach(input=>prefs[input.name]=input.checked);
      try{localStorage.setItem('cj-prefs',JSON.stringify(prefs));}catch(error){console.error('Unable to save preferences:',error);toast('Unable to save preferences in this browser.');return;}
      openProfilePopup('preferenceSave',e.target.closest('[data-save-preferences]'));return;
    }
    if(e.target.closest('[data-reset-preferences]')){
      e.preventDefault();$$('[data-pref]').forEach(input=>input.checked=(input.name!=='weekly'));
      const light=$('[data-theme-radio][value="light"]');if(light)light.checked=true;
      document.body.classList.remove('dark');try{localStorage.setItem('cafe-juana-dark-mode','false');localStorage.removeItem('cj-prefs');}catch(error){console.error('Unable to reset saved preferences:',error);toast('Defaults shown, but saved preferences could not be reset.');return;}
      openProfilePopup('preferenceReset',e.target.closest('[data-reset-preferences]'));return;
    }
    if(e.target.closest('[data-page]')){e.preventDefault();const b=e.target.closest('[data-page]');$$('.pagination button').forEach(el=>el.classList.remove('is-current'));b.classList.add('is-current');toast('Pagination preview: sample customer records are shown.');return;}
    const filt=e.target.closest('[data-activity-filter]');if(filt){e.preventDefault();$$('[data-activity-filter]').forEach(el=>el.classList.remove('selected'));filt.classList.add('selected');const v=filt.dataset.activityFilter;$$('.module-table tbody tr').forEach(row=>row.hidden=(v!=='all'&&!row.textContent.toLowerCase().includes(v)));return;}
    if(detail && !e.target.closest('.detail-popover')&&!e.target.closest('[data-detail]'))closeDetail();
  });
  window.addEventListener('resize',()=>{if(detail?.classList.contains('customer-detail-popover'))positionCustomerDetail(detailTrigger);positionProfilePopup();});
  window.addEventListener('scroll',positionProfilePopup,true);
  document.addEventListener('keydown',e=>{
    if(e.key==='Escape'){
      closeProfilePopup();
      closeModal();closeDetail();
      const eligibilityOverlay=$('.eligibility-result-overlay.is-open');
      if(eligibilityOverlay){eligibilityOverlay.classList.remove('is-open');setTimeout(()=>eligibilityOverlay.remove(),200);}
    }
  });
  const elig=$('[data-check-eligibility]');
  if(elig)elig.addEventListener('submit',e=>{
    e.preventDefault();const f=e.currentTarget,c=f.elements.customer.value,r=Number(f.elements.reward.value),balances={'Juan Dela Cruz':8,'Maria Santos':10,'John Carlo':6,'Anna Cruz':3};
    const avail=balances[c]||0,ok=avail>=r;
    const reward=f.elements.reward.selectedOptions[0]?.textContent.replace(/\s+—\s+\d+\s+stamps$/,'')||'Selected reward';
    $('.eligibility-result-overlay')?.remove();
    const overlay=document.createElement('div');
    overlay.className='eligibility-result-overlay';
    overlay.innerHTML=`<div class="eligibility-result-dialog ${ok?'is-eligible':'is-not-eligible'}" role="dialog" aria-modal="true" aria-labelledby="eligibility-result-title"><div class="eligibility-result-stripe"></div><button class="eligibility-result-close" type="button" aria-label="Close result">×</button><h2 id="eligibility-result-title">Stamp Eligibility Result</h2><div class="eligibility-result-divider"></div><div class="eligibility-result-status"><span aria-hidden="true">${ok?'✓':'!'}</span><strong>${ok?'Eligible to Redeem':'Not Eligible to Redeem'}</strong></div><dl><div><dt>Customer</dt><dd>${c}</dd></div><div><dt>Reward</dt><dd>${reward}</dd></div></dl><p>${avail} stamps available · ${r} required</p><button class="eligibility-result-confirm" type="button" ${ok?'':'disabled'}>${ok?'Confirm Redemption':'Insufficient Stamp Balance'}</button></div>`;
    document.body.appendChild(overlay);
    requestAnimationFrame(()=>overlay.classList.add('is-open'));
    const close=()=>{overlay.classList.remove('is-open');setTimeout(()=>overlay.remove(),200);};
    overlay.querySelector('.eligibility-result-close').addEventListener('click',close);
    overlay.addEventListener('pointerdown',event=>{if(event.target===overlay)close();});
    overlay.querySelector('.eligibility-result-confirm').addEventListener('click',()=>{if(!ok)return;close();toast('Redemption confirmation preview; no stamps were deducted.');});
  });
  $$('[data-save-form]').forEach(f=>f.addEventListener('submit',e=>{
    e.preventDefault();const obj=Object.fromEntries(new FormData(f).entries());
    try{localStorage.setItem('cj-profile',JSON.stringify(obj));}
    catch(error){console.error('Unable to save profile preview:',error);toast('Unable to save profile changes in this browser.');return;}
    profileSavedValues=obj;
    openProfilePopup('review',e.submitter||f.querySelector('[type="submit"]'));
  }));
  $$('[data-password-form]').forEach(f=>f.addEventListener('submit',e=>{
    e.preventDefault();const inputs=$$('input',f),current=inputs[0]?.value||'',a=inputs[1]?.value||'',b=inputs[2]?.value||'';
    const message=!current||!a||!b?'Complete the password fields':a.length<8||!/[a-z]/i.test(a)||!/[0-9]/.test(a)?'Use at least 8 characters, including letters and numbers.':a!==b?'New passwords do not match.':'Password format looks valid';
    openProfilePopup('password',e.submitter||f.querySelector('[type="submit"]'));
    profilePopup.querySelector('[data-password-message]').textContent=message;
  }));
  if(location.pathname.endsWith('staff-accounts.html')){
    const permissions=$('[data-detail][data-title="Staff permissions"]');
    if(permissions){permissions.removeAttribute('data-detail');permissions.dataset.settingsPopup='permissions';}
  }
  if(location.pathname.endsWith('account-activity.html')){
    $$('.module-table tbody tr').forEach(row=>{
      const cell=row.cells[0],dot=cell.querySelector('.event-dot');
      const button=document.createElement('button');
      button.type='button';button.className='activity-detail-trigger';
      button.textContent=cell.textContent.replace(dot?.textContent||'','').trim();
      cell.replaceChildren(...(dot?[dot,button]:[button]));
      row.dataset.accountActivityRow='';
    });
  }
  $$('[data-theme-radio]').forEach(el=>el.addEventListener('change',()=>{
    const dark=el.checked&&el.value==='dark';document.body.classList.toggle('dark',dark);try{localStorage.setItem('cafe-juana-dark-mode',String(dark));}catch(_e){}
  }));
  if(document.querySelector('[data-pref]')){
    try{const saved=JSON.parse(localStorage.getItem('cj-prefs')||'{}');$$('[data-pref]').forEach(el=>{if(typeof saved[el.name]==='boolean')el.checked=saved[el.name];});}catch(_e){}
    const dark=$('[data-theme-radio][value="dark"]');if(dark)dark.checked=document.body.classList.contains('dark');
    const light=$('[data-theme-radio][value="light"]');if(light)light.checked=!document.body.classList.contains('dark');
  }
  // Lightweight search across sample records and routes.
  const global=$('#global-search');
  if(global){
    const routeIndex=[
      ['Dashboard','dashboard.html','Dashboard','home'],
      ['Customer Management','customer-management.html','Customers','users'],
      ['Purchase Transactions','purchase-transactions.html','Purchases & Stamps','receipt'],
      ['Stamp History','stamp-history.html','Purchases & Stamps','stamp'],
      ['Reward Catalog','reward-catalog.html','Rewards & Redemptions','gift'],
      ['Redemptions','redemptions.html','Rewards & Redemptions','redeem'],
      ['Promotional Offers','promotional-offers.html','Promotions & Events','offer'],
      ['Event Announcements','event-announcements.html','Promotions & Events','event'],
      ['Hall Packages','hall-packages.html','Promotions & Events','hall'],
      ['Customer Reports','customer-reports.html','Reports & Analytics','chart'],
      ['Stamp Activity Reports','stamp-reports.html','Reports & Analytics','chart'],
      ['Redemption Reports','redemption-reports.html','Reports & Analytics','chart'],
      ['Ratings Summary','ratings-report.html','Reports & Analytics','star'],
      ['Account Settings','account-settings.html','Account Settings','settings']
    ];
    const panel=document.createElement('div');
    panel.className='global-search-panel';panel.hidden=true;
    global.closest('.top-search').appendChild(panel);
    let active=-1;
    const close=()=>{panel.hidden=true;active=-1;};
    const select=entry=>{if(entry)location.href=entry[1];};
    const render=()=>{
      const q=global.value.trim().toLowerCase();
      if(!q){panel.hidden=true;return;}
      const matches=routeIndex.filter(entry=>(entry[0]+' '+entry[2]).toLowerCase().includes(q));
      active=-1;
      if(!matches.length){
        panel.innerHTML='<div class="global-search-empty"><strong>No results found</strong><span>Try searching for customers, rewards, purchases, or reports.</span></div>';
      }else{
        panel.innerHTML='<div class="global-search-label">Results</div>'+matches.map((entry,index)=>
          `<button type="button" class="global-search-result" role="option" data-search-index="${index}" aria-selected="false"><span class="global-search-icon" aria-hidden="true">${entry[3].slice(0,1).toUpperCase()}</span><span><strong>${entry[0]}</strong><small>${entry[2]}</small></span></button>`
        ).join('');
        $$('.global-search-result',panel).forEach((button,index)=>button.addEventListener('mousedown',event=>{
          event.preventDefault();
          select(matches[index]);
        }));
      }
      panel.hidden=false;
    };
    global.addEventListener('input',render);
    global.addEventListener('focus',()=>{if(global.value.trim())render();});
    global.addEventListener('keydown',event=>{
      const items=$$('.global-search-result',panel);
      if(event.key==='Escape'){close();return;}
      if(event.key==='ArrowDown'||event.key==='ArrowUp'){
        if(panel.hidden||!items.length)return;
        event.preventDefault();
        active=(active+(event.key==='ArrowDown'?1:-1)+items.length)%items.length;
        items.forEach((item,index)=>{item.classList.toggle('is-active',index===active);item.setAttribute('aria-selected',String(index===active));});
        items[active]?.scrollIntoView({block:'nearest'});
        return;
      }
      if(event.key==='Enter'&&items.length){
        event.preventDefault();
        const index=active<0?0:active;
        const matches=routeIndex.filter(entry=>(entry[0]+' '+entry[2]).toLowerCase().includes(global.value.trim().toLowerCase()));
        select(matches[index]);
      }
    });
    document.addEventListener('pointerdown',event=>{
      if(!global.closest('.top-search').contains(event.target))close();
    });
    global.addEventListener('search',()=>{if(!global.value)close();});
  }

  const loyverseStatusButtons=$$('.module-title-actions [data-title="Loyverse sync status"]');
  loyverseStatusButtons.forEach(button=>{
    button.classList.add('loyverse-status-unavailable');
    button.innerHTML='&#8635; Connection status unavailable';
    button.dataset.title='Loyverse connection status unavailable';
    button.dataset.description='This frontend has no Loyverse connection-status API, synchronization response, credential state, or verified last-sync source. Sync, connected, failed, and disconnected UI states must be driven by a real integration response; no live Loyverse state is claimed here.';
  });

  $$('select[aria-label="Filter by date"]').forEach(select=>{
    [...select.options].forEach((option,index)=>{
      option.value=['30','7','year'][index]||option.textContent.toLowerCase();
    });
    select.dataset.historyRange='';
    createCustomerDropdown(select);
    select.addEventListener('change',applyFilters);
  });

  const transactionSearch=$('input[data-filter-text]');
  if(transactionSearch&&$('body [data-state="purchase-transactions"], body [data-state="stamp-tracking-&-history"]')){
    const suggestions=document.createElement('div');
    suggestions.className='transaction-search-suggestions';
    suggestions.hidden=true;
    transactionSearch.closest('.search-field')?.appendChild(suggestions);
    const render=()=>{
      const query=transactionSearch.value.trim().toLowerCase();
      const rows=$$('[data-filter-row]');
      const matches=query?rows.filter(row=>(row.dataset.search||row.textContent||'').toLowerCase().includes(query)).slice(0,5):[];
      suggestions.replaceChildren();
      if(!query||!matches.length){suggestions.hidden=true;return;}
      matches.forEach(row=>{
        const button=document.createElement('button');
        button.type='button';
        button.textContent=(row.dataset.search||row.textContent).trim().split(/\s{2,}|&nbsp;/)[0];
        button.addEventListener('click',()=>{
          transactionSearch.value=(row.cells?.[0]?.textContent||button.textContent).trim();
          suggestions.hidden=true;
          applyFilters();
          transactionSearch.focus();
        });
        suggestions.appendChild(button);
      });
      suggestions.hidden=false;
    };
    transactionSearch.addEventListener('input',render);
    transactionSearch.addEventListener('keydown',event=>{
      if(event.key==='Escape'){suggestions.hidden=true;transactionSearch.blur();}
      if(event.key==='Enter'){event.preventDefault();suggestions.querySelector('button')?.click();}
    });
    document.addEventListener('pointerdown',event=>{
      if(!transactionSearch.closest('.search-field')?.contains(event.target))suggestions.hidden=true;
    });
  }
})();