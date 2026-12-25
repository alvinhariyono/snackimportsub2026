<?php
require_once __DIR__ . '/auth.php';
$user = current_user();
?>
<!doctype html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>SnackImportSubb — Batch POS</title>
  <style>
    :root {
      --bg: #f6f7f9;
      --card: #fff;
      --ink: #111827;
      --muted: #6b7280;
      --line: #e5e7eb;
      --accent: #111827;
    }

    * {
      box-sizing: border-box;
      font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif
    }

    body {
      margin: 0;
      background: var(--bg);
      color: var(--ink)
    }

    header {
      background: #fff;
      border-bottom: 1px solid var(--line);
      padding: 12px 20px;
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      align-items: center;
      justify-content: space-between
    }

    .brand {
      font-weight: 700;
      font-size: 17px
    }

    nav {
      display: flex;
      gap: 6px;
      flex-wrap: wrap
    }

    nav button {
      border: 1px solid var(--line);
      background: #fff;
      padding: 7px 12px;
      border-radius: 8px;
      cursor: pointer;
      font-size: 13px
    }

    nav button.active {
      background: var(--accent);
      color: #fff;
      border-color: var(--accent)
    }

    main {
      max-width: 1240px;
      margin: 18px auto;
      padding: 0 16px
    }

    .card {
      background: var(--card);
      border: 1px solid var(--line);
      border-radius: 12px;
      padding: 16px;
      margin-bottom: 14px
    }

    .row {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
      gap: 10px;
      margin-bottom: 10px
    }

    input,
    select,
    textarea {
      width: 100%;
      padding: 8px 10px;
      border: 1px solid var(--line);
      border-radius: 8px;
      font-size: 13px
    }

    button.btn {
      background: var(--accent);
      color: #fff;
      border: 0;
      padding: 8px 14px;
      border-radius: 8px;
      cursor: pointer;
      font-size: 13px
    }

    button.btn-sm {
      padding: 5px 9px;
      font-size: 12px;
      border-radius: 6px;
      border: 1px solid var(--line);
      background: #fff;
      cursor: pointer
    }

    button.danger {
      background: #fee2e2;
      color: #991b1b;
      border-color: #fecaca
    }

    table {
      width: 100%;
      border-collapse: collapse;
      font-size: 13px
    }

    th,
    td {
      border-bottom: 1px solid var(--line);
      padding: 8px;
      text-align: left;
      vertical-align: top
    }

    .badge {
      display: inline-block;
      padding: 2px 8px;
      border-radius: 999px;
      font-size: 11px;
      font-weight: 600
    }

    .priority {
      background: #fef3c7;
      color: #92400e
    }

    .regular {
      background: #f3f4f6;
      color: #374151
    }

    .paid {
      background: #dcfce7;
      color: #166534
    }

    .partial {
      background: #fef9c3;
      color: #854d0e
    }

    .unpaid {
      background: #fee2e2;
      color: #991b1b
    }

    .overpaid {
      background: #dbeafe;
      color: #1e40af
    }

    .kpis {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 12px;
      margin-bottom: 12px
    }

    .kpi {
      border: 1px solid var(--line);
      border-radius: 10px;
      padding: 12px;
      background: #fafafa
    }

    .kpi .val {
      font-size: 18px;
      font-weight: 700;
      margin-top: 4px
    }

    .hidden {
      display: none
    }
  </style>
</head>

<body>
  <header>
    <div class="brand">SnackImportSubb</div>
    <?php if ($user) : ?>
      <nav id="tabs">
        <button data-tab="orders" class="active">Transaksi & Nota</button>
        <button data-tab="purchasing">Purchasing</button>
        <button data-tab="packing">Packing & Logistic</button>
        <button data-tab="revenue">Revenue</button>
        <button data-tab="master">Batch, Customer & Biaya</button>
      </nav>
      <div style="font-size:12px;display:flex;gap:8px;align-items:center">
        <span><b><?= htmlspecialchars($user['username']) ?></b> (<?= htmlspecialchars($user['role']) ?>)</span>
        <button class="btn-sm" onclick="logout()">Logout</button>
      </div>
    <?php endif; ?>
  </header>

  <main>
    <?php if (!$user) : ?>
      <div class="card" style="max-width:420px;margin:40px auto">
        <h3 style="margin-top:0">Login SnackImportSubb</h3>
        <p style="font-size:12px;color:var(--muted)">Default: <b>superadmin</b> / <b>admin123</b> atau <b>staff1</b> / <b>staff123</b></p>
        <form id="loginForm">
          <div class="row">
            <div><label>Username</label><input name="username" required value="superadmin"></div>
          </div>
          <div class="row">
            <div><label>Password</label><input type="text" name="password" required value="admin123"></div>
          </div>
          <button class="btn" type="submit">Masuk</button>
        </form>
      </div>
    <?php else : ?>
      <div class="card" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
        <label style="font-size:13px"><b>Batch Aktif:</b></label>
        <select id="activeBatch" style="max-width:360px" onchange="onBatchChange()"></select>
        <span id="batchMeta" style="font-size:12px;color:var(--muted)"></span>
      </div>

      <section id="tab-orders" class="card">
        <h3 style="margin-top:0">Transaksi & Nota (1 Nota / Customer / Batch)</h3>
        <div class="row">
          <select id="ordCustomer"></select>
          <select id="ordProduct"></select>
          <input type="number" id="ordQty" min="0" value="1">
          <select id="ordStatusItem">
            <option value="pending">pending</option>
            <option value="fulfilled">fulfilled</option>
            <option value="out_of_stock">out_of_stock</option>
          </select>
          <button class="btn" onclick="saveOrderItem()">Simpan / Update Item</button>
        </div>
        <div id="ordersList"></div>
      </section>

      <section id="tab-purchasing" class="card hidden">
        <h3 style="margin-top:0">Purchasing Batch (Kurs Manual)</h3>
        <div id="purchasingList"></div>
      </section>

      <section id="tab-packing" class="card hidden">
        <h3 style="margin-top:0">Packing & Logistic</h3>
        <form id="shipmentForm" enctype="multipart/form-data" class="row">
          <select id="shipOrderId" name="order_id" required></select>
          <input name="courier_brand" required placeholder="Brand Logistik (JNE, J&T, Paxel)">
          <input name="tracking_no" required placeholder="Nomor Resi">
          <input type="file" name="packing_photo" accept="image/*" required>
          <button class="btn" type="submit">Simpan & Kirim</button>
        </form>
        <div id="packingList"></div>
      </section>

      <section id="tab-revenue" class="card hidden">
        <h3 style="margin-top:0">Revenue & Net Profit</h3>
        <div class="row" style="max-width:300px">
          <select id="revMode" onchange="loadRevenue()">
            <option value="batch">Per Batch</option>
            <option value="month">Per Bulan</option>
            <option value="year">Per Tahun</option>
          </select>
        </div>
        <div class="kpis" id="revKpis"></div>
        <div id="revTable"></div>
      </section>

      <section id="tab-master" class="card hidden">
        <h3 style="margin-top:0">Batch Baru</h3>
        <div class="row">
          <input id="bCode" placeholder="BATCH-2027-JP02">
          <input id="bOrigin" placeholder="Osaka">
          <input type="date" id="bStart">
          <input type="date" id="bEnd">
          <button class="btn" onclick="createBatch()">Tambah Batch</button>
        </div>
        <hr>
        <h3>Customer Baru</h3>
        <div class="row">
          <input id="cName" placeholder="Nama">
          <input id="cCity" placeholder="Kota">
          <input id="cAddr" placeholder="Alamat">
          <select id="cTier">
            <option value="regular">regular</option>
            <option value="priority">priority</option>
          </select>
          <input id="cNotes" placeholder="Catatan">
          <button class="btn" onclick="createCustomer()">Tambah Customer</button>
        </div>
        <hr>
        <h3>Harga Produk di Batch Aktif</h3>
        <div class="row">
          <select id="bpProduct"></select>
          <input type="number" id="bpBuy" placeholder="Ref Beli IDR">
          <input type="number" id="bpSell" placeholder="Jual Batch IDR">
          <button class="btn" onclick="saveBatchProduct()">Simpan Harga</button>
        </div>
        <hr>
        <h3>Biaya Perjalanan & Bagasi Batch Aktif</h3>
        <div class="row">
          <select id="expType">
            <option value="ticket">ticket</option>
            <option value="hotel_transport">hotel_transport</option>
            <option value="baggage">baggage</option>
            <option value="other">other</option>
          </select>
          <input type="number" id="expAmount" placeholder="Nominal IDR">
          <input type="number" step="0.001" id="expWeight" placeholder="Berat KG">
          <input id="expNotes" placeholder="Keterangan">
          <button class="btn" onclick="createExpense()">Tambah Biaya</button>
        </div>
      </section>
    <?php endif; ?>
  </main>

  <script>
    const ROLE = <?= json_encode($user['role'] ?? '') ?>;
    const rp = n => 'Rp ' + Number(n || 0).toLocaleString('id-ID');

    async function api(action, opts = {}) {
      const res = await fetch('api.php?action=' + encodeURIComponent(action), opts);
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'Error');
      return data;
    }

    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
      loginForm.onsubmit = async e => {
        e.preventDefault();
        try {
          await api('login', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json'
            },
            body: JSON.stringify(Object.fromEntries(new FormData(loginForm)))
          });
          location.reload();
        } catch (err) {
          alert(err.message);
        }
      };
    }

    async function logout() {
      await api('logout');
      location.reload();
    }

    document.querySelectorAll('#tabs button').forEach(btn => {
      btn.onclick = () => {
        document.querySelectorAll('#tabs button').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        document.querySelectorAll('main section').forEach(s => s.classList.add('hidden'));
        document.getElementById('tab-' + btn.dataset.tab).classList.remove('hidden');
        if (btn.dataset.tab === 'purchasing') loadPurchasing();
        if (btn.dataset.tab === 'packing') loadOrders();
        if (btn.dataset.tab === 'revenue') loadRevenue();
      };
    });

    let STATE = {
      batches: [],
      customers: [],
      products: [],
      orders: []
    };

    async function initApp() {
      if (!document.getElementById('activeBatch')) return;
      const d = await api('bootstrap');
      STATE = {
        ...STATE,
        batches: d.batches,
        customers: d.customers,
        products: d.products
      };
      document.getElementById('activeBatch').innerHTML = d.batches.map(b => `<option value="${b.id}">${b.code} (${b.origin_city}) [${b.status}]</option>`).join('');
      document.getElementById('ordCustomer').innerHTML = d.customers.map(c => `<option value="${c.id}">${c.name} - ${c.tier}</option>`).join('');
      const prodOpts = d.products.map(p => `<option value="${p.id}">${p.sku} - ${p.name}</option>`).join('');
      document.getElementById('ordProduct').innerHTML = prodOpts;
      document.getElementById('bpProduct').innerHTML = prodOpts;
      onBatchChange();
    }

    function currentBatchId() {
      return Number(document.getElementById('activeBatch').value || 0);
    }

    function onBatchChange() {
      const b = STATE.batches.find(x => Number(x.id) === currentBatchId());
      document.getElementById('batchMeta').textContent = b ? `Periode label: ${b.start_date} s/d ${b.end_date} (order susulan tetap dibuka)` : '';
      loadOrders();
    }

    async function loadOrders() {
      const batchId = currentBatchId();
      if (!batchId) return;
      const d = await api('orders&batch_id=' + batchId);
      STATE.orders = d.orders;

      let html = '<table><thead><tr><th>Nota</th><th>Customer</th><th>Status</th><th>Tagihan Valid</th><th>Bayar</th><th>Aksi</th></tr></thead><tbody>';
      for (const o of d.orders) {
        const itemsTxt = (o.items || []).map(i => `${i.name} x${i.qty_ordered} (${i.item_status})`).join('<br>');
        html += `<tr>
      <td><b>${o.invoice_no}</b><br><small>${itemsTxt}</small></td>
      <td>${o.customer_name} <span class="badge ${o.tier}">${o.tier}</span><br><small>${o.city}</small></td>
      <td>${o.status} <span class="badge ${o.payment_status}">${o.payment_status}</span></td>
      <td>${rp(o.billable_total_idr)}</td>
      <td><input type="number" id="paid_${o.id}" value="${o.paid_amount_idr}" style="width:120px"></td>
      <td>
        <select id="st_${o.id}" style="width:90px">
          <option value="active" ${o.status==='active'?'selected':''}>active</option>
          <option value="done" ${o.status==='done'?'selected':''}>done</option>
        </select>
        <button class="btn-sm" onclick="updatePayment(${o.id})">Simpan</button>
        ${ROLE==='admin_super' ? `<button class="btn-sm danger" onclick="softDel('orders',${o.id})">Soft Del</button>` : ''}
      </td>
    </tr>`;
      }
      html += '</tbody></table>';
      document.getElementById('ordersList').innerHTML = html;

      const pendingShip = d.orders.filter(o => o.shipping_status !== 'shipped');
      document.getElementById('shipOrderId').innerHTML = pendingShip.map(o => `<option value="${o.id}">${o.invoice_no} - ${o.customer_name} [${o.payment_status}]</option>`).join('');

      let pHtml = '<table><thead><tr><th>Nota</th><th>Customer</th><th>Bayar</th><th>Kirim</th><th>Resi & Foto</th></tr></thead><tbody>';
      for (const o of d.orders) {
        const warn = o.payment_status !== 'paid' ? `<span class="badge unpaid">Belum Lunas (${rp(Math.max(0, o.billable_total_idr - o.paid_amount_idr))})</span>` : `<span class="badge paid">Lunas</span>`;
        pHtml += `<tr>
      <td>${o.invoice_no}</td><td>${o.customer_name}</td><td>${warn}</td><td>${o.shipping_status || 'pending'}</td>
      <td>${o.tracking_no ? `${o.courier_brand}: ${o.tracking_no}<br><a href="${o.packing_photo_path}" target="_blank">Foto Packing</a>` : '-'}</td>
    </tr>`;
      }
      pHtml += '</tbody></table>';
      document.getElementById('packingList').innerHTML = pHtml;
    }

    async function saveOrderItem() {
      await api('upsert_order_item', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          batch_id: currentBatchId(),
          customer_id: Number(document.getElementById('ordCustomer').value),
          product_id: Number(document.getElementById('ordProduct').value),
          qty_ordered: Number(document.getElementById('ordQty').value),
          item_status: document.getElementById('ordStatusItem').value
        })
      });
      loadOrders();
    }

    async function updatePayment(orderId) {
      await api('update_order_payment_status', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          order_id: orderId,
          paid_amount_idr: Number(document.getElementById('paid_' + orderId).value),
          status: document.getElementById('st_' + orderId).value
        })
      });
      loadOrders();
    }

    async function loadPurchasing() {
      const d = await api('purchasing&batch_id=' + currentBatchId());
      let html = '<table><thead><tr><th>Produk</th><th>Butuh</th><th>Sisa</th><th>Beli</th><th>Kosong</th><th>Curr</th><th>Kurs</th><th>FX</th><th>IDR</th><th>Total</th><th>Aksi</th></tr></thead><tbody>';
      for (const i of d.items) {
        html += `<tr>
      <td><b>${i.name}</b><br><small>${i.sku}</small></td>
      <td>${i.qty_needed}</td><td><b>${i.qty_remaining}</b></td>
      <td><input id="pb_${i.id}" type="number" value="${i.qty_bought}" style="width:65px"></td>
      <td><input id="pu_${i.id}" type="number" value="${i.qty_unavailable}" style="width:65px"></td>
      <td><input id="pc_${i.id}" value="${i.currency}" style="width:60px"></td>
      <td><input id="pf_${i.id}" type="number" step="0.0001" value="${i.fx_rate}" style="width:85px"></td>
      <td><input id="pp_${i.id}" type="number" step="0.01" value="${i.unit_price_fx}" style="width:85px"></td>
      <td>${rp(i.unit_price_idr)}</td><td>${rp(i.total_buy_idr)}</td>
      <td><button class="btn-sm" onclick="savePurch(${i.id})">Simpan</button></td>
    </tr>`;
      }
      html += '</tbody></table>';
      document.getElementById('purchasingList').innerHTML = html;
    }

    async function savePurch(id) {
      await api('save_purchasing', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          id,
          qty_bought: Number(document.getElementById('pb_' + id).value),
          qty_unavailable: Number(document.getElementById('pu_' + id).value),
          currency: document.getElementById('pc_' + id).value,
          fx_rate: Number(document.getElementById('pf_' + id).value),
          unit_price_fx: Number(document.getElementById('pp_' + id).value)
        })
      });
      loadPurchasing();
      loadOrders();
    }

    const shipmentForm = document.getElementById('shipmentForm');
    if (shipmentForm) {
      shipmentForm.onsubmit = async e => {
        e.preventDefault();
        const fd = new FormData(shipmentForm);
        const ord = STATE.orders.find(o => String(o.id) === String(fd.get('order_id')));
        if (ord && ord.payment_status !== 'paid' && !confirm(`Nota ${ord.invoice_no} berstatus ${ord.payment_status}. Tetap kirim?`)) return;
        try {
          await api('save_shipment', {
            method: 'POST',
            body: fd
          });
          shipmentForm.reset();
          loadOrders();
        } catch (err) {
          alert(err.message);
        }
      };
    }

    async function loadRevenue() {
      const mode = document.getElementById('revMode').value;
      const q = mode === 'batch' ? `revenue&mode=batch&batch_id=${currentBatchId()}` : `revenue&mode=${mode}`;
      const d = await api(q);
      const sum = k => d.rows.reduce((a, b) => a + Number(b[k] || 0), 0);
      document.getElementById('revKpis').innerHTML = `
    <div class="kpi"><div>Estimated Sales</div><div class="val">${rp(sum('estimated_sales_idr'))}</div></div>
    <div class="kpi"><div>Sudah Dibayar</div><div class="val">${rp(sum('paid_idr'))}</div></div>
    <div class="kpi"><div>Belum Dibayar</div><div class="val">${rp(sum('unpaid_idr'))}</div></div>
    <div class="kpi"><div>Net Profit</div><div class="val">${rp(sum('net_profit_idr'))}</div></div>
  `;
      let html = '<table><thead><tr><th>Periode/Batch</th><th>Estimated</th><th>Sudah Bayar</th><th>Belum Bayar</th><th>Purchasing</th><th>Biaya</th><th>Net Profit</th></tr></thead><tbody>';
      for (const r of d.rows) {
        html += `<tr><td>${r.label}</td><td>${rp(r.estimated_sales_idr)}</td><td>${rp(r.paid_idr)}</td><td>${rp(r.unpaid_idr)}</td><td>${rp(r.purchasing_idr)}</td><td>${rp(r.expenses_idr)}</td><td><b>${rp(r.net_profit_idr)}</b></td></tr>`;
      }
      html += '</tbody></table>';
      document.getElementById('revTable').innerHTML = html;
    }

    async function createBatch() {
      await api('save_batch', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          code: bCode.value,
          origin_city: bOrigin.value,
          start_date: bStart.value,
          end_date: bEnd.value,
          status: 'open'
        })
      });
      initApp();
    }
    async function createCustomer() {
      await api('save_customer', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          name: cName.value,
          city: cCity.value,
          address: cAddr.value,
          tier: cTier.value,
          notes: cNotes.value
        })
      });
      initApp();
    }
    async function saveBatchProduct() {
      await api('save_batch_product', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          batch_id: currentBatchId(),
          product_id: Number(bpProduct.value),
          buy_price_idr: Number(bpBuy.value),
          sell_price_idr: Number(bpSell.value)
        })
      });
      alert('Harga batch tersimpan');
    }
    async function createExpense() {
      await api('save_expense', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          batch_id: currentBatchId(),
          expense_type: expType.value,
          amount_idr: Number(expAmount.value),
          weight_kg: expWeight.value,
          notes: expNotes.value
        })
      });
      alert('Biaya batch tersimpan');
    }
    async function softDel(table, id) {
      if (!confirm('Soft delete data ini?')) return;
      await api('soft_delete', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          table,
          id
        })
      });
      loadOrders();
    }

    initApp();
  </script>
</body>

</html>