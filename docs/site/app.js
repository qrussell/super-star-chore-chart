/* Super Star Chore Chart: project website scripts.
   Everything here runs in the visitor's browser. Nothing is sent anywhere,
   except one read-only request to the GitHub API for the latest version number. */
(function () {
  'use strict';

  var REPO = 'qrussell/super-star-chore-chart';
  var root = document.documentElement;
  root.classList.add('js');
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function $(sel, ctx) { return (ctx || document).querySelector(sel); }
  function $all(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
  function money(n) { return '$' + n.toFixed(2); }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function store(key, val) {
    try {
      if (val === undefined) return localStorage.getItem(key);
      if (val === null) localStorage.removeItem(key); else localStorage.setItem(key, val);
    } catch (e) { return null; }
  }

  /* ── Theme ─────────────────────────────────────────────── */
  function isDark() {
    var t = root.getAttribute('data-theme');
    if (t) return t === 'dark';
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  }
  $all('.theme-btn').forEach(function (b) {
    b.addEventListener('click', function () {
      var next = isDark() ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      store('sscc-site-theme', next);
    });
  });

  /* ── Mobile nav ────────────────────────────────────────── */
  var navToggle = $('.nav-toggle'), navLinks = $('#nav-links');
  if (navToggle) {
    navToggle.addEventListener('click', function () {
      var open = navLinks.classList.toggle('open');
      navToggle.setAttribute('aria-expanded', String(open));
    });
    $all('a', navLinks).forEach(function (a) {
      a.addEventListener('click', function () { navLinks.classList.remove('open'); navToggle.setAttribute('aria-expanded', 'false'); });
    });
  }

  /* ── Reveal on scroll ──────────────────────────────────── */
  var reveals = $all('.reveal');
  if ('IntersectionObserver' in window && !reduceMotion) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    reveals.forEach(function (el, i) { el.style.transitionDelay = (i % 4) * 70 + 'ms'; io.observe(el); });
  } else {
    reveals.forEach(function (el) { el.classList.add('in'); });
  }

  /* ── Latest release from GitHub ────────────────────────── */
  fetch('https://api.github.com/repos/' + REPO + '/releases/latest', { headers: { Accept: 'application/vnd.github+json' } })
    .then(function (r) { return r.ok ? r.json() : null; })
    .then(function (rel) {
      if (!rel || !rel.tag_name) return;
      var v = rel.tag_name.charAt(0) === 'v' ? rel.tag_name : 'v' + rel.tag_name;
      $all('[data-version]').forEach(function (el) { el.textContent = v; });
      var zip = (rel.assets || []).filter(function (a) { return /\.zip$/i.test(a.name); })[0];
      if (zip) $all('[data-download]').forEach(function (a) { a.href = zip.browser_download_url; });
    })
    .catch(function () { /* keep the built-in fallback */ });

  /* ── Copy buttons ──────────────────────────────────────── */
  $all('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var done = function () { b.textContent = 'Copied!'; setTimeout(function () { b.textContent = 'Copy'; }, 1500); };
      if (navigator.clipboard) navigator.clipboard.writeText(b.getAttribute('data-copy')).then(done, done); else done();
    });
  });

  /* ── Screenshot tabs + lightbox ────────────────────────── */
  var shotTabs = $all('.shot-tabs [role="tab"]');
  shotTabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      var g = tab.getAttribute('data-group');
      shotTabs.forEach(function (t) { t.setAttribute('aria-selected', String(t === tab)); });
      $all('.shots').forEach(function (s) { s.hidden = s.getAttribute('data-group') !== g; });
    });
  });
  var lb = $('.lightbox');
  if (lb && typeof lb.showModal === 'function') {
    $all('.shots button').forEach(function (b) {
      b.addEventListener('click', function () {
        var img = $('img', b);
        $('img', lb).src = img.src;
        $('img', lb).alt = img.alt;
        $('.lb-cap', lb).textContent = $('figcaption', b.parentNode).textContent;
        lb.showModal();
      });
    });
    $('.lb-close', lb).addEventListener('click', function () { lb.close(); });
    lb.addEventListener('click', function (e) { if (e.target === lb) lb.close(); });
  } else {
    $all('.shots button').forEach(function (b) {
      b.addEventListener('click', function () { window.open($('img', b).src, '_blank', 'noopener'); });
    });
  }

  /* ── Roles table highlight ─────────────────────────────── */
  var roleBtns = $all('.role-pick button');
  roleBtns.forEach(function (b) {
    b.addEventListener('click', function () {
      roleBtns.forEach(function (x) { x.setAttribute('aria-checked', String(x === b)); });
      $('.roles').setAttribute('data-hl', b.getAttribute('data-col'));
    });
  });

  /* ── Confetti ──────────────────────────────────────────── */
  var canvas = $('.confetti'), ctx = canvas && canvas.getContext('2d'), parts = [], raf = 0;
  function confetti(x, y, count) {
    if (!ctx || reduceMotion) return;
    var colors = ['#fbbf24', '#f59e0b', '#3b82f6', '#10b981', '#ef4444', '#a78bfa'];
    for (var i = 0; i < count; i++) {
      var a = Math.random() * Math.PI * 2, s = 3 + Math.random() * 6;
      parts.push({ x: x, y: y, vx: Math.cos(a) * s, vy: Math.sin(a) * s - 4, r: 3 + Math.random() * 4,
        c: colors[i % colors.length], life: 60 + Math.random() * 40, rot: Math.random() * 6, star: Math.random() < 0.35 });
    }
    if (!raf) tick();
  }
  function drawStar(r) {
    ctx.beginPath();
    for (var i = 0; i < 10; i++) {
      var rr = i % 2 ? r * 0.45 : r, a = i * Math.PI / 5 - Math.PI / 2;
      ctx.lineTo(Math.cos(a) * rr, Math.sin(a) * rr);
    }
    ctx.closePath(); ctx.fill();
  }
  function tick() {
    var dpr = window.devicePixelRatio || 1;
    if (canvas.width !== innerWidth * dpr) { canvas.width = innerWidth * dpr; canvas.height = innerHeight * dpr; }
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, innerWidth, innerHeight);
    parts = parts.filter(function (p) { return p.life > 0; });
    parts.forEach(function (p) {
      p.x += p.vx; p.y += p.vy; p.vy += 0.22; p.vx *= 0.99; p.life--; p.rot += 0.1;
      ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.rot); ctx.globalAlpha = Math.min(1, p.life / 30); ctx.fillStyle = p.c;
      if (p.star) drawStar(p.r * 1.6); else ctx.fillRect(-p.r, -p.r / 2, p.r * 2, p.r);
      ctx.restore();
    });
    raf = parts.length ? requestAnimationFrame(tick) : 0;
    if (!raf) ctx.clearRect(0, 0, innerWidth, innerHeight);
  }

  /* ── Interactive demo chart ────────────────────────────── */
  var demo = $('#demo-app');
  if (!demo) return;

  var DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
  var todayIdx = (new Date().getDay() + 6) % 7;

  function monday(offsetWeeks) {
    var d = new Date(); d.setHours(0, 0, 0, 0);
    d.setDate(d.getDate() - todayIdx + 7 * (offsetWeeks || 0));
    return d;
  }
  function weekLabel(start) {
    var end = new Date(start); end.setDate(end.getDate() + 6);
    var f = function (d) { return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' }); };
    return f(start) + ' – ' + f(end);
  }
  function pattern(bits) { return bits.split('').map(function (b) { return b === '1'; }); }

  function freshState() {
    var mk = function (name, rows) {
      return { name: name, cats: [
        { name: 'Personal Care & Gear', paid: false, tasks: [
          { name: 'Make my bed', checks: pattern(rows[0]) },
          { name: 'Brush teeth (morning & night)', checks: pattern(rows[1]) },
          { name: 'Pack my backpack', checks: pattern(rows[2]) }
        ] },
        { name: 'Kitchen Crew', paid: false, tasks: [
          { name: 'Set the dinner table', checks: pattern(rows[3]) },
          { name: 'Clear my dishes', checks: pattern(rows[4]) }
        ] },
        { name: 'Brain & Bonus Gigs 💡', paid: true, tasks: [
          { name: 'Read for 20 minutes', amount: 0.25, unit: 'day', checks: pattern(rows[5]) },
          { name: 'Take out the trash', amount: 1.00, unit: 'day', checks: pattern(rows[6]) },
          { name: 'Wash the car', amount: 5.00, unit: 'flat', checks: pattern(rows[7]) }
        ] }
      ] };
    };
    return {
      kid: 0,
      role: 'admin',
      week: 0,
      kids: [
        mk('Emma', ['1110000', '1101000', '1011000', '1110000', '1101000', '1011000', '0111000', '0000000']),
        mk('Noah', ['1100000', '1110000', '0100000', '1010000', '1100000', '1100000', '1000000', '0000000'])
      ],
      history: []
    };
  }

  var state = freshState();

  function taskEarned(t) {
    var done = t.checks.filter(Boolean).length;
    return t.unit === 'flat' ? (done > 0 ? t.amount : 0) : done * t.amount;
  }
  function kidTotal(kid) {
    return kid.cats.reduce(function (sum, c) {
      return sum + (c.paid ? c.tasks.reduce(function (s, t) { return s + taskEarned(t); }, 0) : 0);
    }, 0);
  }
  function kidStars(kid) {
    // A star for every day on which every task is ticked.
    var stars = 0;
    for (var d = 0; d < 7; d++) {
      var all = kid.cats.every(function (c) { return c.tasks.every(function (t) { return t.unit === 'flat' || t.checks[d]; }); });
      if (all) stars++;
    }
    return stars;
  }
  function visibleKids() {
    return state.role === 'kid' ? [1] : state.kids.map(function (_, i) { return i; });
  }

  var tabsEl = $('.demo-tabs', demo), chartEl = $('.chart', demo), totalEl = $('[data-total]', demo);
  var earnEl = $('.demo-earnings', demo), earnBtn = $('[data-act="earnings"]', demo), archiveBtn = $('[data-act="archive"]', demo);
  var toastEl = $('.toast', demo), toastTimer;

  function toast(msg) {
    toastEl.textContent = msg; toastEl.classList.add('show');
    clearTimeout(toastTimer); toastTimer = setTimeout(function () { toastEl.classList.remove('show'); }, 2600);
  }

  function renderTabs() {
    tabsEl.innerHTML = visibleKids().map(function (i) {
      var k = state.kids[i], s = kidStars(k);
      return '<button type="button" role="tab" class="kid-tab" data-kid="' + i + '" aria-selected="' + (i === state.kid) + '">' +
        esc(k.name) + (s ? ' <span class="stars" aria-label="' + s + ' perfect days">' + '★'.repeat(s) + '</span>' : '') + '</button>';
    }).join('');
  }

  function renderChart() {
    var kid = state.kids[state.kid];
    var canTick = state.role === 'admin' || state.kid === 1;
    var html = '<div class="row head" role="row"><div role="columnheader">Task</div>' +
      DAYS.map(function (d) { return '<div role="columnheader">' + d + '</div>'; }).join('') + '<div role="columnheader">Total</div></div>';
    kid.cats.forEach(function (c, ci) {
      html += '<div class="row cat" role="row"><div role="rowheader">' + (ci + 1) + '. ' + esc(c.name) +
        (c.paid ? '<span class="badge paid">💰 Paid</span>' : '<span class="badge">Team Duty</span>') + '</div></div>';
      c.tasks.forEach(function (t, ti) {
        var rate = c.paid ? (t.unit === 'flat' ? '<small>– ' + money(t.amount) + '/flat</small>' : '<small>' + money(t.amount) + '/day</small>') : '';
        html += '<div class="row task-row' + (c.paid ? ' paid' : '') + '" role="row"><div class="task" role="rowheader">' +
          (c.paid ? '<span class="dollar">$</span>' : '') + esc(t.name) + rate + '</div>';
        t.checks.forEach(function (on, d) {
          html += '<div class="cell" role="gridcell"><span class="day-label" aria-hidden="true">' + DAYS[d] + '</span>' +
            '<button type="button" class="chk' + (d === todayIdx && state.week === 0 ? ' today' : '') + '" role="checkbox" aria-checked="' + on + '" ' +
            'aria-label="' + esc(t.name) + ', ' + DAYS[d] + '" data-c="' + ci + '" data-t="' + ti + '" data-d="' + d + '"' + (canTick ? '' : ' disabled') + '>✓</button></div>';
        });
        html += '<div class="tot' + (c.paid ? '' : ' dash') + '" role="gridcell">' + (c.paid ? money(taskEarned(t)) : '—') + '</div></div>';
      });
    });
    chartEl.innerHTML = html;
    $('[data-kidname]', demo).textContent = kid.name;
    totalEl.textContent = money(kidTotal(kid));
  }

  function renderEarnings() {
    var kids = visibleKids();
    var cards = kids.map(function (i) {
      var earned = 0, paid = 0;
      state.history.forEach(function (w) { earned += w.totals[i]; if (w.paid[i]) paid += w.totals[i]; });
      return '<div class="earn-card"><strong>' + esc(state.kids[i].name) + '</strong>Earned ' + money(earned) +
        ' · Paid ' + money(paid) + '<br><span class="owed">Still owed ' + money(earned - paid) + '</span></div>';
    }).join('');
    $('.earn-cards', earnEl).innerHTML = cards;
    var head = '<tr><th>Week</th>' + kids.map(function (i) { return '<th>' + esc(state.kids[i].name) + '</th>'; }).join('') + '</tr>';
    $('.earn-table thead', earnEl).innerHTML = head;
    var rows = '<tr style="opacity:.6"><td>' + weekLabel(monday(state.week)) + ' <em>(in progress)</em></td>' +
      kids.map(function (i) { return '<td>' + money(kidTotal(state.kids[i])) + '</td>'; }).join('') + '</tr>';
    state.history.slice().reverse().forEach(function (w, ri) {
      var wi = state.history.length - 1 - ri;
      rows += '<tr><td>' + w.label + '</td>' + kids.map(function (i) {
        return '<td>' + money(w.totals[i]) + ' <label><input type="checkbox" data-w="' + wi + '" data-k="' + i + '"' +
          (w.paid[i] ? ' checked' : '') + (state.role === 'admin' ? '' : ' disabled') + '> Paid</label></td>';
      }).join('') + '</tr>';
    });
    $('.earn-table tbody', earnEl).innerHTML = rows;
  }

  function render() {
    if (visibleKids().indexOf(state.kid) < 0) state.kid = visibleKids()[0];
    $('[data-week]', demo).textContent = weekLabel(monday(state.week));
    archiveBtn.disabled = state.role !== 'admin';
    archiveBtn.title = state.role === 'admin' ? '' : 'Only parents can archive the week';
    renderTabs(); renderChart();
    if (!earnEl.hidden) renderEarnings();
  }

  tabsEl.addEventListener('click', function (e) {
    var b = e.target.closest('.kid-tab'); if (!b) return;
    state.kid = Number(b.getAttribute('data-kid')); render();
  });

  chartEl.addEventListener('click', function (e) {
    var b = e.target.closest('.chk'); if (!b || b.disabled) return;
    var kid = state.kids[state.kid];
    var c = Number(b.getAttribute('data-c')), t = Number(b.getAttribute('data-t')), d = Number(b.getAttribute('data-d'));
    var task = kid.cats[c].tasks[t];
    var before = kidTotal(kid), starsBefore = kidStars(kid);
    task.checks[d] = !task.checks[d];
    var rect = b.getBoundingClientRect();
    render();
    if (kidTotal(kid) > before) {
      totalEl.classList.remove('bump'); void totalEl.offsetWidth; totalEl.classList.add('bump');
      toast('+' + money(kidTotal(kid) - before) + ' for ' + kid.name + ' 🎉');
    }
    if (task.checks[d]) confetti(rect.left + rect.width / 2, rect.top + rect.height / 2, 14);
    if (kidStars(kid) > starsBefore) {
      confetti(innerWidth / 2, innerHeight / 3, 140);
      toast('⭐ Super star! ' + kid.name + ' did every chore on ' + DAYS[d] + '!');
    }
    var nb = chartEl.querySelector('.chk[data-c="' + c + '"][data-t="' + t + '"][data-d="' + d + '"]');
    if (nb) nb.focus();
  });

  earnBtn.addEventListener('click', function () {
    earnEl.hidden = !earnEl.hidden;
    earnBtn.setAttribute('aria-expanded', String(!earnEl.hidden));
    if (!earnEl.hidden) renderEarnings();
  });
  earnEl.addEventListener('change', function (e) {
    var i = e.target; if (!i.matches('input[data-w]')) return;
    state.history[Number(i.getAttribute('data-w'))].paid[Number(i.getAttribute('data-k'))] = i.checked;
    renderEarnings();
    if (i.checked) toast('Marked as paid 💸');
  });

  archiveBtn.addEventListener('click', function () {
    if (state.role !== 'admin') return;
    state.history.push({
      label: weekLabel(monday(state.week)),
      totals: state.kids.map(kidTotal),
      paid: state.kids.map(function () { return false; })
    });
    state.kids.forEach(function (k) { k.cats.forEach(function (c) { c.tasks.forEach(function (t) { t.checks = t.checks.map(function () { return false; }); }); }); });
    state.week++;
    render();
    toast('🗄 Week archived. A fresh week has started.');
    if (earnEl.hidden) earnBtn.click();
  });

  $('[data-act="reset"]', demo).addEventListener('click', function () {
    var role = state.role; state = freshState(); state.role = role; render(); toast('Demo reset');
  });

  $('[data-role]', demo).addEventListener('change', function (e) {
    state.role = e.target.value;
    state.kid = state.role === 'kid' ? 1 : state.kid;
    render();
    toast(state.role === 'kid' ? "Now viewing as Noah's kid account: only his chart" : 'Now viewing as a parent');
  });

  render();
})();
