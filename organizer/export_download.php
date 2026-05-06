<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/organizer_helpers.php';
organizer_only();

// Migration guard — return plain text so the browser shows a readable error
// instead of a broken/empty file download
if (!org_db_ready($pdo)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Export failed: database migration has not been run yet.\n\n";
    echo "Ask your administrator to run db/migrate_add_organizer.sql in phpMyAdmin.\n";
    echo "Then return to the Export page and try again.";
    exit;
}

$organizer = current_user();
$org_id    = $organizer['id'];

$type    = in_array($_GET['type']   ?? '', ['registrations', 'events']) ? $_GET['type']   : 'registrations';
$format  = in_array($_GET['format'] ?? '', ['csv', 'excel'])            ? $_GET['format'] : 'csv';
$event_f = (int)($_GET['event_id']  ?? 0);
$status_f = $_GET['status'] ?? 'all';

$headers  = [];
$data     = [];
$filename = 'export_' . date('Ymd_His');

try {

    if ($type === 'registrations') {
        $where  = ['e.created_by = ?'];
        $params = [$org_id];

        if ($event_f > 0) {
            $where[] = 'r.event_id = ?';
            $params[] = $event_f;
        }
        if ($status_f !== 'all') {
            $where[] = 'r.status = ?';
            $params[] = $status_f;
        }
        $ws = 'WHERE ' . implode(' AND ', $where);

        $stmt = $pdo->prepare(
            "SELECT r.registration_id,
                    u.full_name,
                    u.student_id,
                    u.email,
                    e.title       AS event_title,
                    e.date_time   AS event_date,
                    e.venue,
                    ec.category_name,
                    r.status,
                    r.registered_at
             FROM   registrations r
             JOIN   users              u  ON u.user_id    = r.user_id
             JOIN   events             e  ON e.event_id   = r.event_id
             LEFT JOIN event_categories ec ON ec.category_id = e.category_id
             $ws
             ORDER BY e.date_time ASC, u.full_name ASC"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $headers  = [
            '#',
            'Student Name',
            'Student ID',
            'Email',
            'Event',
            'Category',
            'Event Date',
            'Venue',
            'Registration Status',
            'Registered At',
        ];
        $filename = 'registrations_' . date('Ymd_His');

        foreach ($rows as $i => $r) {
            $data[] = [
                $i + 1,
                $r['full_name'],
                $r['student_id'] ?? '',
                $r['email'],
                $r['event_title'],
                $r['category_name'] ?? '',
                date('Y-m-d H:i', strtotime($r['event_date'])),
                $r['venue'],
                ucfirst($r['status']),
                date('Y-m-d H:i', strtotime($r['registered_at'])),
            ];
        }

    } else {
        // Events export
        $where  = ['e.created_by = ?'];
        $params = [$org_id];

        if ($status_f !== 'all') {
            $where[] = 'e.status = ?';
            $params[] = $status_f;
        }
        $ws = 'WHERE ' . implode(' AND ', $where);

        $stmt = $pdo->prepare(
            "SELECT e.event_id,
                    e.title,
                    ec.category_name,
                    e.date_time,
                    e.venue,
                    e.max_slots,
                    e.status,
                    e.description,
                    e.created_at,
                    COUNT(r.registration_id)                                  AS enrolled,
                    SUM(r.status = 'confirmed')                               AS confirmed,
                    SUM(r.status = 'pending')                                 AS pending,
                    SUM(r.status = 'cancelled')                               AS cancelled
             FROM   events              e
             LEFT JOIN event_categories ec ON ec.category_id = e.category_id
             LEFT JOIN registrations    r  ON r.event_id     = e.event_id
             $ws
             GROUP BY e.event_id
             ORDER BY e.date_time ASC"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $headers  = [
            '#',
            'Title',
            'Category',
            'Date & Time',
            'Venue',
            'Max Slots',
            'Enrolled',
            'Confirmed',
            'Pending',
            'Cancelled',
            'Available Slots',
            'Status',
            'Description',
            'Created At',
        ];
        $filename = 'events_' . date('Ymd_His');

        foreach ($rows as $i => $r) {
            $enrolled   = (int)$r['enrolled'];
            $available  = max(0, (int)$r['max_slots'] - $enrolled);
            $data[] = [
                $i + 1,
                $r['title'],
                $r['category_name'] ?? '',
                date('Y-m-d H:i', strtotime($r['date_time'])),
                $r['venue'],
                (int)$r['max_slots'],
                $enrolled,
                (int)($r['confirmed'] ?? 0),
                (int)($r['pending']   ?? 0),
                (int)($r['cancelled'] ?? 0),
                $available,
                ucfirst($r['status']),
                $r['description'] ?? '',
                date('Y-m-d', strtotime($r['created_at'])),
            ];
        }
    }

} catch (PDOException $e) {
    error_log('Organizer export_download: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Export failed due to a database error.\n";
    echo "Please try again or contact your administrator.\n\n";
    echo "Error reference: " . date('Y-m-d H:i:s');
    exit;
}

// ── Send file ─────────────────────────────────────────────
$mime = $format === 'excel' ? 'application/vnd.ms-excel' : 'text/csv';
$ext  = $format === 'excel' ? '.xls' : '.csv';

header('Content-Type: '        . $mime . '; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . $ext . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
// UTF-8 BOM — makes Excel open the file correctly on Windows
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, $headers);
foreach ($data as $row) {
    fputcsv($out, $row);
}
fclose($out);
exit;
