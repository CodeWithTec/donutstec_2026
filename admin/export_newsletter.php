<?php
/**
 * Newsletter CSV export — isolated so headers are clean.
 * No HTML output, no layout, just the file.
 */
require_once __DIR__ . '/includes/guard.php';

$db = Database::getConnection();

$rows = $db->query("SELECT email, subscribed_at, is_active FROM newsletter ORDER BY subscribed_at DESC")->fetchAll();

/* Clean any accidental output that may have been buffered */
while (ob_get_level()) ob_end_clean();

/* Filename */
$filename = 'newsletter_' . date('Ymd_His') . '.csv';

/* Headers — UTF-8 BOM for Excel compatibility */
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');

/* UTF-8 BOM — makes Excel open it correctly on Windows/Mac */
fwrite($out, "\xEF\xBB\xBF");

/* Header row */
fputcsv($out, ['Email', 'Subscribed At', 'Active']);

/* Data rows */
foreach ($rows as $r) {
    fputcsv($out, [
        $r['email'],
        date('Y-m-d H:i:s', strtotime($r['subscribed_at'])),
        $r['is_active'] ? 'Yes' : 'No',
    ]);
}

fclose($out);
exit;