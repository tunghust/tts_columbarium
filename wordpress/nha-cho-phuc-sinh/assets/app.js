(() => {
  'use strict';

  // Menu dien thoai va iPad cua giao dien web bao loi roi dung han khi trang dang xem khong co
  // trong menu (khong co .current-menu-item). Khi do ta tu mo/dong menu thay cho giao dien.
  document.addEventListener('click', e => {
    if (!e.target.closest || !e.target.closest('.menu_mb_action')) return;
    const menu = document.getElementById('main-menu');
    if (!menu || menu.querySelector('.current-menu-item a')) return;
    e.stopImmediatePropagation();
    menu.style.maxHeight = menu.style.maxHeight ? '' : `${menu.scrollHeight}px`;
  }, true);
  const cfg = window.NCPS;
  const host = document.getElementById('ncps');
  if (!cfg || !host) return;
  // Ngay theo gio Viet Nam; tinh o trinh duyet vi trang co the nam trong bo nho dem
  const todayKey = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Ho_Chi_Minh' }).format(new Date());
  const headers = cfg.nonce ? { 'X-WP-Nonce': cfg.nonce } : {};
  async function api(url, body) {
    const res = await fetch(url, body
      ? { method: 'POST', headers: { ...headers, 'Content-Type': 'application/json' }, body: JSON.stringify(body) }
      : { headers });
    const data = await res.json().catch(() => null);
    if (!res.ok || !data) throw new Error((data && data.message) || 'Chưa kết nối được, xin thử lại.');
    return data;
  }

  api(cfg.people).then(start).catch(() => {
    host.textContent = 'Chưa mở được danh sách. Xin tải lại trang.';
  });

  function start({ people, rows, updated }) {
  const root = host.attachShadow({ mode: 'open' });
  root.append(document.getElementById('ncps-template').content.cloneNode(true));
  const $ = id => root.getElementById(id);
  // Doi CSS tai xong moi hien, tranh nhay giao dien
  const page = root.querySelector('.page');
  const css = root.querySelector('link');
  if (!css.sheet) {
    page.style.visibility = 'hidden';
    const show = () => { page.style.visibility = ''; };
    css.addEventListener('load', show);
    css.addEventListener('error', show);
  }
  const PAGE = 30;
  const TABS = ['tim', 'gio', 'day'];

  const fold = s => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
  const words = s => s.split(/[\s.,&+()]+/).filter(Boolean);
  const pad = n => String(n).padStart(2, '0');

  const rowById = new Map(rows.map(r => [`${r.place}|${r.id}`, r]));
  // Tang ham giu ma ngan AA-19; khu khac them NN- de hai khu khong trung ma
  people.forEach(p => {
    p.key = `${p.p}|${p.r}`;
    p.code = `${p.p === cfg.places[0] ? '' : 'NN-'}${p.r}-${p.o}`;
    p.exact = words(`${p.s} ${p.n}`.toLowerCase().normalize('NFC'));
    p.plain = p.exact.map(fold);
    p.given = p.plain[p.plain.length - 1];
    p.extra = [p.b, p.d, String(p.by || ''), String(p.dy || ''), fold(p.code), fold(`${p.r}-${p.o}`)].filter(Boolean);
  });

  const open = cfg.places.filter(x => people.some(p => p.p === x));
  const waiting = cfg.places.filter(x => !open.includes(x));
  const waitingText = waiting.length ? ` Khu ${waiting.join(', ')} đang chờ thống kê.` : '';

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
    who.append(el('b', '', `${p.s} ${p.n}`.trim()), el('span', '', lifeText(p)), el('span', 'where', p.p));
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
    const place = $('f-place').value;
    const birth = yearRange($('f-birth').value);
    const death = yearRange($('f-death').value);
    shown = PAGE;

    if (!tokens.length && !row && !place && !birth && !death) {
      found = [];
      $('count').textContent = `Danh sách hiện có ${people.length.toLocaleString('vi-VN')} người ở ${open.join(' và ')}.${waitingText}`;
      $('results').replaceChildren();
      $('more').hidden = true;
      return;
    }
    found = people
      .map(p => ({ p, s: score(p, tokens) }))
      .filter(({ p, s }) => s
        && (!row || p.key === row)
        && (!place || p.p === place)
        && (!birth || (p.by >= birth[0] && p.by <= birth[1]))
        && (!death || (p.dy >= death[0] && p.dy <= death[1])))
      .sort((a, b) => b.s - a.s)
      .map(x => x.p);
    $('count').textContent = found.length ? `Tìm thấy ${found.length} người.` : '';
    showResults();
  }
  function showResults() {
    fill($('results'), found.slice(0, shown),
      'Không tìm thấy ai. Thử gõ ít chữ hơn, ví dụ chỉ tên gọi và năm mất. Danh sách còn đang bổ sung, nên cũng có thể người thân chưa được nhập.');
    $('more').hidden = found.length <= shown;
  }

  /* ---------- Ngay gio ---------- */
  const today = new Date(`${todayKey}T00:00:00`);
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
    $('row-note').textContent = waitingText.trim();
    if (open.length > 1) {
      $('place-filter').hidden = false;
      $('f-place').append(...open.map(x => new Option(x, x)));
    }
    for (const place of open) {
    $('row-picker').append(el('h2', '', place));
    const here = rows.filter(r => r.place === place && people.some(p => p.key === `${r.place}|${r.id}`));
    for (const a of [...new Set(here.map(r => r.area))]) {

      const g = el('div', 'rowgroup');
      const box = el('div');
      const opt = el('optgroup');
      opt.label = open.length > 1 ? `${place}, Dãy ${a}` : `Dãy ${a}`;
      for (const r of here.filter(x => x.area === a)) {
        const key = `${place}|${r.id}`;
        const b = el('button', '', r.id);
        b.type = 'button';
        b.dataset.row = key;
        b.addEventListener('click', () => { showRow(key); $('row-title').scrollIntoView({ block: 'start' }); });
        box.append(b);
        opt.append(new Option(r.id, key));
      }
      g.append(el('h3', '', `Dãy ${a}`), box);
      $('row-picker').append(g);
      $('f-row').append(opt);
    }
    }
  }
  function showRow(id) {
    const list = people.filter(p => p.key === id).sort((a, b) => a.o - b.o);
    root.querySelectorAll('#row-picker button').forEach(b => b.setAttribute('aria-pressed', b.dataset.row === id));
    $('row-title').textContent = `${rowById.get(id).place}, Dãy ${rowById.get(id).id}: ${list.length} người`;
    fill($('row-list'), list);
  }

  // Dung ?o= va ?muc= thay cho #, vi script cua giao dien web doc phan # nhu mot bo chon CSS
  function pageUrl(params) {
    const u = new URL(location.href);
    u.hash = '';
    u.searchParams.delete('o');
    u.searchParams.delete('muc');
    Object.entries(params).forEach(([k, v]) => u.searchParams.set(k, v));
    return u.href;
  }

  /* ---------- Chi tiet ---------- */

  let current = null;
  function openDetail(p) {
    current = p;
    $('d-saint').textContent = p.s;
    $('d-name').textContent = p.n;
    $('d-birth').textContent = p.b || 'Chưa có';
    $('d-death').textContent = p.d || 'Chưa có';
    $('d-row').textContent = `${p.p}, Dãy ${p.r}`;
    $('d-no').textContent = `Ô ${noText(p)}`;
    const cells = [];
    for (let i = 1; i <= rowById.get(p.key).size; i++) cells.push(el('i', i >= p.o && i <= p.e ? 'on' : '', i));
    $('d-strip').replaceChildren(...cells);
    $('copy').textContent = 'Sao chép liên kết';
    $('d-msg').textContent = '';
    showEdit(false);
    showReactions();
    loadTotals(p);
    $('detail').showModal();
  }
  $('detail').addEventListener('click', e => { if (e.target === $('detail')) $('detail').close(); });
  $('copy').addEventListener('click', async () => {
    const url = pageUrl({ o: current.code });
    try {
      await navigator.clipboard.writeText(url);
      $('copy').textContent = 'Đã sao chép';
    } catch {
      window.prompt('Sao chép liên kết này:', url);
    }
  });

  /* ---------- Thap nen, dang hoa, cau nguyen ---------- */
  // May chu luu tung luot (moi nguoi xem, moi loai, mot lan moi ngay) va tra ve tong so.
  // Trinh duyet chi nho ma ngau nhien cua may nay va nhung gi da lam hom nay.
  const ACTIONS = [['nen', '🕯️', 'Thắp nến'], ['hoa', '💐', 'Dâng hoa'], ['cau', '🙏', 'Cầu nguyện']];
  const STORE = 'ncps-tuong-nho';
  const newId = () => [...crypto.getRandomValues(new Uint8Array(16))].map(b => b.toString(16).padStart(2, '0')).join('');
  let mine = {};
  try { mine = JSON.parse(localStorage.getItem(STORE)) || {}; } catch { /* trinh duyet chan luu tru */ }
  if (!/^[a-f0-9]{32}$/.test(mine.visitor)) mine = { visitor: newId() };
  if (mine.day !== todayKey) mine = { visitor: mine.visitor, day: todayKey, done: [] };
  const remember = () => { try { localStorage.setItem(STORE, JSON.stringify(mine)); } catch { /* nhu tren */ } };
  remember();
  const totals = new Map(); // id nguoi -> { nen, hoa, cau }
  let sending = false;

  function loadTotals(p) {
    const url = new URL(cfg.reactions);
    url.searchParams.set('person', p.id);
    api(url.href).then(t => { totals.set(p.id, t); if (current === p && !sending) showReactions(); }).catch(() => {});
  }
  function showReactions(focusType) {
    const p = current;
    const total = totals.get(p.id) || {};
    $('d-react').replaceChildren(...ACTIONS.map(([type, icon, label]) => {
      const id = `${p.id}|${type}`;
      const done = mine.done.includes(id);
      const b = el('button', done ? 'done' : '');
      b.type = 'button';
      b.setAttribute('aria-disabled', done);
      const i = el('span', 'icon', icon);
      i.setAttribute('aria-hidden', 'true');
      b.append(i, el('span', '', label));
      if (total[type]) b.append(el('small', '', `${total[type].toLocaleString('vi-VN')} lượt`));
      b.addEventListener('click', async () => {
        if (done || sending) return;
        sending = true;
        let message;
        try {
          totals.set(p.id, await api(cfg.reactions, { person: p.id, type, visitor: mine.visitor }));
          mine.done.push(id);
          remember();
          message = `Đã ghi nhận: ${label}. Ngày mai có thể thực hiện lại.`;
        } catch (e) {
          message = e.message;
        }
        sending = false;
        if (current !== p) return;
        $('d-msg').textContent = message;
        showReactions(type);
      });
      return b;
    }));
    if (focusType) $('d-react').children[ACTIONS.findIndex(a => a[0] === focusType)].focus();
  }

  /* ---------- Cap nhat thong tin ---------- */
  function showEdit(on) {
    $('view').hidden = on;
    $('edit').hidden = !on;
    $('detail').setAttribute('aria-labelledby', on ? 'e-title' : 'd-name');
    $('detail').scrollTop = 0;
  }
  function editMessage(text, isError) {
    $('e-msg').textContent = text;
    $('e-msg').className = isError ? 'error' : '';
  }
  $('edit-open').addEventListener('click', () => {
    const p = current;
    $('e-who').textContent = `${`${p.s} ${p.n}`.trim()} · ${p.p}, Dãy ${p.r}, Ô ${noText(p)}`;
    $('e-saint').value = p.s;
    $('e-name').value = p.n;
    $('e-birth').value = p.b;
    $('e-death').value = p.d;
    $('e-row').replaceChildren(...rows.map(r => new Option(open.length > 1 ? `${r.id} (${r.place})` : r.id, `${r.place}|${r.id}`)));
    $('e-row').value = p.key;
    $('e-cell').value = p.o;
    $('e-note').value = '';
    $('e-send').disabled = false;
    editMessage('');
    showEdit(true);
    $('e-saint').focus({ preventScroll: true });
  });
  $('e-cancel').addEventListener('click', () => { showEdit(false); $('edit-open').focus(); });
  $('edit').addEventListener('submit', async e => {
    e.preventDefault();
    const p = current;
    const [place, row] = $('e-row').value.split('|');
    $('e-send').disabled = true;
    editMessage('Đang gửi…');
    try {
      await api(cfg.requests, {
        person: p.id,
        values: {
          saint: $('e-saint').value, name: $('e-name').value, birth: $('e-birth').value, death: $('e-death').value,
          place, row_code: row, cell_no: $('e-cell').value,
        },
        note: $('e-note').value,
        sender: $('e-sender').value,
        contact: $('e-contact').value,
        website: $('e-website').value,
      });
      if (current !== p) return;
      showEdit(false);
      $('d-msg').textContent = 'Đã gửi yêu cầu. Cảm ơn bạn, giáo xứ sẽ xem và cập nhật sau khi duyệt.';
      $('edit-open').focus();
    } catch (err) {
      if (current !== p) return;
      editMessage(err.message, true);
      $('e-send').disabled = false;
    }
  });

  /* ---------- Chuyen muc ---------- */
  function showTab(name) {
    for (const t of TABS) {
      $(`p-${t}`).hidden = t !== name;
      $(`tab-${t}`).setAttribute('aria-selected', t === name);
      $(`tab-${t}`).tabIndex = t === name ? 0 : -1;
    }
  }
  function route() {
    const q = new URLSearchParams(location.search);
    const code = q.get('o');
    const tab = q.get('muc');
    showTab(!code && TABS.includes(tab) ? tab : 'tim');
    const p = code && people.find(x => x.code === code);
    if (p) {
      $('q').value = p.code;
      search();
      openDetail(p);
    }
  }
  root.querySelectorAll('[data-tab]').forEach((b, i, all) => {
    b.addEventListener('click', () => { history.replaceState(null, '', pageUrl({ muc: b.dataset.tab })); showTab(b.dataset.tab); });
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
  if (people.length) showRow(people[0].key);
  $('day-note').textContent = `Ngày giỗ lấy theo ngày mất ghi trong sổ. ${people.filter(p => !p.dd).length} người chưa có đủ ngày và tháng mất nên chưa hiện ở mục này.`;
  showDay();
  search();

  $('search').addEventListener('submit', e => { e.preventDefault(); search(); $('q').blur(); });
  ['q', 'f-place', 'f-row', 'f-birth', 'f-death'].forEach(id => $(id).addEventListener('input', search));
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
  route();
  }
})();
