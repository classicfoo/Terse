<?php
require_once __DIR__ . '/auth.php';
require_login();

$db = get_db();
$id = intval($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT content, section_id, is_public, password_hash, password_hint FROM posts WHERE id = ?");
$stmt->execute([$id]);
$post = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$post) {
    header('Location: index.php');
    exit();
}

$content = $post['content'];
$section_id = (int)$post['section_id'];
$is_public = (int)$post['is_public'] === 1 ? 1 : 0;
$password_hash = $post['password_hash'] ?? null;
$is_password_protected = $password_hash !== null && $password_hash !== '';
$password_hint = $post['password_hint'] ?? '';
$section = null;
if ($section_id) {
    $secStmt = $db->prepare("SELECT title FROM sections WHERE id = ?");
    $secStmt->execute([$section_id]);
    $section = $secStmt->fetch(PDO::FETCH_ASSOC);
}
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $content = trim($_POST['content'] ?? '');
    $is_public = isset($_POST['is_public']) && $_POST['is_public'] === '0' ? 0 : 1;
    $password = $_POST['post_password'] ?? '';
    $password_hint = trim($_POST['password_hint'] ?? '');
    $clear_password_protection = isset($_POST['clear_password_protection']);
    $is_password_protected = isset($_POST['is_password_protected']) && !$clear_password_protection;
    $action = $_POST['action'] ?? 'post';
    if ($is_public && !can_be_public_in_section($section_id)) {
        $message = 'This post cannot be public because its section or an upstream section is private.';
    } elseif ($is_password_protected && !$password_hash && $password === '') {
        $message = 'Password is required for protected posts.';
    } else {
        if ($clear_password_protection || !$is_password_protected) {
            $new_password_hash = null;
            $stored_hint = '';
            $is_password_protected = false;
        } else {
            $new_password_hash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : $password_hash;
            $stored_hint = $password_hint;
        }
        $content_changed = $content !== $post['content'];
        if ($content_changed) {
            $update = $db->prepare("UPDATE posts SET content = ?, is_public = ?, password_hash = ?, password_hint = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        } else {
            $update = $db->prepare("UPDATE posts SET content = ?, is_public = ?, password_hash = ?, password_hint = ? WHERE id = ?");
        }
        $update->execute([$content, $is_public, $new_password_hash, $stored_hint, $id]);
        $password_hash = $new_password_hash;
        $password_hint = $stored_hint;
        if ($action === 'save') {
            $message = 'Post saved.';
        } else {
            header('Location: view_post.php?id=' . $id);
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Edit Post</title>
<link rel="stylesheet" href="styles.css?v=<?php echo filemtime(__DIR__ . '/styles.css'); ?>">
</head>
<body>
<h1>Edit Post</h1>
<?php if ($message): ?>
<p><?php echo htmlspecialchars($message); ?></p>
<?php endif; ?>
<form method="post">
    <div class="form-field">
        <label for="content">Content (Markdown supported; a first-line # heading is the post heading)</label>
        <textarea name="content" id="content" class="editor-field" rows="10"><?php echo htmlspecialchars($content); ?></textarea>
    </div>
    <fieldset>
        <legend>Visibility</legend>
        <label><input type="radio" name="is_public" value="1" <?php echo $is_public ? 'checked' : ''; ?>> Public</label>
        <label><input type="radio" name="is_public" value="0" <?php echo !$is_public ? 'checked' : ''; ?>> Private</label>
    </fieldset>
    <fieldset>
        <legend>Password Protection</legend>
        <label><input type="checkbox" name="is_password_protected" value="1" <?php echo $is_password_protected ? 'checked' : ''; ?>> Require a password to read this post</label>
        <div class="form-field">
            <label for="post_password">Password</label>
            <input type="password" name="post_password" id="post_password">
        </div>
        <div class="form-field">
            <label for="password_hint">Password hint</label>
            <input type="text" name="password_hint" id="password_hint" value="<?php echo htmlspecialchars($password_hint); ?>">
        </div>
        <?php if ($password_hash): ?>
        <label><input type="checkbox" name="clear_password_protection" value="1"> Clear password protection</label>
        <?php endif; ?>
    </fieldset>
    <div class="form-actions">
        <button type="submit" name="action" value="post">Post</button>
        <button type="submit" name="action" value="save">Save</button>
    </div>
</form>
<?php if ($section): ?>
<p><a href="view_section.php?id=<?php echo $section_id; ?>">Back to <?php echo htmlspecialchars($section['title']); ?></a></p>
<?php else: ?>
<p><a href="index.php">Back to Index</a></p>
<?php endif; ?>
</body>
</html>
