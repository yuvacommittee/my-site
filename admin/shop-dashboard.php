<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
shop_only();

$shopStmt = db()->prepare('SELECT fps_id, shop_name, address, sheet_id FROM shops WHERE id = ? AND is_active = 1 LIMIT 1');
$shopStmt->execute([(int)($_SESSION['shop_id'] ?? 0)]);
$shop = $shopStmt->fetch();

$forceStmt = db()->prepare('SELECT must_change_password FROM shop_users WHERE id = ? AND shop_id = ? AND is_active = 1 LIMIT 1');
$forceStmt->execute([(int)($_SESSION['shop_user_id'] ?? 0), (int)($_SESSION['shop_id'] ?? 0)]);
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

function myli_old_h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$sheetId = trim((string)($shop['sheet_id'] ?? ''));
$sheetRows = [];
$dataError = '';
if ($sheetId === '') {
    $dataError = 'इस दुकान की Sheet ID Master Data में उपलब्ध नहीं है।';
} else {
    $endpoint = 'https://myli.netlify.app/.netlify/functions/getShopData?shop=' . rawurlencode($sheetId);
    $body = false;
    $status = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 35, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($body === false) $dataError = 'Sheet server से कनेक्शन नहीं हो पाया। ' . ($curlError ?: 'Network error');
    } else {
        $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 35, 'header' => "Accept: application/json\r\n", 'ignore_errors' => true]]);
        $body = @file_get_contents($endpoint, false, $ctx);
        if (isset($http_response_header)) foreach ($http_response_header as $line) if (preg_match('/^HTTP\/\S+\s+(\d+)/i', $line, $m)) $status = (int)$m[1];
        if ($body === false) $dataError = 'Sheet server से कनेक्शन नहीं हो पाया।';
    }
    if ($body !== false && $dataError === '') {
        $decoded = json_decode($body, true);
        if ($status < 200 || $status >= 300) $dataError = 'Sheet server ने HTTP ' . $status . ' दिया।';
        elseif (!is_array($decoded) || ($decoded['status'] ?? '') !== 'success' || !isset($decoded['data']) || !is_array($decoded['data'])) $dataError = is_array($decoded) && !empty($decoded['message']) ? (string)$decoded['message'] : 'Sheet से सही डेटा नहीं मिला।';
        else $sheetRows = $decoded['data'];
    }
}

$shopName = (string)($shop['shop_name'] ?? '--');
$shopNumber = (string)($shop['fps_id'] ?? '--');
$address = (string)($shop['address'] ?? '--');
$payload = json_encode($sheetRows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
if ($payload === false) $payload = '[]';

page('Shop Dashboard');
?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<style>
#reportWrapper{font-family:Arial,sans-serif;background:#f3f4f6;padding:15px;color:#111827;border-radius:10px}
#reportWrapper .header-box{background:#e5e7eb;padding:15px;border-radius:10px;text-align:center;margin-bottom:15px}
#reportWrapper .header-box h2{margin:5px}
#reportWrapper .top-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:10px}
#reportWrapper .toolbar-left,#reportWrapper .toolbar-right{display:flex;align-items:center;flex-wrap:wrap;gap:8px}
#reportWrapper .control-group{display:flex;align-items:center;gap:6px;padding:6px 9px;background:#fff;border:1px solid #d1d5db;border-radius:8px}
#reportWrapper .control-group label{font-size:13px;font-weight:700;white-space:nowrap}
#reportWrapper .control-group select{padding:7px 8px;border-radius:5px;border:1px solid #cbd5e1;background:#fff;font-size:13px;max-width:100%}
#reportWrapper .top-bar button{padding:8px 13px;border:0;border-radius:6px;margin:0;cursor:pointer;color:#fff;font-weight:700}
#reportWrapper .top-bar button:hover{filter:brightness(.94)}
#reportWrapper .excel{background:#16a34a}#reportWrapper .pdf{background:#dc2626}#reportWrapper .print{background:#2563eb}#reportWrapper .refresh{background:#f59e0b}
#reportWrapper table{width:100%;border-collapse:collapse;background:#fff}
#reportWrapper th{background:#1e3a8a;color:#fff;padding:8px;font-size:14px}
#reportWrapper td{padding:7px;border:1px solid #ddd;font-size:13px}
#reportWrapper tr:nth-child(even){background:#f9fafb}
#reportWrapper .loading{text-align:center;padding:30px;font-size:18px}
#reportWrapper .error{color:#b91c1c;text-align:center;padding:20px}
#reportWrapper .table-scroll{width:100%;overflow-x:auto}
@media(max-width:700px){#reportWrapper{padding:8px}#reportWrapper .top-bar{align-items:stretch}#reportWrapper .toolbar-left,#reportWrapper .toolbar-right{width:100%}#reportWrapper .control-group{flex:1 1 100%;justify-content:space-between}#reportWrapper .control-group select{flex:1;min-width:0}#reportWrapper .toolbar-right{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}#reportWrapper .toolbar-right button{width:100%}}
@media print{#reportWrapper{padding:0;background:#fff}#reportWrapper .top-bar{display:none!important}#reportWrapper .header-box{background:#fff;border:1px solid #ddd}#reportWrapper .table-scroll{overflow:visible}#reportWrapper .data-table thead{display:table-header-group}#reportWrapper .data-table tr{page-break-inside:avoid}}
.pdf-export-mode #reportWrapper .top-bar{display:none!important}
.pdf-export-mode #reportWrapper{background:#fff!important;color:#111!important}
.pdf-export-mode #reportWrapper table{width:100%!important;font-family:"Noto Sans Devanagari","Nirmala UI",Arial,sans-serif!important;border-collapse:collapse!important}
.pdf-export-mode #reportWrapper th{background:#17356b!important;color:#fff!important;font-family:"Noto Sans Devanagari","Nirmala UI",Arial,sans-serif!important;font-size:13px!important;font-weight:800!important;padding:9px 7px!important;line-height:1.45!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
.pdf-export-mode #reportWrapper td{color:#111!important;font-family:"Noto Sans Devanagari","Nirmala UI",Arial,sans-serif!important;font-size:12px!important;font-weight:500!important;padding:8px 7px!important;line-height:1.5!important;border:1px solid #d5deea!important}
.pdf-export-mode #reportWrapper tr:nth-child(even) td{background:#f1f5f9!important}
.pdf-export-mode #reportWrapper .header-box{background:#17356b!important;color:#fff!important;border:1px solid #31558d!important;padding:15px 12px!important;margin-bottom:14px!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
.pdf-export-mode #reportWrapper .header-box h2,.pdf-export-mode #reportWrapper .header-box p,.pdf-export-mode #reportWrapper .header-box small{color:#fff!important}
</style>
<div id="reportWrapper">
 <div class="header-box"><h2 id="shopName">दुकानदार का नाम: <?= myli_old_h($shopName) ?> | दुकान संख्या: <?= myli_old_h($shopNumber) ?></h2><p id="nikayaJila"><?= myli_old_h($address) ?></p><small>Report Generated: <span id="reportTime"></span></small></div>
 <div class="top-bar">
  <div class="toolbar-left">
   <div class="control-group"><label for="sortBy">Sort By</label><select id="sortBy"><option value="AAY" selected>AAY पहले</option><option value="PHH">PHH पहले</option></select></div>
   <div class="control-group"><label for="viewBy">View</label><select id="viewBy"><option value="ration" selected>राशन कार्ड संख्या</option><option value="name">धारक का नाम</option><option value="units">कुल यूनिट</option></select></div>
  </div>
  <div class="toolbar-right"><button class="excel" onclick="downloadExcel()">Excel</button><button class="pdf" onclick="downloadPDF()">PDF</button><button class="print" onclick="window.print()">Print</button><button class="refresh" onclick="window.location.reload()">Refresh</button></div>
 </div>
 <div id="table-container"><?php if ($dataError !== ''): ?><div class="error"><?= myli_old_h($dataError) ?></div><?php else: ?><div class="loading">डेटा लोड हो रहा है...</div><?php endif; ?></div>
</div>
<script>
const shopNumber = <?= json_encode($shopNumber, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
let originalSheetData = <?= $payload ?>;
document.getElementById('reportTime').innerText = new Date().toLocaleString();
document.getElementById('sortBy').addEventListener('change', renderSortedTable);
document.getElementById('viewBy').addEventListener('change', renderSortedTable);
function normalizeHeader(v){return String(v??'').replace(/[\s\u200B-\u200D\uFEFF]+/g,'').trim().toLowerCase()}
function findColumn(headers,candidates){const n=headers.map(normalizeHeader);for(const c of candidates){const i=n.indexOf(normalizeHeader(c));if(i!==-1)return i}return -1}
function compareHindiText(a,b){return String(a??'').trim().localeCompare(String(b??'').trim(),'hi',{numeric:true,sensitivity:'base'})}
function compareCardNumbers(a,b){return String(a??'').trim().localeCompare(String(b??'').trim(),'en',{numeric:true,sensitivity:'base'})}
function numericValue(v){const m=String(v??'').replace(/,/g,'').trim().match(/-?\d+(?:\.\d+)?/);return m?Number(m[0]):0}
function escapeHtml(v){return String(v??'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]))}
function renderSortedTable(){
 const box=document.getElementById('table-container');
 if(!Array.isArray(originalSheetData)||originalSheetData.length<2){box.innerHTML='<div class="error">No data found</div>';return}
 const headers=originalSheetData[0].map(v=>String(v??'').trim());
 const rows=originalSheetData.slice(1).filter(Array.isArray);
 const typeI=findColumn(headers,['कार्ड का प्रकार','राशन कार्ड का प्रकार','Card Type','Scheme']);
 const rationI=findColumn(headers,['राशन कार्ड संख्या','राशन कार्ड सं.','राशन कार्ड नंबर','Ration Card Number','RC Number','RC No']);
 const nameI=findColumn(headers,['धारक का नाम','राशन कार्ड धारक का नाम','Card Holder Name','Name']);
 const unitsI=findColumn(headers,['कुल यूनिट','कुल इकाई','Total Units','Units']);
 const type=document.getElementById('sortBy').value||'AAY', view=document.getElementById('viewBy').value||'ration';
 const sorted=rows.map((row,i)=>({row,i}));
 sorted.sort((a,b)=>{if(typeI!==-1){const pa=String(a.row[typeI]??'').trim().toUpperCase()===type?0:1,pb=String(b.row[typeI]??'').trim().toUpperCase()===type?0:1;if(pa!==pb)return pa-pb}let c=0;if(view==='ration'&&rationI!==-1)c=compareCardNumbers(a.row[rationI],b.row[rationI]);else if(view==='name'&&nameI!==-1)c=compareHindiText(a.row[nameI],b.row[nameI]);else if(view==='units'&&unitsI!==-1)c=numericValue(a.row[unitsI])-numericValue(b.row[unitsI]);return c||a.i-b.i});
 let html='<div class="table-scroll"><table id="reportTable" class="data-table"><thead><tr><th>क्रम</th>'+headers.map(h=>'<th>'+escapeHtml(h)+'</th>').join('')+'</tr></thead><tbody>';
 sorted.forEach((item,i)=>{html+='<tr><td>'+(i+1)+'</td>'+headers.map((_,j)=>'<td>'+escapeHtml(item.row[j])+'</td>').join('')+'</tr>'});
 html+='</tbody></table></div>';box.innerHTML=html;
}
async function downloadPDF(){if(!document.getElementById('reportTable')){alert('पहले डेटा लोड होने दें।');return}if(document.fonts&&document.fonts.ready)await document.fonts.ready;await new Promise(r=>setTimeout(r,250));document.body.classList.add('pdf-export-mode');try{const opt={margin:[0.3,0.3,0.3,0.3],filename:`report_${shopNumber}.pdf`,image:{type:'jpeg',quality:0.98},html2canvas:{scale:2,useCORS:true,scrollY:0},jsPDF:{unit:'in',format:'a4',orientation:'portrait'},pagebreak:{mode:['css','legacy'],avoid:['tr','.header-box']}};await html2pdf().set(opt).from(document.getElementById('reportWrapper')).save()}catch(e){console.error(e);alert('PDF बनाने में समस्या आई।')}finally{document.body.classList.remove('pdf-export-mode')}}
function downloadExcel(){
 const table=document.getElementById('reportTable');
 if(!table){alert('पहले डेटा लोड होने दें।');return}
 if(typeof XLSX==='undefined'){alert('Excel XLSX लाइब्रेरी लोड नहीं हुई। इंटरनेट कनेक्शन जाँचकर दोबारा प्रयास करें।');return}
 try{
  // सभी सेल को text रखें ताकि लंबे राशन कार्ड नंबर और हिंदी अक्षर सुरक्षित रहें।
  const rows=Array.from(table.rows).map(tr=>Array.from(tr.cells).map(td=>String(td.innerText??'').trim()));
  const ws=XLSX.utils.aoa_to_sheet(rows);
  ws['!cols']=rows[0].map((_,i)=>({wch:Math.min(32,Math.max(12,...rows.map(r=>(r[i]||'').length+2)))}));
  const wb=XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb,ws,'Shop Report');
  XLSX.writeFile(wb,`report_${shopNumber}.xlsx`,{bookType:'xlsx',compression:true});
 }catch(e){console.error(e);alert('XLSX Excel फाइल बनाने में समस्या आई।')}
}
<?php if ($dataError === ''): ?>renderSortedTable();<?php endif; ?>
</script>
<?php endpage(); ?>
