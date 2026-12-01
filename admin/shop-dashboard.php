<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
shop_only();

/* Confirm this shop account is active and its first-login password change is complete. */
$shopStmt = db()->prepare(
    'SELECT fps_id, shop_name, address, sheet_id
     FROM shops
     WHERE id = ? AND is_active = 1
     LIMIT 1'
);
$shopStmt->execute([(int)($_SESSION['shop_id'] ?? 0)]);
$shop = $shopStmt->fetch();

$forceStmt = db()->prepare(
    'SELECT must_change_password
     FROM shop_users
     WHERE id = ? AND shop_id = ? AND is_active = 1
     LIMIT 1'
);
$forceStmt->execute([
    (int)($_SESSION['shop_user_id'] ?? 0),
    (int)($_SESSION['shop_id'] ?? 0)
]);
$forceChange = $forceStmt->fetchColumn();

if ($forceChange === false || !$shop) {
    $_SESSION = [];
    session_destroy();
    header('Location: ' . APP_BASE . '/shop-login.php');
    exit;
}
if ((int)$forceChange === 1) {
    header('Location: ' . APP_BASE . '/shop-change-password.php');
    exit;
}

function myli_h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/*
 * Sheet ID is read ONLY from this authenticated shop's database record.
 * The browser cannot supply or override another shop's Sheet ID.
 */
$sheetId = trim((string)($shop['sheet_id'] ?? ''));
$rows = [];
$dataError = '';

if ($sheetId === '') {
    $dataError = 'इस दुकान के लिए Master Sheet में Sheet ID उपलब्ध नहीं है। Admin से Sheet1 का Column H जाँच करवाएँ।';
} else {
    $endpoint = 'https://myli.netlify.app/.netlify/functions/getShopData?shop=' . rawurlencode($sheetId);
    $responseBody = false;
    $httpCode = 0;

    if (function_exists('curl_init')) {
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 35,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json']
        ]);
        $responseBody = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($responseBody === false) {
            $dataError = 'Sheet server से कनेक्शन नहीं हो पाया। ' . ($curlError ?: 'Network error');
        }
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 35,
                'header' => "Accept: application/json\r\n",
                'ignore_errors' => true
            ]
        ]);
        $responseBody = @file_get_contents($endpoint, false, $context);
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $headerLine) {
                if (preg_match('/^HTTP\/\S+\s+(\d+)/i', $headerLine, $m)) {
                    $httpCode = (int)$m[1];
                }
            }
        }
        if ($responseBody === false) {
            $dataError = 'Sheet server से कनेक्शन नहीं हो पाया। Hosting पर outbound HTTPS उपलब्ध नहीं है।';
        }
    }

    if ($responseBody !== false && $dataError === '') {
        $decoded = json_decode($responseBody, true);
        if ($httpCode < 200 || $httpCode >= 300) {
            $dataError = 'Sheet server ने HTTP ' . $httpCode . ' दिया।';
        } elseif (!is_array($decoded) || ($decoded['status'] ?? '') !== 'success' || !isset($decoded['data']) || !is_array($decoded['data'])) {
            $dataError = is_array($decoded) && !empty($decoded['message'])
                ? (string)$decoded['message']
                : 'Sheet server से सही डेटा नहीं मिला। Netlify Function और Apps Script जाँचें।';
        } else {
            $rows = $decoded['data'];
        }
    }
}

$headers = [];
$bodyRows = [];
if ($rows) {
    $headers = array_values((array)($rows[0] ?? []));
    foreach (array_slice($rows, 1) as $row) {
        if (is_array($row)) $bodyRows[] = array_values($row);
    }
}
page('Shop Dashboard');
?>
<style>
.sheet-panel{margin-top:20px}
.sheet-meta{display:flex;gap:12px;flex-wrap:wrap;margin:12px 0;color:#475569}
.sheet-tools{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:14px 0}
.sheet-tools input{min-width:240px;max-width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px}
.sheet-scroll{width:100%;overflow:auto;border:1px solid #e2e8f0;border-radius:10px;background:#fff}
.sheet-table{border-collapse:collapse;width:100%;min-width:850px}
.sheet-table th{position:sticky;top:0;background:#1e3a8a;color:#fff;padding:10px 9px;text-align:left;white-space:nowrap}
.sheet-table td{padding:9px;border-bottom:1px solid #e5e7eb;white-space:nowrap;font-size:13px}
.sheet-table tbody tr:nth-child(even){background:#f8fafc}
.sheet-pagination{display:flex;gap:8px;align-items:center;justify-content:flex-end;margin-top:12px;flex-wrap:wrap}
.sheet-pagination button{padding:8px 12px;border:1px solid #cbd5e1;border-radius:7px;background:#fff;cursor:pointer}
.sheet-pagination button:disabled{opacity:.45;cursor:not-allowed}
.sheet-error{padding:14px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;border-radius:9px}
.sheet-empty{padding:20px;text-align:center;color:#64748b}
</style>

<section class="panel">
  <h1>Shop Dashboard</h1>
  <p><strong>FPS ID:</strong> <?= myli_h($shop['fps_id']) ?></p>
  <p><strong>Shop Name:</strong> <?= myli_h($shop['shop_name']) ?></p>
  <p><strong>Address:</strong> <?= myli_h($shop['address']) ?></p>
  <a class="btn btn-secondary" href="<?= myli_h(APP_BASE) ?>/shop-logout.php">Logout</a>
</section>

<section class="panel sheet-panel">
  <h2>आपकी दुकान का Sheet1 डेटा</h2>
  <?php if ($dataError !== ''): ?>
    <div class="sheet-error"><?= myli_h($dataError) ?></div>
  <?php elseif (!$headers): ?>
    <div class="sheet-empty">Sheet1 में कोई रिकॉर्ड नहीं मिला।</div>
  <?php else: ?>
    <div class="sheet-meta">
      <span><strong>कुल रिकॉर्ड:</strong> <?= count($bodyRows) ?></span>
      <span><strong>FPS ID:</strong> <?= myli_h($shop['fps_id']) ?></span>
    </div>
    <div class="sheet-tools">
      <input type="search" id="sheetSearch" placeholder="Sheet1 में खोजें..." aria-label="Sheet1 में खोजें">
      <span id="sheetCount" aria-live="polite"></span>
    </div>
    <div class="sheet-scroll">
      <table class="sheet-table" id="sheetTable">
        <thead><tr><th>क्रम</th>
          <?php foreach ($headers as $heading): ?><th><?= myli_h($heading) ?></th><?php endforeach; ?>
        </tr></thead>
        <tbody id="sheetTableBody">
        <?php foreach ($bodyRows as $index => $row): ?>
          <tr>
            <td><?= $index + 1 ?></td>
            <?php foreach ($headers as $colIndex => $_): ?>
              <td><?= myli_h($row[$colIndex] ?? '') ?></td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="sheet-pagination">
      <button type="button" id="sheetPrev">पिछला</button>
      <span id="sheetPage"></span>
      <button type="button" id="sheetNext">अगला</button>
    </div>
    <script>
    (function(){
      const body=document.getElementById('sheetTableBody');
      const search=document.getElementById('sheetSearch');
      const count=document.getElementById('sheetCount');
      const pageLabel=document.getElementById('sheetPage');
      const prev=document.getElementById('sheetPrev');
      const next=document.getElementById('sheetNext');
      const allRows=Array.from(body.querySelectorAll('tr'));
      const pageSize=100;
      let filtered=allRows.slice(), page=0;
      function render(){
        const pages=Math.max(1,Math.ceil(filtered.length/pageSize));
        page=Math.min(page,pages-1);
        allRows.forEach(row=>row.style.display='none');
        filtered.slice(page*pageSize,(page+1)*pageSize).forEach(row=>row.style.display='');
        count.textContent='दिख रहे रिकॉर्ड: '+filtered.length+' / '+allRows.length;
        pageLabel.textContent='पेज '+(page+1)+' / '+pages;
        prev.disabled=page===0; next.disabled=page>=pages-1;
      }
      search.addEventListener('input',function(){
        const q=this.value.trim().toLocaleLowerCase();
        filtered=allRows.filter(row=>row.textContent.toLocaleLowerCase().includes(q));
        page=0; render();
      });
      prev.addEventListener('click',()=>{if(page>0){page--;render();}});
      next.addEventListener('click',()=>{if((page+1)*pageSize<filtered.length){page++;render();}});
      render();
    })();
    </script>
  <?php endif; ?>
</section>
<?php endpage(); ?>
