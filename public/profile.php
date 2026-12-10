<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/forms.php';
require_once dirname(__DIR__) . '/app/layout.php';
require_once dirname(__DIR__) . '/app/profile.php';

header('Cache-Control: private, no-store');

try {
    $started = session_status() === PHP_SESSION_ACTIVE || session_start(['use_strict_mode' => true]);
    $user = $started ? current_user() : null;
    if ($user === null) {
        header('Location: login.php', true, 302);
        exit;
    }

    $userId = (int) $user['id'];
    $_SESSION['profile_csrf'] ??= bin2hex(random_bytes(32));
    $token = $_SESSION['profile_csrf'];
    $saved = !empty($_SESSION['profile_saved']);
    unset($_SESSION['profile_saved']);
    $error = null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($token, input_text($_POST, 'profile_csrf'))) {
        http_response_code(403);
        render_result('Profile Form Expired', 'error', 'Open your profile again to save changes.', 'Back to My Profile', 'profile.php');
    }

    $rows = supabase_request('users', [
        'id' => 'eq.' . $userId,
        'select' => 'profile_photo_path',
        'limit' => 1,
    ]);
    if (!isset($rows[0])) {
        throw new RuntimeException('Could not load the profile.');
    }

    $photoPath = $rows[0]['profile_photo_path'];
    $name = (string) $user['name'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = input_text($_POST, 'name');
        $error = save_profile($userId, (int) $_SESSION['user']['session_version'], $photoPath, $name, $_FILES['photo'] ?? []);
        if ($error === null) {
            $_SESSION['profile_saved'] = true;
            session_write_close();
            header('Location: profile.php', true, 303);
            exit;
        }
        http_response_code(422);
    }

    $photoUrl = profile_photo_url($userId, $photoPath);
    session_write_close();
} catch (RuntimeException $failure) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    error_log('RigMarket PH: ' . $failure->getMessage());
    http_response_code(503);
    render_result('Profile Unavailable', 'error', 'Could not load or save your profile. Please try again.', 'Back to My Profile', 'profile.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head('My Profile'); ?>
</head>
<body data-page="profile" class="bg-slate-900 text-slate-100 min-h-screen flex flex-col">
    <?php site_navigation(); ?>

    <main class="container mx-auto px-4 py-8 max-w-xl flex-grow">
        <section class="bg-slate-800 border border-slate-700 rounded-xl p-6 md:p-8">
            <h1 class="text-2xl font-bold text-white mb-6">My Profile</h1>
            <?php if ($saved): ?>
                <p role="status" class="text-emerald-300 mb-4">Your profile was saved.</p>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <p role="alert" class="text-red-300 mb-4"><?= escape($error) ?></p>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" action="profile.php" class="space-y-5">
                <input type="hidden" name="profile_csrf" value="<?= escape($token) ?>">
                <div class="flex items-center gap-4">
                    <?php if ($photoUrl !== null): ?>
                        <img src="<?= escape($photoUrl) ?>" alt="Current profile photo" width="72" height="72" class="rounded-full object-cover w-20 h-20 shrink-0">
                    <?php else: ?>
                        <span aria-hidden="true" class="w-20 h-20 shrink-0 rounded-full bg-slate-700 text-slate-300 flex items-center justify-center text-2xl">
                            <i class="fas fa-user"></i>
                        </span>
                    <?php endif; ?>
                    <div class="min-w-0">
                        <label for="profile-photo" class="block font-semibold mb-1">Profile photo</label>
                        <input id="profile-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" aria-describedby="profile-photo-hint"
                            class="text-sm w-full text-slate-300">
                        <p id="profile-photo-hint" class="text-xs text-slate-400 mt-1">JPG, PNG, or WebP up to 2 MB. Shown on your public seller profile.</p>
                    </div>
                </div>
                <div>
                    <label for="profile-name" class="block font-semibold mb-1">Display name</label>
                    <input id="profile-name" name="name" type="text" required maxlength="<?= PROFILE_NAME_MAX_LENGTH ?>"
                        value="<?= escape($name) ?>" autocomplete="name"
                        class="w-full rounded bg-slate-900 border border-slate-600 px-3 py-2 text-white focus:border-brand">
                </div>
                <button type="submit" class="rounded bg-brand px-4 py-2 text-white font-semibold hover:bg-brandDark">Save profile</button>
            </form>
        </section>
    </main>

    <?php site_footer(); ?>
    <?php site_scripts(); ?>
</body>
</html>
