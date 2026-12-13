<?php
/**
 * JSON list for the children picker on the member form.
 *   ?parent=ID                     children already linked to this member
 *   ?department_id=ID[&parent=ID]  everyone in a department (0 = no department), youngest first
 */
require __DIR__ . '/partials/init.php';
require_permission('members.edit');

$parent = query_int('parent');
if (isset($_GET['department_id'])) {
    $department = query_int('department_id') ?: null;
    if (!can_access_department($department)) {
        abort(403, 'This department is not yours.');
    }
    $rows = DB::all('SELECT * FROM members WHERE department_id <=> ? AND id <> ? ORDER BY date_of_birth IS NULL, date_of_birth DESC, first_name', [$department, $parent]);
} else {
    $rows = array_filter(Member::children($parent), fn($m) => can_access_department($m['department_id'] === null ? null : (int) $m['department_id']));
}

json_response(['ok' => true, 'members' => array_values(array_map(fn($m) => [
    'id'   => (int) $m['id'],
    'name' => Member::fullName($m),
    'info' => $m['member_no'] . ($m['date_of_birth'] ? ' · age ' . date_diff(date_create($m['date_of_birth']), date_create())->y : ''),
    // Two parents already, and neither is this member
    'full' => $m['parent_id'] && $m['parent2_id'] && !in_array($parent, [(int) $m['parent_id'], (int) $m['parent2_id']], true),
], $rows))]);
