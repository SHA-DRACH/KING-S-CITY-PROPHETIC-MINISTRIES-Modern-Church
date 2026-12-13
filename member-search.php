<?php
/**
 * Public member search. Visitors see name, member ID and department of active adult
 * members only; staff with members.view are taken to the full record instead.
 */
require __DIR__ . '/includes/bootstrap.php';

$q = mb_substr(trim((string) input('q')), 0, 100);

if (can('members.view')) {
    $found = $q === '' ? [] : Member::search($q, false, 2);
    redirect(count($found) === 1 ? 'admin/member.php?id=' . $found[0]['id'] : 'admin/members.php?q=' . rawurlencode($q));
}

header('X-Robots-Tag: noindex, nofollow');

$results = [];
$message = '';
$key = 'member_search:' . client_ip();
if ($q !== '') {
    if (!preg_match('/^(KCPM-)?\d+$/i', $q) && mb_strlen(implode('', Member::searchWords($q))) < 3) {
        $message = 'Please type at least 3 letters of the name, or the full member ID.';
    } elseif (rate_limited($key, 30, 60)) { // stops the register being copied by repeated searches
        $message = 'You have searched many times recently. Please try again a little later.';
    } else {
        rate_hit($key);
        $results = Member::search($q, true, 10);
        $message = $results ? '' : 'No member found. Check the spelling or the ID. Children are not shown here.';
    }
}
$staffLink = 'admin/login.php?next=' . rawurlencode((string) parse_url(url('member-search.php'), PHP_URL_PATH) . '?q=' . rawurlencode($q));

$page = ['title' => 'Find a Member', 'nav' => 'members'];
require __DIR__ . '/includes/header.php';
echo page_banner('Find a Member', 'Search by member ID or name');
echo member_search_form($q);
?>
<section class="section">
  <div class="container" style="max-width:860px">
    <?php if ($message): ?><p class="text-center lead-text" role="status"><?= e($message) ?></p><?php endif; ?>
    <?php foreach ($results as $m): ?>
      <article class="member-result">
        <h2><?= e(Member::fullName($m)) ?></h2>
        <dl>
          <div><dt>Member ID</dt><dd><?= e($m['member_no']) ?></dd></div>
          <div><dt>Department</dt><dd><?= e($m['department_name'] ?: 'Not in a department yet') ?></dd></div>
        </dl>
      </article>
    <?php endforeach; ?>
    <?php if (count($results) === 10): ?><p class="text-center text-muted">Showing the first 10. Type more of the name to narrow it down.</p><?php endif; ?>
    <?php if (!current_user()): ?><p class="text-center small text-muted mt-4"><i class="fa-solid fa-lock" aria-hidden="true"></i> Church staff: <a href="<?= e(url($staffLink)) ?>" rel="nofollow">sign in</a> to see the full record.</p><?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
