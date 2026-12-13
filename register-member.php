<?php
/** Member registration form for staff holding a shared link. Adds members only; never lists them. */
require __DIR__ . '/includes/bootstrap.php';

// The URL contains a secret: keep it out of search engines, caches and Referer headers.
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$link = MemberLink::usable((string) input('t'));
if (!$link) {
    render_error_page(404, 'Link Not Active', 'This registration link has expired, been disabled or is incorrect. Please ask the church office for a new one.');
}

$page = ['title' => 'Member Registration'];
require __DIR__ . '/includes/header.php';
echo page_banner('Member Registration', $link['department_names'] ?: 'Add a new member to the church register');
?>
<section class="section">
  <div class="container" style="max-width:960px">
    <form class="form-card" method="post" action="<?= e(url('api/member.php')) ?>" enctype="multipart/form-data" data-public-form novalidate>
      <h2>New Member</h2>
      <p class="text-muted">Registering as <strong><?= e($link['staff_name']) ?></strong>. Fields marked <span class="text-danger">*</span> are required.</p>
      <?= csrf_field() ?><?= honeypot_field() ?>
      <input type="hidden" name="token" value="<?= e($link['token']) ?>">
      <div class="row g-3">
        <?php foreach (Member::fields(true, MemberLink::departments($link['id'])) as $name => $f) {
            $options = $f['options'] ?? [];
            echo form_field($name, $f + ['options_resolved' => is_callable($options) ? $options() : $options], old($name) ?: null);
        } ?>
      </div>
      <button class="btn btn-gold btn-lg w-100 mt-4" type="submit" data-loading-text="Saving…"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Register Member</button>
      <div class="form-success" hidden><i class="fa-solid fa-circle-check" aria-hidden="true"></i><p data-success-text></p></div>
      <button class="btn btn-outline-secondary w-100 mt-3" type="button" data-add-child hidden></button>
    </form>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
