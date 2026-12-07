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
        redirect(BASE_URL . '/client/profile.php');
    }

    /* --- UPLOAD new photo --- */
    if (empty($_FILES['avatar']['name'])) {
        set_flash('danger', 'Please choose an image file.');
        redirect(BASE_URL . '/client/profile.php');
    }

    if ($_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
        set_flash('danger', 'Upload failed (code ' . $_FILES['avatar']['error'] . ').');
        redirect(BASE_URL . '/client/profile.php');
    }

    if ($_FILES['avatar']['size'] > 2 * 1024 * 1024) {
        set_flash('danger', 'Image too large — max 2 MB.');
        redirect(BASE_URL . '/client/profile.php');
    }

    $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
        set_flash('danger', 'Image type not allowed. Use jpg, png, gif, or webp.');
        redirect(BASE_URL . '/client/profile.php');
    }

    /* Verify it's really an image (not just renamed) */
    $mime = mime_content_type($_FILES['avatar']['tmp_name']);
    if (!preg_match('#^image/(jpeg|png|gif|webp)$#', $mime)) {
        set_flash('danger', 'File is not a valid image.');
        redirect(BASE_URL . '/client/profile.php');
    }

    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);

    $stored = 'avatar_' . $me['id'] . '_' . uniqid() . '.' . $ext;

    if (!move_uploaded_file($_FILES['avatar']['tmp_name'], UPLOAD_DIR . $stored)) {
        set_flash('danger', 'Could not save the uploaded file.');
        redirect(BASE_URL . '/client/profile.php');
    }

    /* Delete the previous avatar if one existed */
    if ($currentAvatar && file_exists(UPLOAD_DIR . $currentAvatar)) {
        @unlink(UPLOAD_DIR . $currentAvatar);
    }

    $db->prepare("UPDATE users SET avatar = ? WHERE id = ?")->execute([$stored, $me['id']]);
    log_activity('Uploaded new profile photo', $me['id']);
    set_flash('success', 'Profile photo updated.');
    redirect(BASE_URL . '/client/profile.php');
}

/* Handle profile update */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile') {
    verify_csrf();
    $full_name = sanitize($_POST['full_name'] ?? '');
    $phone     = sanitize($_POST['phone'] ?? '');
    $company   = sanitize($_POST['company_name'] ?? '');

    if (strlen($full_name) < 2) {
        set_flash('danger', 'Name is too short.');
        redirect(BASE_URL . '/client/profile.php');
    }

    $db->prepare("UPDATE users SET full_name = ?, phone = ?, company_name = ? WHERE id = ?")
       ->execute([$full_name, $phone, $company, $me['id']]);
    set_flash('success', 'Profile updated successfully.');
    redirect(BASE_URL . '/client/profile.php');
}

/* Handle password change */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'password') {
    verify_csrf();
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!password_verify($current, $me['password'])) {
        set_flash('danger', 'Current password is incorrect.');
        redirect(BASE_URL . '/client/profile.php');
    }
    if (strlen($new) < 8) {
        set_flash('danger', 'New password must be at least 8 characters.');
        redirect(BASE_URL . '/client/profile.php');
    }
    if ($new !== $confirm) {
        set_flash('danger', 'Passwords do not match.');
        redirect(BASE_URL . '/client/profile.php');
    }

    $hash = password_hash($new, PASSWORD_BCRYPT);
    $db->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $me['id']]);
    set_flash('success', 'Password changed successfully.');
    redirect(BASE_URL . '/client/profile.php');
}

$page_title = 'My Profile';
$active_page = 'profile';
include __DIR__ . '/includes/client_header.php';
?>

<div class="row g-4">

  <!-- LEFT: Photo + quick account info -->
  <div class="col-lg-4">

    <!-- Photo card -->
    <div class="card card-dtc mb-4">
      <div class="card-body text-center">
        <?php if (!empty($me['avatar']) && file_exists(UPLOAD_DIR . $me['avatar'])): ?>
          <img id="avatarPreview"
               src="<?= UPLOAD_URL . e($me['avatar']) ?>?v=<?= filemtime(UPLOAD_DIR . $me['avatar']) ?>"
               alt="Profile photo"
               class="rounded-circle mb-3"
               style="width:110px;height:110px;object-fit:cover;border:3px solid #E9ECF5;">
        <?php else: ?>
          <div id="avatarPreview"
               class="rounded-circle bg-dtc-dodger text-white d-inline-flex align-items-center justify-content-center mb-3"
               style="width:110px;height:110px;font-size:2.6rem;font-weight:700;">
            <?= strtoupper(substr($me['full_name'], 0, 1)) ?>
          </div>
        <?php endif; ?>

        <h5 class="fw-bold text-dtc-night mb-1"><?= e($me['full_name']) ?></h5>
        <div class="small text-muted mb-2"><?= e($me['email']) ?></div>
        <span class="badge bg-dtc-dodger">CLIENT</span>

        <hr class="my-3">

        <form method="POST" enctype="multipart/form-data" class="text-start">
          <input type="hidden" name="form" value="avatar">
          <?= csrf_field() ?>
          <label class="form-label small fw-semibold">Change Photo</label>
          <input type="file" name="avatar" id="avatarInput"
                 class="form-control form-control-sm mb-2"
                 accept="image/jpeg,image/png,image/gif,image/webp"
                 onchange="previewAvatar(this)">
          <div class="form-text small mb-2">JPG, PNG, GIF, or WebP · max 2 MB</div>
          <button type="submit" class="btn btn-sm btn-dtc-primary w-100">
            <i class="bi bi-upload me-1"></i> Upload Photo
          </button>
        </form>

        <?php if (!empty($me['avatar'])): ?>
          <form method="POST" class="mt-2">
            <input type="hidden" name="form" value="avatar">
            <input type="hidden" name="remove_avatar" value="1">
            <?= csrf_field() ?>
            <button class="btn btn-sm btn-outline-danger w-100"
                    onclick="return confirm('Remove your profile photo?')">
              <i class="bi bi-trash me-1"></i> Remove Photo
            </button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <!-- Quick info -->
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
        <?php if ($me['company_name']): ?>
          <div class="small d-flex justify-content-between">
            <span class="text-muted">Company</span>
            <strong><?= e($me['company_name']) ?></strong>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- RIGHT: Profile info + password -->
  <div class="col-lg-8">

    <!-- Profile info -->
    <div class="card card-dtc mb-4">
      <div class="card-body">
        <h5 class="fw-bold text-dtc-night mb-3">
          <i class="bi bi-person-gear me-2"></i> Profile Information
        </h5>
        <form method="POST">
          <input type="hidden" name="form" value="profile">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Full Name</label>
            <input type="text" name="full_name" class="form-control" value="<?= e($me['full_name']) ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Email</label>
            <input type="email" class="form-control" value="<?= e($me['email']) ?>" disabled>
            <div class="form-text small">Email cannot be changed. Contact support if needed.</div>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Phone</label>
            <input type="text" name="phone" class="form-control" value="<?= e($me['phone']) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Company</label>
            <input type="text" name="company_name" class="form-control" value="<?= e($me['company_name']) ?>">
          </div>
                    <button class="btn btn-dtc-primary mt-2">
            <i class="bi bi-check2 me-1"></i> Save Changes
          </button>
        </form>
      </div>
    </div>

    <!-- Change Password -->
    <div class="card card-dtc">
      <div class="card-body">
        <h5 class="fw-bold text-dtc-night mb-3">
          <i class="bi bi-shield-lock me-2"></i> Change Password
        </h5>
        <form method="POST">
          <input type="hidden" name="form" value="password">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Current Password</label>
            <input type="password" name="current_password" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">New Password <small class="text-muted">(min 8 chars)</small></label>
            <input type="password" name="new_password" class="form-control" required minlength="8">
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Confirm New Password</label>
            <input type="password" name="confirm_password" class="form-control" required minlength="8">
          </div>
                    <button class="btn btn-dtc-primary mt-2">
            <i class="bi bi-key me-1"></i> Update Password
          </button>
        </form>
      </div>
    </div>

  </div><!-- /.col-lg-8 -->
</div><!-- /.row -->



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
    if (preview.tagName === 'DIV') {
      const img = document.createElement('img');
      img.id = 'avatarPreview';
      img.className = 'rounded-circle mb-3';
      img.style.cssText = 'width:110px;height:110px;object-fit:cover;border:3px solid #E9ECF5;';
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

<?php include __DIR__ . '/includes/client_footer.php'; ?>