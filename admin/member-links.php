<?php
require __DIR__ . '/partials/init.php';

(new CrudController([
    'table'    => 'member_links',
    'title'    => 'Registration Links',
    'singular' => 'Registration Link',
    'icon'     => 'fa-link',
    'nav'      => 'members',
    'module'   => 'members',
    'intro'    => 'Share a link with a staff member so they can add members without an account. They cannot see existing members.',
    'tabs'     => ['Members' => ['admin/members.php', 'members.view'], 'Registration Links' => ['admin/member-links.php', 'members.share']],
    'perms'    => ['view' => 'members.share', 'create' => 'members.share', 'edit' => 'members.share', 'delete' => 'members.share'],
    'select'   => 'SELECT t.*, t.staff_name AS name, (SELECT COUNT(*) FROM members m WHERE m.link_id = t.id) AS used FROM member_links t',
    'columns'  => [
        ['key' => 'staff_name', 'label' => 'Shared With'],
        ['key' => 'token', 'label' => 'Link', 'type' => 'custom', 'render' => function ($r) {
            $link = url(MemberLink::path($r['token']));
            $text = 'Please use this link to register members of ' . setting('church_name') . ': ' . $link;
            return '<div class="member-link"><input class="form-control form-control-sm" readonly value="' . e($link) . '" aria-label="Registration link" onfocus="this.select()">'
                . '<button type="button" class="btn-icon" data-copy="' . e($link) . '" title="Copy link" aria-label="Copy link"><i class="fa-regular fa-copy"></i></button>'
                . '<a class="btn-icon" href="https://wa.me/?text=' . e(rawurlencode($text)) . '" target="_blank" rel="noopener" title="Share on WhatsApp" aria-label="Share on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a></div>';
        }],
        ['key' => 'used', 'label' => 'Members Added', 'type' => 'custom', 'render' => fn($r) => (int) $r['used'] . ($r['max_members'] ? ' of ' . (int) $r['max_members'] : '')],
        ['key' => 'expires_at', 'label' => 'Valid Until', 'type' => 'custom', 'render' => fn($r) => e($r['expires_at'] ? format_date($r['expires_at']) : 'No expiry')],
        ['key' => 'status', 'label' => 'Status', 'type' => 'custom', 'render' => fn($r) => status_badge(MemberLink::state($r))],
    ],
    'fields'   => [
        'staff_name'  => ['label' => 'Staff Member\'s Name', 'required' => true, 'max' => 120, 'help' => 'Recorded on every member added through this link.'],
        'expires_at'  => ['label' => 'Valid Until', 'type' => 'date', 'default' => date('Y-m-d', strtotime('+30 days')), 'col' => 4, 'help' => 'Leave empty for no expiry.'],
        'max_members' => ['label' => 'Maximum Members', 'type' => 'number', 'step' => 1, 'col' => 4, 'help' => 'Leave empty for no limit.'],
        'status'      => ['label' => 'Status', 'type' => 'select', 'required' => true, 'options' => ['active' => 'Active', 'disabled' => 'Disabled'], 'default' => 'active', 'col' => 4],
    ],
    'owner'       => 'created_by',
    'before_save' => function (array $data, ?array $existing) {
        if ($data['max_members'] !== null && (!ctype_digit($data['max_members']) || (int) $data['max_members'] < 1 || (int) $data['max_members'] > 100000)) {
            throw new ValidationError(['max_members' => 'Enter a whole number from 1 to 100000.']);
        }
        if (!$existing) {
            $data['token'] = bin2hex(random_bytes(20));
        }
        return $data;
    },
]))->handle();
