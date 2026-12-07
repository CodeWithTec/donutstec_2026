<?php
require_once __DIR__ . '/includes/guard.php';
$me = current_user();
$db = Database::getConnection();

/* ============================================================
 *  HANDLE: Upload / remove profile photo
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'avatar') {
    verify_csrf();

    $currentAvatar = $me['avatar'] ?? null;

    /* --- REMOVE photo --- */
    if (!empty($_POST['remove_avatar'])) {
        if ($currentAvatar && file_exists(UPLOAD_DIR . $currentAvatar)) {
            @unlink(UPLOAD_DIR . $currentAvatar);
        }
        $db->prepare("UPDATE users SET avatar = NULL WHERE id = ?")->execute([$me['id']]);
        log_activity('Removed profile photo', $me['id']);
        set_flash('success', 'Profile photo removed.');
        redirect(BASE_URL . '/admin/profile.php');
    }

    /* --- UPLOAD new photo --- */
    if (empty($_FILES['avatar']['name'])) {
        set_flash('danger', 'Please choose an image file.');
        redirect(BASE_URL . '/admin/profile.php');
    }

    if ($_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
        set_flash('danger', 'Upload failed (code ' . $_FILES['avatar']['error'] . ').');
        redirect(BASE_URL . '/admin/profile.php');
    }

    if ($_FILES['avatar']['size'] > 2 * 1024 * 1024) {
        set_flash('danger', 'Image too large — max 2 MB.');
        redirect(BASE_URL . '/admin/profile.php');
    }

    $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
        set_flash('danger', 'Image type not allowed. Use jpg, png, gif, or webp.');
        redirect(BASE_URL . '/admin/profile.php');
    }

    /* Verify it's really an image (not just renamed) */
    $mime = mime_content_type($_FILES['avatar']['tmp_name']);
    if (!preg_match('#^image/(jpeg|png|gif|webp)$#', $mime)) {
        set_flash('danger', 'File is not a valid image.');
        redirect(BASE_URL . '/admin/profile.php');
    }

    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);

    $stored = 'avatar_' . $me['id'] . '_' . uniqid() . '.' . $ext;

    if (!move_uploaded_file($_FILES['avatar']['tmp_name'], UPLOAD_DIR . $stored)) {
        set_flash('danger', 'Could not save the uploaded file.');
        redirect(BASE_URL . '/admin/profile.php');
    }

    /* Delete the previous avatar if one existed */
    if ($currentAvatar && file_exists(UPLOAD_DIR . $currentAvatar)) {
        @unlink(UPLOAD_DIR . $currentAvatar);
    }

    $db->prepare("UPDATE users SET avatar = ? WHERE id = ?")->execute([$stored, $me['id']]);
    log_activity('Uploaded new profile photo', $me['id']);
    set_flash('success', 'Profile photo updated.');
    redirect(BASE_URL . '/admin/profile.php');
}

/* ============================================================
 *  HANDLE: Update profile
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile') {
    verify_csrf();

    $full_name = sanitize($_POST['full_name'] ?? '');
    $email     = filter_var(sanitize($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $phone     = sanitize($_POST['phone'] ?? '');

    $errors = [];
    if (strlen($full_name) < 2)  $errors[] = 'Name is too short.';
    if (!$email)                 $errors[] = 'Enter a valid email.';

    /* Email uniqueness check (exclude self) */
    if (empty($errors)) {
        $chk = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $chk->execute([$email, $me['id']]);
        if ($chk->fetch()) {
            $errors[] = 'That email is already used by another account.';
        }
    }

    if ($errors) {
        foreach ($errors as $err) set_flash('danger', $err);
        redirect(BASE_URL . '/admin/profile.php');
    }

    $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?")
       ->execute([$full_name, $email, $phone, $me['id']]);

    log_activity('Updated admin profile', $me['id']);
    set_flash('success', 'Profile updated successfully.');
    redirect(BASE_URL . '/admin/profile.php');
}

/* ============================================================
 *  HANDLE: Change password
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'password') {
    verify_csrf();

    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!password_verify($current, $me['password'])) {
        set_flash('danger', 'Current password is incorrect.');
        redirect(BASE_URL . '/admin/profile.php');
    }
    if (strlen($new) < 10) {
        set_flash('danger', 'New password must be at least 10 characters.');
        redirect(BASE_URL . '/admin/profile.php');
    }
    if ($new !== $confirm) {
        set_flash('danger', 'New passwords do not match.');
        redirect(BASE_URL . '/admin/profile.php');
    }
    if ($new === $current) {
        set_flash('danger', 'New password must be different from current.');
        redirect(BASE_URL . '/admin/profile.php');
    }

    $hash = password_hash($new, PASSWORD_BCRYPT);
    $db->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $me['id']]);

    log_activity('Changed admin password', $me['id']);
    set_flash('success', 'Password changed. You will stay logged in on this device.');
    redirect(BASE_URL . '/admin/profile.php');
}

/* ============================================================
 *  HANDLE: Log out everywhere
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'logout_all') {
    verify_csrf();
    log_activity('Forced logout (all devices)', $me['id']);
    $_SESSION = [];
    session_destroy();
    redirect(BASE_URL . '/public/login.php');
}

/* ============================================================
 *  LOAD: Recent activity
 * ============================================================ */
$activityStmt = $db->prepare("SELECT action, ip_address, created_at
                              FROM activity_logs
                              WHERE user_id = ?
                              ORDER BY created_at DESC
                              LIMIT 10");
$activityStmt->execute([$me['id']]);
$recentActivity = $activityStmt->fetchAll();

/* ============================================================
 *  RENDER
 * ============================================================ */
$page_title  = 'My Profile';
$active_page = 'profile';
include __DIR__ . '/includes/admin_header.php';
?>

<div class="row g-4">

  <!-- LEFT COLUMN -->
  <div class="col-lg-4">
    <div class="card card-dtc mb-4">
      <div class="card-body text-center">
        <?php if (!empty($me['avatar']) && file_exists(UPLOAD_DIR . $me['avatar'])): ?>
  <img src="<?= UPLOAD_URL . e($me['avatar']) ?>?v=<?= filemtime(UPLOAD_DIR . $me['avatar']) ?>"
       alt="Profile photo"
       class="rounded-circle mb-3"
       style="width:90px;height:90px;object-fit:cover;border:3px solid #E9ECF5;">
<?php else: ?>
  <div class="rounded-circle bg-dtc-night text-white d-inline-flex align-items-center justify-content-center mb-3"
       style="width:90px;height:90px;font-size:2.2rem;font-weight:700;">
    <?= strtoupper(substr($me['full_name'], 0, 1)) ?>
  </div>
<?php endif; ?>
        <h5 class="fw-bold text-dtc-night mb-1"><?= e($me['full_name']) ?></h5>
        <div class="small text-muted mb-2"><?= e($me['email']) ?></div>
        <span class="badge bg-dtc-night">ADMINISTRATOR</span>
      </div>
    </div>

    <div class="card card-dtc">
      <div class="card-body">
        <h6 class="fw-bold text-dtc-night mb-3">Account Info</h6>
        <div class="small mb-2 d-flex justify-content-between">
          <span class="text-muted">Member since</span>
          <strong><?= date('M d, Y', strtotime($me['created_at'])) ?></strong>
        </div>
        <div class="small mb-2 d-flex justify-content-between">
          <span class="text-muted">Last login</span>
          <strong><?= $me['last_login'] ? date('M d, g:i A', strtotime($me['last_login'])) : '—' ?></strong>
        </div>
        <div class="small mb-2 d-flex justify-content-between">
          <span class="text-muted">Phone</span>
          <strong><?= e($me['phone'] ?: '—') ?></strong>
        </div>
        <div class="small mb-2 d-flex justify-content-between">
          <span class="text-muted">2FA</span>
          <?php if (!empty($me['totp_enabled'])): ?>
            <span class="badge bg-success">ENABLED</span>
          <?php else: ?>
            <span class="badge bg-warning text-dark">DISABLED</span>
          <?php endif; ?>
        </div>
        <div class="small d-flex justify-content-between">
          <span class="text-muted">Current IP</span>
          <strong><?= e($_SERVER['REMOTE_ADDR'] ?? '—') ?></strong>
        </div>
      </div>
    </div>
  </div>

  <!-- RIGHT COLUMN -->
  <div class="col-lg-8">

  <!-- Profile photo -->
<div class="card card-dtc mb-4">
  <div class="card-body">
    <h5 class="fw-bold text-dtc-night mb-3">
      <i class="bi bi-image me-2"></i> Profile Photo
    </h5>

    <div class="d-flex align-items-center gap-3 flex-wrap">
      <!-- Current avatar preview -->
      <div>
        <?php if (!empty($me['avatar']) && file_exists(UPLOAD_DIR . $me['avatar'])): ?>
          <img id="avatarPreview"
               src="<?= UPLOAD_URL . e($me['avatar']) ?>?v=<?= filemtime(UPLOAD_DIR . $me['avatar']) ?>"
               alt="Current photo"
               class="rounded-circle"
               style="width:100px;height:100px;object-fit:cover;border:3px solid #E9ECF5;">
        <?php else: ?>
          <div id="avatarPreview"
               class="rounded-circle bg-dtc-night text-white d-flex align-items-center justify-content-center"
               style="width:100px;height:100px;font-size:2.2rem;font-weight:700;">
            <?= strtoupper(substr($me['full_name'], 0, 1)) ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Upload form -->
      <div class="flex-grow-1" style="min-width:240px;">
        <form method="POST" enctype="multipart/form-data" class="d-flex flex-column gap-2">
          <input type="hidden" name="form" value="avatar">
          <?= csrf_field() ?>
          <div>
            <input type="file" name="avatar" id="avatarInput"
                   class="form-control form-control-sm" accept="image/jpeg,image/png,image/gif,image/webp"
                   onchange="previewAvatar(this)">
            <div class="form-text small">JPG, PNG, GIF, or WebP · max 2 MB · square images look best (300×300+)</div>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-dtc-primary">
              <i class="bi bi-upload me-1"></i> Upload Photo
            </button>
          </div>
        </form>

        <?php if (!empty($me['avatar'])): ?>
          <form method="POST" class="mt-2">
            <input type="hidden" name="form" value="avatar">
            <input type="hidden" name="remove_avatar" value="1">
            <?= csrf_field() ?>
            <button class="btn btn-sm btn-outline-danger"
                    onclick="return confirm('Remove your profile photo?')">
              <i class="bi bi-trash me-1"></i> Remove Photo
            </button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

    <!-- Profile info -->
    <div class="card card-dtc mb-4">
      <div class="card-body">
        <h5 class="fw-bold text-dtc-night mb-3">
          <i class="bi bi-person-gear me-2"></i> Profile Information
        </h5>
        <form method="POST" novalidate>
          <input type="hidden" name="form" value="profile">
          <?= csrf_field() ?>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Full Name *</label>
              <input type="text" name="full_name" class="form-control" value="<?= e($me['full_name']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Email *</label>
              <input type="email" name="email" class="form-control" value="<?= e($me['email']) ?>" required>
              <div class="form-text small">Used to log in and receive notifications.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Phone</label>
              <input type="text" name="phone" class="form-control" value="<?= e($me['phone']) ?>">
            </div>
          </div>
          <button class="btn btn-dtc-primary mt-3">
            <i class="bi bi-check2 me-1"></i> Save Profile
          </button>
        </form>
      </div>
    </div>

    <!-- Password -->
    <div class="card card-dtc mb-4">
      <div class="card-body">
        <h5 class="fw-bold text-dtc-night mb-3">
          <i class="bi bi-shield-lock me-2"></i> Change Password
        </h5>
        <form method="POST" novalidate>
          <input type="hidden" name="form" value="password">
          <?= csrf_field() ?>
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label small fw-semibold">Current Password *</label>
              <input type="password" name="current_password" class="form-control" required autocomplete="current-password">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">New Password * <small class="text-muted">(min 10 chars)</small></label>
              <input type="password" name="new_password" class="form-control" required minlength="10" autocomplete="new-password">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Confirm New Password *</label>
              <input type="password" name="confirm_password" class="form-control" required minlength="10" autocomplete="new-password">
            </div>
          </div>
          <button class="btn btn-dtc-primary mt-3">
            <i class="bi bi-key me-1"></i> Update Password
          </button>
        </form>
      </div>
    </div>

    <!-- 2FA + security -->
    <div class="card card-dtc mb-4">
      <div class="card-body">
        <h5 class="fw-bold text-dtc-night mb-3">
          <i class="bi bi-shield-check me-2"></i> Security
        </h5>
        <div class="d-flex justify-content-between align-items-center mb-3">
          <div>
            <div class="fw-semibold small">Two-Factor Authentication</div>
            <div class="small text-muted">
              <?= !empty($me['totp_enabled']) ? 'Enabled — codes required on login.' : 'Disabled — add an extra layer of security.' ?>
            </div>
          </div>
          <a href="<?= BASE_URL ?>/admin/2fa.php" class="btn btn-sm <?= !empty($me['totp_enabled']) ? 'btn-outline-success' : 'btn-dtc-primary' ?>">
            <?= !empty($me['totp_enabled']) ? 'Manage 2FA' : 'Enable 2FA' ?>
          </a>
        </div>
        <hr>
        <form method="POST">
          <input type="hidden" name="form" value="logout_all">
          <?= csrf_field() ?>
          <div class="d-flex justify-content-between align-items-center">
            <div>
              <div class="fw-semibold small">Log out everywhere</div>
              <div class="small text-muted">Ends your current session. You'll need to log in again.</div>
            </div>
            <button class="btn btn-sm btn-outline-danger"
                    onclick="return confirm('Log out of all sessions?')">
              <i class="bi bi-box-arrow-right me-1"></i> Log Out
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Recent activity -->
    <div class="card card-dtc">
      <div class="card-body">
        <h5 class="fw-bold text-dtc-night mb-3">
          <i class="bi bi-clock-history me-2"></i> Recent Activity
        </h5>
        <?php if (empty($recentActivity)): ?>
          <p class="small text-muted mb-0">No activity recorded yet.</p>
        <?php else: ?>
          <?php foreach ($recentActivity as $a): ?>
            <div class="d-flex border-bottom py-2">
              <div class="text-dtc-dodger me-2"><i class="bi bi-dot fs-4"></i></div>
              <div class="flex-grow-1">
                <div class="small"><?= e($a['action']) ?></div>
                <div class="small text-muted">
                  <?= date('M d, g:i A', strtotime($a['created_at'])) ?>
                  <?php if (!empty($a['ip_address'])): ?> &middot; <?= e($a['ip_address']) ?><?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

  </div>
</div>

<script>
function previewAvatar(input) {
  if (!input.files || !input.files[0]) return;
  const file = input.files[0];

  if (file.size > 2 * 1024 * 1024) {
    alert('Image is too large (max 2 MB). Please choose a smaller file.');
    input.value = '';
    return;
  }

  const reader = new FileReader();
  reader.onload = function (e) {
    const preview = document.getElementById('avatarPreview');
    /* Replace with a real <img> if it was a div (initial letter) */
    if (preview.tagName === 'DIV') {
      const img = document.createElement('img');
      img.id = 'avatarPreview';
      img.className = 'rounded-circle';
      img.style.cssText = 'width:100px;height:100px;object-fit:cover;border:3px solid #E9ECF5;';
      img.src = e.target.result;
      img.alt = 'Preview';
      preview.replaceWith(img);
    } else {
      preview.src = e.target.result;
    }
  };
  reader.readAsDataURL(file);
}
</script>

<?php include __DIR__ . '/includes/admin_footer.php'; ?>