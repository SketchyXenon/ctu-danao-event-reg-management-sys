<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/organizer_helpers.php';
require_once __DIR__ . '/../backend/student_academic_helper.php';
organizer_only();

// Migration guard - return plain text so the browser shows a readable error
// instead of a broken/empty file download.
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

$type     = in_array($_GET['type'] ?? '', ['registrations', 'events'], true) ? $_GET['type'] : 'registrations';
$format   = in_array($_GET['format'] ?? '', ['csv', 'excel', 'pdf'], true) ? $_GET['format'] : 'csv';
$search   = trim($_GET['q'] ?? '');
$status_f = $_GET['status'] ?? 'all';
$event_f  = (int)($_GET['event_id'] ?? 0);
$cat_f    = (int)($_GET['category_id'] ?? 0);

$dept_matches = [];
$prog_matches  = [];
if ($type === 'registrations' && $search !== '') {
    foreach (student_department_options() as $dept_code => $dept_label) {
        if (stripos($dept_code, $search) !== false || stripos($dept_label, $search) !== false) {
            $dept_matches[] = $dept_code;
        }

        foreach (student_program_options($dept_code) as $prog_code => $prog_label) {
            if (stripos($prog_code, $search) !== false || stripos($prog_label, $search) !== false) {
                $prog_matches[] = $prog_code;
            }
        }
    }

    $dept_matches = array_values(array_unique($dept_matches));
    $prog_matches  = array_values(array_unique($prog_matches));
}

$headers = [];
$data = [];
$title = '';
$filename = 'export_' . date('Ymd_His');
$scope_label = $type === 'registrations' ? 'My Registrations' : 'My Events';

try {
    if ($type === 'registrations') {
        $where = ['e.created_by = ?'];
        $params = [$org_id];

        if ($search !== '') {
            $search_clauses = [
                'u.full_name LIKE ?',
                'u.email LIKE ?',
                'u.student_id LIKE ?',
                'e.title LIKE ?',
                'u.department LIKE ?',
                'u.program LIKE ?',
                'ec.category_name LIKE ?',
            ];
            $params = array_merge($params, [
                "%$search%",
                "%$search%",
                "%$search%",
                "%$search%",
                "%$search%",
                "%$search%",
                "%$search%",
            ]);

            if ($dept_matches) {
                $search_clauses[] = 'u.department IN (' . implode(',', array_fill(0, count($dept_matches), '?')) . ')';
                $params = array_merge($params, $dept_matches);
            }

            if ($prog_matches) {
                $search_clauses[] = 'u.program IN (' . implode(',', array_fill(0, count($prog_matches), '?')) . ')';
                $params = array_merge($params, $prog_matches);
            }

            $where[] = '(' . implode(' OR ', $search_clauses) . ')';
        }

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
                    e.title AS event_title,
                    e.date_time AS event_date,
                    e.venue,
                    ec.category_name,
                    r.status,
                    r.registered_at
             FROM registrations r
             JOIN users u ON u.user_id = r.user_id
             JOIN events e ON e.event_id = r.event_id
             LEFT JOIN event_categories ec ON ec.category_id = e.category_id
             $ws
             ORDER BY e.date_time ASC, u.full_name ASC"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $headers = [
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
        $title = 'ERMS Organizer - Registrations Report';
        $filename = 'organizer_registrations_' . date('Ymd_His');
        $scope_label = ($search !== '' || $event_f > 0 || $status_f !== 'all' || $dept_matches || $prog_matches)
            ? 'Filtered Results'
            : 'My Registrations';

        foreach ($rows as $i => $r) {
            $data[] = [
                $i + 1,
                $r['full_name'],
                $r['student_id'] ?? '',
                $r['email'],
                $r['event_title'],
                $r['category_name'] ?? '-',
                date('M d, Y g:i A', strtotime($r['event_date'])),
                $r['venue'],
                ucfirst($r['status']),
                date('M d, Y g:i A', strtotime($r['registered_at'])),
            ];
        }
    } else {
        $where = ['e.created_by = ?'];
        $params = [$org_id];

        if ($search !== '') {
            $where[] = '(e.title LIKE ? OR e.venue LIKE ? OR e.description LIKE ? OR ec.category_name LIKE ?)';
            $params = array_merge($params, [
                "%$search%",
                "%$search%",
                "%$search%",
                "%$search%",
            ]);
        }

        if ($status_f !== 'all') {
            $where[] = 'e.status = ?';
            $params[] = $status_f;
        }

        if ($cat_f > 0) {
            $where[] = 'e.category_id = ?';
            $params[] = $cat_f;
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
                    COUNT(r.registration_id) AS enrolled,
                    SUM(r.status = 'confirmed') AS confirmed,
                    SUM(r.status = 'pending') AS pending,
                    SUM(r.status = 'cancelled') AS cancelled
             FROM events e
             LEFT JOIN event_categories ec ON ec.category_id = e.category_id
             LEFT JOIN registrations r ON r.event_id = e.event_id
             $ws
             GROUP BY e.event_id
             ORDER BY e.date_time ASC"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $headers = [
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
        $title = 'ERMS Organizer - Events Report';
        $filename = 'organizer_events_' . date('Ymd_His');
        $scope_label = ($search !== '' || $status_f !== 'all' || $cat_f > 0) ? 'Filtered Results' : 'My Events';

        foreach ($rows as $i => $r) {
            $enrolled = (int)($r['enrolled'] ?? 0);
            $available = max(0, (int)$r['max_slots'] - $enrolled);
            $data[] = [
                $i + 1,
                $r['title'],
                $r['category_name'] ?? '-',
                date('M d, Y g:i A', strtotime($r['date_time'])),
                $r['venue'],
                (int)$r['max_slots'],
                $enrolled,
                (int)($r['confirmed'] ?? 0),
                (int)($r['pending'] ?? 0),
                (int)($r['cancelled'] ?? 0),
                $available,
                ucfirst($r['status']),
                $r['description'] ?? '',
                date('M d, Y', strtotime($r['created_at'])),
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

$count = count($data);
$generated = date('F j, Y \a\t g:i A');

function org_export_send_csv(string $title, string $scope_label, int $count, string $generated, array $headers, array $data, string $filename): void
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    header('Cache-Control: no-store');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [$title]);
    fputcsv($out, ['Scope: ' . $scope_label . ' | Records: ' . $count . ' | Generated: ' . $generated]);
    fputcsv($out, []);
    fputcsv($out, $headers);
    foreach ($data as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
}

function org_export_send_excel(string $title, string $scope_label, int $count, string $generated, array $headers, array $data, string $filename): void
{
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
    header('Cache-Control: no-store');

    $xe = static fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $column_count = count($headers);

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
    echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";
    echo '<Styles>
  <Style ss:ID="T"><Font ss:Bold="1" ss:Size="13" ss:Color="#ffffff"/><Interior ss:Color="#18311d" ss:Pattern="Solid"/></Style>
  <Style ss:ID="M"><Font ss:Italic="1" ss:Size="9" ss:Color="#5f6a5f"/><Interior ss:Color="#eef4ee" ss:Pattern="Solid"/></Style>
  <Style ss:ID="H"><Font ss:Bold="1" ss:Size="10" ss:Color="#ffffff"/><Interior ss:Color="#2d5a34" ss:Pattern="Solid"/><Alignment ss:Horizontal="Center"/></Style>
  <Style ss:ID="E"><Interior ss:Color="#f6faf6" ss:Pattern="Solid"/><Font ss:Size="9"/></Style>
  <Style ss:ID="O"><Interior ss:Color="#ffffff" ss:Pattern="Solid"/><Font ss:Size="9"/></Style>
  <Style ss:ID="N"><Font ss:Bold="1" ss:Size="9" ss:Color="#2d5a34"/><Alignment ss:Horizontal="Center"/></Style>
</Styles>' . "\n";
    echo '<Worksheet ss:Name="' . $xe('Organizer') . '"><Table>' . "\n";
    echo '<Column ss:Width="30"/>';
    for ($c = 1; $c < $column_count; $c++) {
        echo '<Column ss:Width="120"/>';
    }
    echo "\n";
    echo '<Row ss:Height="22"><Cell ss:MergeAcross="' . ($column_count - 1) . '" ss:StyleID="T"><Data ss:Type="String">' . $xe($title) . '</Data></Cell></Row>' . "\n";
    echo '<Row ss:Height="16"><Cell ss:MergeAcross="' . ($column_count - 1) . '" ss:StyleID="M"><Data ss:Type="String">Scope: ' . $xe($scope_label) . '  |  Records: ' . $count . '  |  Generated: ' . $xe($generated) . '</Data></Cell></Row>' . "\n";
    echo '<Row ss:Height="6"><Cell><Data ss:Type="String"></Data></Cell></Row>' . "\n";
    echo '<Row ss:Height="20">';
    foreach ($headers as $header) {
        echo '<Cell ss:StyleID="H"><Data ss:Type="String">' . $xe($header) . '</Data></Cell>';
    }
    echo '</Row>' . "\n";

    foreach ($data as $i => $row) {
        $style = ($i % 2 === 0) ? 'E' : 'O';
        echo '<Row ss:Height="16">';
        foreach ($row as $ci => $cell) {
            $cell_style = ($ci === 0) ? 'N' : $style;
            $data_type = (is_numeric($cell) && $ci !== 0) ? 'Number' : 'String';
            echo '<Cell ss:StyleID="' . $cell_style . '"><Data ss:Type="' . $data_type . '">' . $xe($cell) . '</Data></Cell>';
        }
        echo '</Row>' . "\n";
    }

    echo '</Table></Worksheet></Workbook>' . "\n";
}

function org_export_send_pdf(string $title, string $scope_label, int $count, string $generated, array $headers, array $data, string $filename): void
{
    $rows_html = '';
    foreach ($data as $i => $row) {
        $rows_html .= '<tr class="' . ($i % 2 === 0 ? 'e' : 'o') . '">';
        foreach ($row as $ci => $cell) {
            $rows_html .= '<td' . ($ci === 0 ? ' class="n"' : '') . '>' . htmlspecialchars((string)$cell, ENT_QUOTES, 'UTF-8') . '</td>';
        }
        $rows_html .= '</tr>';
    }

    $hdr_html = implode('', array_map(
        static fn($h) => '<th>' . htmlspecialchars($h, ENT_QUOTES, 'UTF-8') . '</th>',
        $headers
    ));
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($title) ?></title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 11px; color: #1d241d; background: #fff; }
    .hdr { background: linear-gradient(135deg, #142119, #2d5a34); color: #fff; padding: 18px 24px; display: flex; align-items: center; justify-content: space-between; }
    .hdr-l { display: flex; align-items: center; gap: 12px; }
    .crest { width: 40px; height: 40px; background: linear-gradient(135deg, #2d5a34, #c7a24b); border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; color: #09110b; }
    .sys { font-size: 15px; font-weight: 700; }
    .sub { font-size: 8px; color: rgba(255, 255, 255, .55); letter-spacing: .1em; text-transform: uppercase; margin-top: 2px; }
    .hdr-r { text-align: right; font-size: 9px; color: rgba(255, 255, 255, .58); line-height: 1.8; }
    .hdr-r strong { color: #c7a24b; font-size: 11px; display: block; }
    .meta { background: #eef4ee; border-bottom: 2px solid #2d5a34; padding: 9px 24px; display: flex; align-items: center; justify-content: space-between; }
    .meta-t { font-size: 13px; font-weight: 700; color: #18311d; }
    .pills { display: flex; gap: 6px; }
    .pill { background: #2d5a34; color: #fff; font-size: 8px; font-weight: 700; padding: 3px 9px; border-radius: 20px; letter-spacing: .04em; }
    .pill.g { background: #c7a24b; color: #1b1506; }
    .content { padding: 14px 24px 24px; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    thead tr { background: #18311d; }
    th { color: #fff; font-size: 8.5px; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; padding: 8px 9px; text-align: left; border-right: 1px solid rgba(255, 255, 255, .08); }
    th:first-child { text-align: center; width: 30px; }
    tr.e { background: #f8fbf8; }
    tr.o { background: #fff; }
    td { padding: 6px 9px; border-bottom: 1px solid #e6ece6; font-size: 9.5px; vertical-align: middle; }
    td.n { text-align: center; font-weight: 700; color: #2d5a34; }
    .foot { margin-top: 16px; padding: 10px 24px; border-top: 1px solid #dde5dd; display: flex; justify-content: space-between; font-size: 8.5px; color: #8a928a; }
    .no-data { text-align: center; padding: 40px; color: #8a928a; font-style: italic; }
    .actions { position: fixed; bottom: 18px; right: 18px; display: flex; gap: 8px; z-index: 999; }
    .btn-p { background: #2d5a34; color: #fff; border: none; padding: 9px 20px; border-radius: 7px; font-size: 12px; font-weight: 600; cursor: pointer; box-shadow: 0 4px 12px rgba(45, 90, 52, .35); }
    .btn-c { background: #e8efe8; color: #444; border: none; padding: 9px 16px; border-radius: 7px; font-size: 12px; font-weight: 600; cursor: pointer; }
    @media print {
      .actions { display: none !important; }
      .hdr, .meta, thead tr, tr.e { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body>
  <div class="hdr">
    <div class="hdr-l">
      <div class="crest">CTU</div>
      <div>
        <div class="sys">Event Registration &amp; Management System</div>
        <div class="sub">Cebu Technological University - Organizer</div>
      </div>
    </div>
    <div class="hdr-r">
      <strong><?= htmlspecialchars($title) ?></strong>
      <span>Generated: <?= htmlspecialchars($generated) ?></span>
      <span>By: <?= htmlspecialchars($GLOBALS['organizer']['full_name'] ?? 'Organizer') ?></span>
    </div>
  </div>

  <div class="meta">
    <div class="meta-t"><?= htmlspecialchars($scope_label) ?> Report</div>
    <div class="pills">
      <span class="pill"><?= $count ?> Records</span>
      <span class="pill g"><?= htmlspecialchars($scope_label) ?></span>
    </div>
  </div>

  <div class="content">
    <?php if (empty($data)): ?>
      <div class="no-data">No records found for the selected filters.</div>
    <?php else: ?>
      <table>
        <thead>
          <tr><?= $hdr_html ?></tr>
        </thead>
        <tbody><?= $rows_html ?></tbody>
      </table>
    <?php endif; ?>
  </div>

  <div class="foot">
    <span>ERMS - Cebu Technological University</span>
    <span><?= $count ?> record<?= $count !== 1 ? 's' : '' ?></span>
    <span><?= htmlspecialchars($generated) ?></span>
  </div>

  <div class="actions">
    <button class="btn-c" type="button" id="pdfCloseBtn">Close</button>
    <button class="btn-p" type="button" id="pdfPrintBtn">Print / Save PDF</button>
  </div>

  <script <?= csp_nonce_attr() ?>>
    (function () {
      var closeBtn = document.getElementById('pdfCloseBtn');
      var printBtn = document.getElementById('pdfPrintBtn');

      if (closeBtn) {
        closeBtn.addEventListener('click', function () {
          window.close();
        });
      }

      if (printBtn) {
        printBtn.addEventListener('click', function () {
          window.print();
        });
      }

      window.addEventListener('load', function () {
        setTimeout(function () {
          window.print();
        }, 800);
      });
    })();
  </script>
</body>
</html>
<?php
}

if ($format === 'csv') {
    org_export_send_csv($title, $scope_label, $count, $generated, $headers, $data, $filename);
    exit;
}

if ($format === 'excel') {
    org_export_send_excel($title, $scope_label, $count, $generated, $headers, $data, $filename);
    exit;
}

if ($format === 'pdf') {
    org_export_send_pdf($title, $scope_label, $count, $generated, $headers, $data, $filename);
    exit;
}

http_response_code(400);
exit('Unsupported export format.');
