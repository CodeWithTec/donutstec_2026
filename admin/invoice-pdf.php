<?php
/**
 * Invoice PDF / printable — admin version.
 * - Tries Dompdf if installed
 * - Falls back to printable HTML if not (default on Homebrew PHP)
 * - Shows clear errors instead of blank page
 */
require_once __DIR__ . '/includes/guard.php';
$db = Database::getConnection();

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    set_flash('danger', 'Missing invoice ID.');
    redirect(BASE_URL . '/admin/invoices.php');
}

$stmt = $db->prepare("
  SELECT i.*, p.title AS project_title, p.id AS project_id,
         u.full_name AS client_name, u.email AS client_email,
         u.company_name, u.phone
  FROM invoices i
  JOIN projects p ON i.project_id = p.id
  JOIN users u ON p.client_id = u.id
  WHERE i.id = ? LIMIT 1
");
$stmt->execute([$id]);
$inv = $stmt->fetch();

if (!$inv) {
    set_flash('danger', 'Invoice not found.');
    redirect(BASE_URL . '/admin/invoices.php');
}

/* Fetch site settings for header */
$site = [];
foreach ($db->query("SELECT setting_key, setting_value FROM settings") as $r) {
    $site[$r['setting_key']] = $r['setting_value'];
}

/* Build HTML (this MUST always return non-empty) */
$html = build_invoice_html($inv, $site);

/* Try Dompdf */
$dompdfReady = false;
$autoload = DTC_ROOT . '/vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
    $dompdfReady = class_exists('Dompdf\\Dompdf');
}

if ($dompdfReady) {
    try {
        $dompdf = new Dompdf\Dompdf(['isRemoteEnabled' => true]);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $dompdf->stream('invoice-' . $inv['invoice_no'] . '.pdf', ['Attachment' => true]);
        exit;
    } catch (Throwable $e) {
        /* Fall through to HTML fallback with error notice */
        $html = str_replace('</body>', '<div style="background:#fff3cd;padding:10px;font-size:12px;">PDF engine error: ' . e($e->getMessage()) . '</div></body>', $html);
    }
}

/* Fallback: printable HTML */
header('Content-Type: text/html; charset=UTF-8');
echo $html;
echo '<script>window.addEventListener("load",()=>window.print());</script>';
exit;


/* ================================================================
 * SHARED TEMPLATE
 * ================================================================ */
function build_invoice_html(array $inv, array $site): string
{
    $statusColor = ['paid'=>'#28a745','unpaid'=>'#ffc107','overdue'=>'#dc3545','cancelled'=>'#6c757d'][$inv['status']] ?? '#6c757d';

    $clientCompany = $inv['company_name'] ? htmlspecialchars($inv['company_name']) : '';
    $clientPhone   = $inv['phone'] ? htmlspecialchars($inv['phone']) : '';
    $notes         = !empty($inv['notes']) ? nl2br(htmlspecialchars($inv['notes'])) : '';
    $dueDate       = !empty($inv['due_date']) ? date('M d, Y', strtotime($inv['due_date'])) : '—';
    $createdDate   = !empty($inv['created_at']) ? date('M d, Y', strtotime($inv['created_at'])) : date('M d, Y');
    $amount        = number_format((float)$inv['amount'], 2);
    $invoiceNo     = htmlspecialchars($inv['invoice_no']);
    $projectTitle  = htmlspecialchars($inv['project_title']);
    $clientName    = htmlspecialchars($inv['client_name']);
    $clientEmail   = htmlspecialchars($inv['client_email']);

    $siteName    = htmlspecialchars($site['site_name'] ?? 'DonutsTecLiberia');
    $siteEmail   = htmlspecialchars($site['site_email'] ?? 'info@donutstec.com');
    $sitePhone   = htmlspecialchars($site['site_phone'] ?? '');
    $siteAddress = htmlspecialchars($site['site_address'] ?? 'Monrovia, Liberia');

    return '<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Invoice ' . $invoiceNo . '</title>
<style>
  @page { margin: 40px; }
  body { font-family: DejaVu Sans, Segoe UI, Arial, sans-serif; color: #212529; margin: 0; padding: 40px; }
  .header { display: flex; justify-content: space-between; border-bottom: 3px solid #151B54; padding-bottom: 16px; }
  .brand h1 { margin: 0; color: #151B54; font-size: 26px; }
  .brand .sub { color: #6C757D; font-size: 12px; margin-top: 4px; }
  .inv-title { text-align: right; }
  .inv-title h2 { margin: 0; color: #151B54; font-size: 22px; letter-spacing: 2px; }
  .inv-title .num { margin-top: 4px; font-weight: 700; }
  .inv-title .status { margin-top: 4px; color: ' . $statusColor . '; font-weight: 700; text-transform: uppercase; font-size: 12px; }
  .meta { display: flex; justify-content: space-between; margin: 30px 0; font-size: 13px; }
  .meta .label { color: #6C757D; font-size: 11px; text-transform: uppercase; margin-bottom: 4px; letter-spacing: 1px; }
  table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 13px; }
  th { background: #151B54; color: #fff; padding: 10px; text-align: left; font-weight: 600; }
  td { padding: 10px; border: 1px solid #ddd; }
  .total-row td { font-weight: 700; font-size: 15px; }
  .notes { margin-top: 20px; font-size: 12px; color: #6C757D; }
  .footer { margin-top: 60px; text-align: center; color: #6C757D; font-size: 11px; }
  .badge { display:inline-block; padding: 3px 10px; border-radius: 4px; font-size: 11px; font-weight: 700; color:#fff; background:' . $statusColor . '; text-transform: uppercase; }
</style>
</head>
<body>

<div class="header">
  <div class="brand">
    <h1>' . $siteName . '</h1>
    <div class="sub">' . $siteAddress . ' &middot; ' . $siteEmail . ($sitePhone ? ' &middot; ' . $sitePhone : '') . '</div>
  </div>
  <div class="inv-title">
    <h2>INVOICE</h2>
    <div class="num">' . $invoiceNo . '</div>
    <div class="status">' . htmlspecialchars($inv['status']) . '</div>
  </div>
</div>

<div class="meta">
  <div>
    <div class="label">Billed To</div>
    <strong>' . $clientName . '</strong><br>
    ' . ($clientCompany ? $clientCompany . '<br>' : '') . '
    ' . $clientEmail . '<br>
    ' . ($clientPhone ? $clientPhone : '') . '
  </div>
  <div style="text-align:right;">
    <div class="label">Issued / Due</div>
    ' . $createdDate . '<br>
    Due ' . $dueDate . '
  </div>
</div>

<table>
  <thead>
    <tr><th>Description</th><th style="text-align:right;">Amount</th></tr>
  </thead>
  <tbody>
    <tr>
      <td>Software development — ' . $projectTitle . '</td>
      <td style="text-align:right;">$' . $amount . '</td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="total-row">
      <td style="text-align:right;">TOTAL</td>
      <td style="text-align:right;font-size:18px;">$' . $amount . '</td>
    </tr>
  </tfoot>
</table>

' . ($notes ? '<div class="notes">' . $notes . '</div>' : '') . '

<div class="footer">
  Thank you for your business! &mdash; ' . $siteName . '
</div>

</body>
</html>';
}