<?php
require __DIR__ . '/partials/init.php';

$children = []; // ticked in the children picker, checked before the parent is saved
$postedIds = fn(string $key) => can('members.edit') ? array_filter((array) ($_POST[$key] ?? []), 'is_numeric') : [];

(new CrudController([
    'table'       => 'members',
    'title'       => 'Members',
    'singular'    => 'Member',
    'icon'        => 'fa-address-book',
    'intro'       => 'The church membership register. Click a name to see the full record.',
    'tabs'        => ['Members' => ['admin/members.php', 'members.view'], 'Registration Links' => ['admin/member-links.php', 'members.share']],
    'perms'       => ['view' => 'members.view', 'create' => 'members.create', 'edit' => 'members.edit', 'delete' => 'members.delete'],
    'select'      => 'SELECT t.*, CONCAT(t.first_name, " ", t.last_name) AS name, d.name AS department_name, ' . Member::tagSql('p1') . ' AS parent_no, ' . Member::tagSql('p2') . ' AS parent2_no,
        (SELECT COUNT(*) FROM members c WHERE c.parent_id = t.id OR c.parent2_id = t.id) AS children
        FROM members t LEFT JOIN departments d ON d.id = t.department_id LEFT JOIN members p1 ON p1.id = t.parent_id LEFT JOIN members p2 ON p2.id = t.parent2_id',
    'search'      => fn(string $q) => Member::searchSql($q, 't', true),
    'header_html' => function () {
        if (!can('members.export')) {
            return '';
        }
        $filters = array_filter(array_intersect_key($_GET, array_flip(['q', 'status', 'department_id'])), 'is_string');
        return Member::downloadButtons($filters, array_filter($filters) ? 'Download these results' : 'Download full list');
    },
    'search_hint' => 'Search by member ID or name…',
    'order'       => 'COALESCE(t.parent_id, t.id) DESC, t.parent_id IS NOT NULL, t.date_of_birth, t.id', // children directly under their parent
    'filters'     => [
        'status'        => ['label' => 'Statuses', 'options' => MEMBER_STATUSES],
        'department_id' => ['label' => 'Departments', 'options' => fn() => array_column(Department::options(), 'name', 'id')],
    ],
    'scope'       => 'department_id',
    'owner'       => 'created_by',
    'modal_size'  => 'modal-xl',
    'columns'     => [
        ['key' => 'photo', 'label' => '', 'type' => 'custom', 'render' => fn($r) => Member::photo($r)],
        ['key' => 'name', 'label' => 'Name', 'type' => 'custom', 'render' => function ($r) {
            $family = $r['parent_no'] ? 'Child of ' . implode(' and ', array_map(fn($p) => explode(' – ', $p, 2)[1], array_filter([$r['parent_no'], $r['parent2_no']])))
                : Member::label('gender', $r['gender']);
            if ($r['children']) {
                $family .= ' · ' . $r['children'] . ((int) $r['children'] === 1 ? ' child' : ' children');
            }
            return '<div class="' . ($r['parent_no'] ? 'member-child' : '') . '"><a class="cell-title" href="' . e(url('admin/member.php?id=' . $r['id'])) . '">' . e(Member::fullName($r)) . '</a><div class="cell-sub">' . e($family) . '</div></div>';
        }],
        ['key' => 'member_no', 'label' => 'Member ID', 'type' => 'custom', 'render' => fn($r) => '<span class="role-pill text-nowrap">' . e($r['member_no']) . '</span>'],
        ['key' => 'phone', 'label' => 'Phone', 'type' => 'excerpt'],
        ['key' => 'department_name', 'label' => 'Department', 'type' => 'excerpt'],
        ['key' => 'date_joined', 'label' => 'Joined', 'type' => 'date'],
        ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
    ],
    'fields'      => Member::fields(),
    'before_save' => function (array $data, ?array $existing) use (&$children, $postedIds) {
        $data = Member::prepare($data, $existing);
        try {
            $children = Member::checkChildren($postedIds('children'), $data + ['id' => $existing['id'] ?? 0]);
        } catch (ValidationError $e) {
            Upload::delete($data['photo'] ?? null);
            throw $e;
        }
        if (!$existing) {
            $data['registered_by'] = current_user()['full_name'];
        }
        return $data;
    },
    'after_save'  => function (int $id, array $data, bool $isNew) use (&$children, $postedIds) {
        Member::syncChildren($id, $children, $postedIds('children_before'));
        if ($isNew) {
            Member::assignNumber($id);
        }
    },
]))->handle();
