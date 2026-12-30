(() => {
  'use strict';
  const { people, rows, updated } = window.COLUMBARIUM;
  const $ = id => document.getElementById(id);
  const PAGE = 30;
  const TABS = ['tim', 'gio', 'day'];

  const fold = s => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
  const words = s => s.split(/[\s.,&+()]+/).filter(Boolean);
  const pad = n => String(n).padStart(2, '0');

  const rowById = new Map(rows.map(r => [r.id, r]));
  people.forEach(p => {
    p.code = `${p.r}-${p.o}`;
    p.exact = words(`${p.s} ${p.n}`.toLowerCase().normalize('NFC'));
    p.plain = p.exact.map(fold);
    p.given = p.plain[p.plain.length - 1];
    p.extra = [p.b, p.d, String(p.by || ''), String(p.dy || ''), fold(p.code)].filter(Boolean);
  });

  /* ---------- Hien thi ---------- */
  function el(tag, cls, text) {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }
  const noText = p => p.e > p.o ? `${p.o}-${p.e}` : String(p.o);
  function lifeText(p) {
    if (!p.b && !p.d) return 'Chưa có năm sinh, năm mất';
    return `${p.b ? 'Sinh ' + p.b : 'Chưa có năm sinh'} · ${p.d ? 'Mất ' + p.d : 'Chưa có năm mất'}`;
  }
  function card(p) {
    const li = el('li');
    const b = el('button', 'person');
    b.type = 'button';
    const who = el('span', 'who');
    who.append(el('b', '', `${p.s} ${p.n}`.trim()), el('span', '', lifeText(p)), el('span', 'where', rowById.get(p.r).place));
    const niche = el('span', 'niche', `Dãy ${p.r}`);
    niche.append(el('b', '', `Ô ${noText(p)}`));
    b.append(who, niche);
    b.addEventListener('click', () => openDetail(p));
    li.append(b);
    return li;
  }
  function fill(list, items, emptyText) {
    list.replaceChildren(...items.map(card));
    if (!items.length && emptyText) list.append(el('li', 'empty', emptyText));
  }

  /* ---------- Tim kiem ---------- */
  function yearRange(s) {
    const m = s.trim().match(/^(\d{4})(?:\s*[-–]\s*(\d{4}))?$/);
    return m ? [+m[1], +(m[2] || m[1])] : null;
  }
  // Diem cao hon = khop hon; 0 = khong khop
  function score(p, tokens) {
    let total = 1;
    for (const t of tokens) {
      const i = p.plain.findIndex(w => w.startsWith(t.plain));
      if (i >= 0) {
        if (p.plain.includes(t.plain)) total += 2;
        if (p.given === t.plain) total += 2;
        if (t.accented && p.exact.includes(t.raw)) total += 6;
      } else if (!p.extra.some(x => x === t.plain || (t.plain.length > 3 && x.endsWith(t.plain)))) {
        return 0;
      }
    }
    return total;
  }

  let found = [];
  let shown = PAGE;
  function search() {
    const raw = $('q').value.toLowerCase().normalize('NFC').trim();
    const tokens = raw.split(/[\s,]+/).filter(Boolean).map(t => {
      const clean = t.replace(/\.$/, '');
      return { raw: clean, plain: fold(clean), accented: fold(clean) !== clean };
    }).filter(t => t.plain);
    const row = $('f-row').value;
    const birth = yearRange($('f-birth').value);
    const death = yearRange($('f-death').value);
    shown = PAGE;

    if (!tokens.length && !row && !birth && !death) {
      found = [];
      $('count').textContent = `Danh sách hiện có ${people.length.toLocaleString('vi-VN')} người ở Tầng hầm. Khu Nhà Nguyện đang chờ thống kê.`;
      $('results').replaceChildren();
      $('more').hidden = true;
      return;
    }
    found = people
      .map(p => ({ p, s: score(p, tokens) }))
      .filter(({ p, s }) => s
        && (!row || p.r === row)
        && (!birth || (p.by >= birth[0] && p.by <= birth[1]))
        && (!death || (p.dy >= death[0] && p.dy <= death[1])))
      .sort((a, b) => b.s - a.s)
      .map(x => x.p);
    $('count').textContent = found.length ? `Tìm thấy ${found.length} người.` : '';
    showResults();
  }
  function showResults() {
    fill($('results'), found.slice(0, shown),
      'Không tìm thấy ai. Thử gõ ít chữ hơn, ví dụ chỉ tên gọi và năm mất. Danh sách mới có khu Tầng hầm và còn đang bổ sung, nên cũng có thể người thân chưa được nhập.');
    $('more').hidden = found.length <= shown;
  }

  /* ---------- Ngay gio ---------- */
  const today = new Date();
  let day = new Date(today.getFullYear(), today.getMonth(), today.getDate());
  const byYear = (a, b) => (a.dy || 9999) - (b.dy || 9999);
  function showDay() {
    const d = day.getDate(), m = day.getMonth() + 1;
    const isToday = day.toDateString() === today.toDateString();
    $('day-title').textContent = `${isToday ? 'Hôm nay, ngày' : 'Ngày'} ${d} tháng ${m}`;
    $('date').value = `${day.getFullYear()}-${pad(m)}-${pad(d)}`;
    fill($('day-list'), people.filter(p => p.dd === d && p.dm === m).sort(byYear),
      'Trong danh sách không có ai mất vào ngày này.');
    $('month-title').textContent = `Các ngày giỗ khác trong tháng ${m}`;
    fill($('month-list'), people.filter(p => p.dm === m && p.dd && p.dd !== d).sort((a, b) => a.dd - b.dd || byYear(a, b)),
      'Không có ngày giỗ nào khác trong tháng này.');
  }
  function moveDay(n) { day.setDate(day.getDate() + n); showDay(); }

  /* ---------- Theo day ---------- */
  function buildRows() {
    const areas = [...new Set(rows.map(r => r.area))];
    for (const a of areas) {
      const g = el('div', 'rowgroup');
      const box = el('div');
      const opt = el('optgroup');
      opt.label = `Dãy ${a}`;
      for (const r of rows.filter(x => x.area === a)) {
        if (!people.some(p => p.r === r.id)) continue;
        const b = el('button', '', r.id);
        b.type = 'button';
        b.dataset.row = r.id;
        b.addEventListener('click', () => { showRow(r.id); $('row-title').scrollIntoView({ block: 'start' }); });
        box.append(b);
        opt.append(new Option(r.id, r.id));
      }
      g.append(el('h3', '', `Dãy ${a}`), box);
      $('row-picker').append(g);
      $('f-row').append(opt);
    }
  }
  function showRow(id) {
    const list = people.filter(p => p.r === id).sort((a, b) => a.o - b.o);
    document.querySelectorAll('#row-picker button').forEach(b => b.setAttribute('aria-pressed', b.dataset.row === id));
    $('row-title').textContent = `${rowById.get(id).place}, Dãy ${id}: ${list.length} người`;
    fill($('row-list'), list);
  }

  /* ---------- Chi tiet ---------- */
  let current = null;
  function openDetail(p) {
    current = p;
    $('d-saint').textContent = p.s;
    $('d-name').textContent = p.n;
    $('d-birth').textContent = p.b || 'Chưa có';
    $('d-death').textContent = p.d || 'Chưa có';
    $('d-row').textContent = `${rowById.get(p.r).place}, Dãy ${p.r}`;
    $('d-no').textContent = `Ô ${noText(p)}`;
    const cells = [];
    for (let i = 1; i <= rowById.get(p.r).size; i++) cells.push(el('i', i >= p.o && i <= p.e ? 'on' : '', i));
    $('d-strip').replaceChildren(...cells);
    $('copy').textContent = 'Sao chép liên kết';
    $('d-msg').textContent = '';
    showReactions();
    $('detail').showModal();
  }
  $('detail').addEventListener('click', e => { if (e.target === $('detail')) $('detail').close(); });
  $('copy').addEventListener('click', async () => {
    const url = `${location.href.split('#')[0]}#o=${encodeURIComponent(current.code)}`;
    try {
      await navigator.clipboard.writeText(url);
      $('copy').textContent = 'Đã sao chép';
    } catch {
      window.prompt('Sao chép liên kết này:', url);
    }
  });

  /* ---------- Thap nen, dang hoa, cau nguyen ---------- */
  // Chi luu trong trinh duyet cua nguoi xem, khong gui di dau
  const ACTIONS = [['nen', '🕯️', 'Thắp nến'], ['hoa', '💐', 'Dâng hoa'], ['cau', '🙏', 'Cầu nguyện']];
  const STORE = 'ncps-tuong-nho';
  const dayKey = `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`;
  let mine = {}; // "ma o + ten | loai" -> { n: so lan, day: ngay gan nhat }
  try { mine = JSON.parse(localStorage.getItem(STORE)) || {}; } catch { /* trinh duyet chan luu tru */ }

  function showReactions(focusType) {
    const key = `${current.code} ${current.s} ${current.n}`;
    $('d-react').replaceChildren(...ACTIONS.map(([type, icon, label]) => {
      const id = `${key}|${type}`;
      const past = mine[id] || { n: 0, day: '' };
      const done = past.day === dayKey;
      const b = el('button', done ? 'done' : '');
      b.type = 'button';
      b.setAttribute('aria-disabled', done);
      const i = el('span', 'icon', icon);
      i.setAttribute('aria-hidden', 'true');
      b.append(i, el('span', '', label));
      if (past.n) b.append(el('small', '', `${past.n} lần`));
      b.addEventListener('click', () => {
        if (done) return;
        mine[id] = { n: past.n + 1, day: dayKey };
        try { localStorage.setItem(STORE, JSON.stringify(mine)); } catch { /* nhu tren */ }
        $('d-msg').textContent = 'Đã ghi nhớ trên máy này. Ngày mai có thể thực hiện lại.';
        showReactions(type);
      });
      return b;
    }));
    if (focusType) $('d-react').children[ACTIONS.findIndex(a => a[0] === focusType)].focus();
  }

  /* ---------- Chuyen muc ---------- */
  function showTab(name) {
    for (const t of TABS) {
      $(`p-${t}`).hidden = t !== name;
      $(`tab-${t}`).setAttribute('aria-selected', t === name);
      $(`tab-${t}`).tabIndex = t === name ? 0 : -1;
    }
  }
  function route() {
    const h = decodeURIComponent(location.hash.slice(1));
    if (h.startsWith('o=')) {
      const p = people.find(x => x.code === h.slice(2));
      showTab('tim');
      if (p) {
        $('q').value = p.code;
        search();
        if (!$('detail').open) openDetail(p);
      }
      return;
    }
    showTab(TABS.includes(h) ? h : 'tim');
  }
  document.querySelectorAll('[data-tab]').forEach((b, i, all) => {
    b.addEventListener('click', () => { history.replaceState(null, '', `#${b.dataset.tab}`); showTab(b.dataset.tab); });
    b.addEventListener('keydown', e => {
      const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
      if (!step) return;
      const next = all[(i + step + all.length) % all.length];
      next.focus();
      next.click();
    });
  });

  /* ---------- Khoi dong ---------- */
  // Vai o tren tuong duoc thap sang
  for (let i = 0; i < 260; i++) $('wall').append(el('i', i % 11 === 3 || i % 17 === 5 ? 'lit' : ''));
  $('updated').textContent = updated.split('-').reverse().join('/');
  buildRows();
  showRow(people[0].r);
  $('day-note').textContent = `Ngày giỗ lấy theo ngày mất ghi trong sổ. ${people.filter(p => !p.dd).length} người chưa có đủ ngày và tháng mất nên chưa hiện ở mục này.`;
  showDay();
  search();

  $('search').addEventListener('submit', e => { e.preventDefault(); search(); $('q').blur(); });
  ['q', 'f-row', 'f-birth', 'f-death'].forEach(id => $(id).addEventListener('input', search));
  $('clear').addEventListener('click', () => { $('search').reset(); search(); $('q').focus(); });
  $('more').addEventListener('click', () => { shown += PAGE; showResults(); });
  $('prev').addEventListener('click', () => moveDay(-1));
  $('next').addEventListener('click', () => moveDay(1));
  $('date').addEventListener('change', e => {
    if (!e.target.value) return;
    const [y, m, d] = e.target.value.split('-').map(Number);
    day = new Date(y, m - 1, d);
    showDay();
  });
  window.addEventListener('hashchange', route);
  route();
})();
