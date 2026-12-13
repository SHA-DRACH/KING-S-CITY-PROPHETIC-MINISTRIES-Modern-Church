<?php
/** Full record of one member (printable). */
require __DIR__ . '/partials/init.php';
require_permission('members.view');

$m = DB::one('SELECT m.*, d.name AS department_name FROM members m LEFT JOIN departments d ON d.id = m.department_id WHERE m.id = ?', [query_int('id')]);
if (!$m || !can_access_department($m['department_id'] === null ? null : (int) $m['department_id'])) {
    abort(404, 'Member not found or outside your department.');
}
$parents = array_filter(array_map(fn($pid) => $pid ? Member::find((int) $pid) : null, [$m['parent_id'], $m['parent2_id']]));
$children = Member::children((int) $m['id']);
$familyRow = function (array $p, string $relation): string {
    $name = e(Member::fullName($p));
    if (can_access_department($p['department_id'] === null ? null : (int) $p['department_id'])) {
        $name = '<a class="cell-title" href="' . e(url('admin/member.php?id=' . $p['id'])) . '">' . $name . '</a>';
    }
    $age = $p['date_of_birth'] ? ' · age ' . date_diff(date_create($p['date_of_birth']), date_create())->y : '';
    return '<li class="list-row">' . Member::photo($p) . '<div>' . $name . '<div class="cell-sub">' . e("$relation · {$p['member_no']}$age") . '</div></div></li>';
};
$yesNo = fn($v) => $v ? 'Yes' : 'No';
$sections = [
    'Personal Information' => [
        'Gender'         => Member::label('gender', $m['gender']),
        'Date of Birth'  => format_date($m['date_of_birth']) . ($m['date_of_birth'] ? ' (age ' . date_diff(date_create($m['date_of_birth']), date_create())->y . ')' : ''),
        'Marital Status' => Member::label('marital_status', $m['marital_status']),
        'Nationality'    => $m['nationality'],
        'Occupation'     => $m['occupation'],
    ],
    'Contact Details' => [
        'Phone'       => $m['phone'],
        'Other Phone' => $m['alt_phone'],
        'Email'       => $m['email'],
        'Address'     => implode(', ', array_filter([$m['address'], $m['city']])),
    ],
    'Emergency Contact' => [
        'Name'         => $m['emergency_name'],
        'Relationship' => $m['emergency_relationship'],
        'Phone'        => $m['emergency_phone'],
    ],
    'Church Information' => [
        'Date Joined'     => format_date($m['date_joined']),
        'Department'      => $m['department_name'],
        'Previous Church' => $m['previous_church'],
        'Born Again'      => $yesNo($m['is_born_again']),
        'Baptized'        => $yesNo($m['is_baptized']) . ($m['baptism_date'] ? ' (' . format_date($m['baptism_date']) . ')' : ''),
        'Registered By'   => $m['registered_by'],
        'Registered On'   => format_date($m['created_at']),
    ],
];

admin_header('Member Record', 'members');
?>
<div class="page-head no-print">
  <a class="btn btn-light" href="<?= e(url('admin/members.php')) ?>"><i class="fa-solid fa-arrow-left"></i> All Members</a>
  <div class="d-flex gap-2">
    <?php if (can('members.create')): ?><a class="btn btn-gold" href="<?= e(url('admin/members.php?new=1&parent=' . $m['id'])) ?>"><i class="fa-solid fa-child"></i> Add Child</a><?php endif; ?>
    <button type="button" class="btn btn-navy" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
  </div>
</div>
<div class="panel accent-gold mb-4 d-flex flex-wrap align-items-center gap-4">
  <?= Member::photo($m, 'lg') ?>
  <div>
    <h1 class="h3 mb-2"><?= e(Member::fullName($m)) ?></h1>
    <span class="role-pill"><?= e($m['member_no']) ?></span> <?= status_badge($m['status']) ?>
  </div>
</div>
<?php if ($parents || $children): ?>
<section class="panel mb-4"><h2 class="panel-title">Family</h2><ul class="list-clean">
  <?php foreach ($parents as $p) echo $familyRow($p, 'Parent / Guardian'); ?>
  <?php foreach ($children as $c) echo $familyRow($c, ['male' => 'Son', 'female' => 'Daughter'][$c['gender']]); ?>
</ul></section>
<?php endif; ?>
<div class="row g-4">
  <?php foreach ($sections as $title => $rows): ?>
    <div class="col-lg-6"><section class="panel h-100"><h2 class="panel-title"><?= e($title) ?></h2>
      <dl class="info-list"><?php foreach ($rows as $label => $value): ?><dt><?= e($label) ?></dt><dd><?= e(trim((string) $value) ?: '—') ?></dd><?php endforeach; ?></dl>
    </section></div>
  <?php endforeach; ?>
  <?php if ($m['notes']): ?><div class="col-12"><section class="panel"><h2 class="panel-title">Internal Notes</h2><div class="quote-box"><?= nl2br_e($m['notes']) ?></div></section></div><?php endif; ?>
</div>
<?php
admin_footer();
