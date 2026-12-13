<?php
require __DIR__ . '/partials/init.php';

$staff = fn() => array_column(User::staffOptions(), 'name', 'id');
$departmentIds = []; // ticked departments, checked before the link is saved

(new CrudController([
    'table'    => 'member_links',
    'title'    => 'Registration Links',
    'singular' => 'Registration Link',
    'icon'     => 'fa-link',
    'nav'      => 'members',
    'module'   => 'members',
    'intro'    => 'Create a link for one or more departments and assign it to a staff member. They can add members, but cannot see existing ones.',
    'tabs'     => ['Members' => ['admin/members.php', 'members.view'], 'Registration Links' => ['admin/member-links.php', 'members.share']],
    'perms'    => ['view' => 'members.share', 'create' => 'members.share', 'edit' => 'members.share', 'delete' => 'members.share'],
    'select'   => MemberLink::SELECT,
    'columns'  => [
        ['key' => 'staff_name', 'label' => 'Assigned To', 'type' => 'custom', 'render' => fn($r) => '<strong class="cell-title">' . e($r['staff_name']) . '</strong><div class="cell-sub">' . ($r['assigned_to'] ? 'Staff account' : 'No account') . '</div>'],
        ['key' => 'department_names', 'label' => 'Departments', 'type' => 'custom', 'render' => fn($r) => e($r['department_names'] ?: 'Any department')],
        ['key' => 'token', 'label' => 'Link', 'type' => 'custom', 'render' => fn($r) => MemberLink::shareHtml($r)],
        ['key' => 'used', 'label' => 'Members Added', 'type' => 'custom', 'render' => fn($r) => (int) $r['used'] . ($r['max_members'] ? ' of ' . (int) $r['max_members'] : '')],
        ['key' => 'expires_at', 'label' => 'Valid Until', 'type' => 'custom', 'render' => fn($r) => e($r['expires_at'] ? format_date($r['expires_at']) : 'No expiry')],
        ['key' => 'status', 'label' => 'Status', 'type' => 'custom', 'render' => fn($r) => status_badge(MemberLink::state($r))],
    ],
    'fields'   => [
        'departments' => ['type' => 'custom', 'render' => function () {
            $html = '<div class="col-12"><fieldset><legend class="form-label">Register members into</legend><div class="check-grid" data-check-list="departments">';
            foreach (Department::options() as $d) {
                $html .= '<label class="check-pill"><input type="checkbox" name="departments[]" value="' . (int) $d['id'] . '"> ' . e($d['name']) . '</label>';
            }
            return $html . '</div><div class="form-text">For example, tick Children Ministry and Youth Ministry. Leave all unticked to allow any department.</div>'
                . '<div class="invalid-feedback" data-error-for="departments"></div></fieldset></div>';
        }],
        'assigned_to' => ['label' => 'Assign To Staff', 'type' => 'select', 'options' => $staff, 'placeholder_option' => 'Someone without an account', 'col' => 6, 'help' => 'The link also appears on their dashboard.'],
        'staff_name'  => ['label' => 'Name (if they have no account)', 'max' => 120, 'col' => 6, 'help' => 'Recorded on every member they add.'],
        'expires_at'  => ['label' => 'Valid Until', 'type' => 'date', 'default' => date('Y-m-d', strtotime('+30 days')), 'col' => 4, 'help' => 'Leave empty for no expiry.'],
        'max_members' => ['label' => 'Maximum Members', 'type' => 'number', 'step' => 1, 'col' => 4, 'help' => 'Leave empty for no limit.'],
        'status'      => ['label' => 'Status', 'type' => 'select', 'required' => true, 'options' => ['active' => 'Active', 'disabled' => 'Disabled'], 'default' => 'active', 'col' => 4],
    ],
    'owner'       => 'created_by',
    'before_save' => function (array $data, ?array $existing) use (&$departmentIds, $staff) {
        $departmentIds = array_unique(array_map('intval', array_filter((array) ($_POST['departments'] ?? []), 'is_numeric')));
        if (array_diff($departmentIds, array_column(Department::options(), 'id'))) {
            throw new ValidationError(['departments' => 'Choose from the departments listed.']);
        }
        if (!$departmentIds && !has_all_department_access()) {
            throw new ValidationError(['departments' => 'Choose at least one of your departments.']);
        }
        if ($data['assigned_to']) {
            $data['staff_name'] = mb_substr($staff()[$data['assigned_to']], 0, 120);
        } elseif ($data['staff_name'] === null) {
            throw new ValidationError(['staff_name' => 'Choose a staff account or type a name.']);
        }
        if ($data['max_members'] !== null && (!ctype_digit($data['max_members']) || (int) $data['max_members'] < 1 || (int) $data['max_members'] > 100000)) {
            throw new ValidationError(['max_members' => 'Enter a whole number from 1 to 100000.']);
        }
        if (!$existing) {
            $data['token'] = bin2hex(random_bytes(20));
        }
        return $data;
    },
    'after_save'  => function (int $id) use (&$departmentIds) {
        MemberLink::syncDepartments($id, $departmentIds);
    },
]))->handle();
