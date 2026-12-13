<?php
/**
 * Download the membership list.
 *   ?format=xlsx|csv[&q=&status=&department_id=]  staff with members.export (same filters as the list)
 *   ?format=xlsx|csv&link=ID                      staff the registration link is assigned to:
 *                                                 members of its departments, plus those added through it
 */
require __DIR__ . '/partials/init.php';

$format = ($_GET['format'] ?? '') === 'csv' ? 'csv' : 'xlsx';
$get = fn(string $k) => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$where = '1';
$params = [];
$name = 'members';

if ($linkId = query_int('link')) {
    $links = array_column(MemberLink::assignedTo((int) user_id()), null, 'id');
    if (!isset($links[$linkId])) {
        abort(403, 'This registration link is not assigned to you, or is no longer active.');
    }
    $departments = array_keys(MemberLink::departments($linkId));
    $where = 't.link_id = ?' . ($departments ? ' OR t.department_id IN (' . implode(',', array_map('intval', $departments)) . ')' : '');
    $params[] = $linkId;
    $name = slugify('members ' . $links[$linkId]['department_names']);
} else {
    require_permission('members.export');
    require_permission('members.view');
    if (!has_all_department_access()) {
        $where .= ' AND t.department_id IN (' . implode(',', user_department_ids() ?: [0]) . ')';
    }
    if ($get('q') !== '') {
        $where .= ' AND (' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", Member::SEARCH)) . ')';
        $params = array_fill(0, count(Member::SEARCH), '%' . $get('q') . '%');
    }
    foreach (['status', 'department_id'] as $filter) {
        if ($get($filter) !== '') {
            $where .= " AND t.$filter = ?";
            $params[] = $get($filter);
        }
    }
}

$rows = DB::all('SELECT t.*, d.name AS department_name, ' . Member::tagSql('p1') . ' AS parent_no, ' . Member::tagSql('p2') . " AS parent2_no
    FROM members t LEFT JOIN departments d ON d.id = t.department_id LEFT JOIN members p1 ON p1.id = t.parent_id LEFT JOIN members p2 ON p2.id = t.parent2_id
    WHERE $where ORDER BY t.id", $params);

// Internal notes are left out on purpose.
$columns = [
    'Member ID' => 'text', 'First Name' => 'text', 'Middle Name' => 'text', 'Last Name' => 'text', 'Gender' => 'text', 'Date of Birth' => 'date', 'Marital Status' => 'text',
    'Department' => 'text', 'Parent / Guardian' => 'text', 'Second Parent' => 'text', 'Phone' => 'text', 'Other Phone' => 'text', 'Email' => 'text', 'Address' => 'text', 'City' => 'text',
    'Nationality' => 'text', 'Occupation' => 'text', 'Emergency Contact' => 'text', 'Relationship' => 'text', 'Emergency Phone' => 'text',
    'Date Joined' => 'date', 'Previous Church' => 'text', 'Born Again' => 'text', 'Baptized' => 'text', 'Baptism Date' => 'date', 'Status' => 'text', 'Registered By' => 'text', 'Registered On' => 'date',
];
$data = array_map(fn($m) => [
    $m['member_no'], $m['first_name'], $m['middle_name'], $m['last_name'], Member::label('gender', $m['gender']), $m['date_of_birth'], Member::label('marital_status', $m['marital_status']),
    $m['department_name'], $m['parent_no'], $m['parent2_no'], $m['phone'], $m['alt_phone'], $m['email'], $m['address'], $m['city'],
    $m['nationality'], $m['occupation'], $m['emergency_name'], $m['emergency_relationship'], $m['emergency_phone'],
    $m['date_joined'], $m['previous_church'], $m['is_born_again'] ? 'Yes' : 'No', $m['is_baptized'] ? 'Yes' : 'No', $m['baptism_date'], MEMBER_STATUSES[$m['status']], $m['registered_by'], substr($m['created_at'], 0, 10),
], $rows);

$file = $format === 'csv' ? Spreadsheet::csv($columns, $data) : Spreadsheet::xlsx('Members', $columns, $data);
log_activity('export', 'members', 'Downloaded membership list (' . count($rows) . " members, $format" . ($linkId ? ', assigned link' : '') . ')');

header('Content-Type: ' . ($format === 'csv' ? 'text/csv; charset=utf-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
header('Content-Disposition: attachment; filename="' . $name . '-' . date('Y-m-d') . '.' . $format . '"');
header('Content-Length: ' . strlen($file));
header('Cache-Control: no-store');
echo $file;
