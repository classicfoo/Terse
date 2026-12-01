<?php
require_once __DIR__ . '/auth.php';
require_login();

$db = get_db();
$content = '';
$message = '';
$section_id = isset($_GET['section_id']) ? intval($_GET['section_id']) : intval($_POST['section_id'] ?? 0);
$can_be_public = can_be_public_in_section($section_id);
$is_public = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (isset($_POST['is_public']) && $_POST['is_public'] === '1' ? 1 : 0)
    : ($can_be_public ? get_default_post_visibility() : 0);
$is_password_protected = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['is_password_protected']);
$password_hint = '';

$section = null;
if ($section_id) {
    $stmt = $db->prepare("SELECT title, template FROM sections WHERE id = ?");
    $stmt->execute([$section_id]);
    $section = $stmt->fetch(PDO::FETCH_ASSOC);
}

if ($section && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $content = $section['template'] ?? '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $content = trim($_POST['content'] ?? '');
    $password = $_POST['post_password'] ?? '';
    $password_hint = trim($_POST['password_hint'] ?? '');
    $is_public = isset($_POST['is_public']) && $_POST['is_public'] === '0' ? 0 : 1;
    $is_password_protected = isset($_POST['is_password_protected']);
    if ($is_public && !$can_be_public) {
        $message = 'This post cannot be public because its section or an upstream section is private.';
    } elseif ($is_password_protected && $password === '') {
        $message = 'Password is required for protected posts.';
    } else {
        $password_hash = $is_password_protected ? password_hash($password, PASSWORD_DEFAULT) : null;
        $stored_hint = $is_password_protected ? $password_hint : '';
        $stmt = $db->prepare("INSERT INTO posts (content, section_id, is_public, password_hash, password_hint) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$content, $section_id ?: null, $is_public, $password_hash, $stored_hint]);
        if ($section_id) {
            header('Location: view_section.php?id=' . $section_id);
        } else {
            header('Location: index.php');
        }
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>New Post</title>
<link rel="stylesheet" href="styles.css?v=<?php echo filemtime(__DIR__ . '/styles.css'); ?>">
</head>
<body>
<h1>New Post</h1>
<?php if ($message): ?>
<p><?php echo htmlspecialchars($message); ?></p>
<?php endif; ?>
<form method="post">
    <div class="form-field">
        <label for="content">Content (Markdown supported; a first-line # heading is the post heading)</label>
        <textarea name="content" id="content" class="editor-field" rows="10"><?php echo htmlspecialchars($content); ?></textarea>
    </div>
    <input type="hidden" name="section_id" value="<?php echo htmlspecialchars($section_id); ?>">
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
    </fieldset>
    <button type="submit">Publish</button>
</form>
<?php if ($section): ?>
<p><a href="view_section.php?id=<?php echo $section_id; ?>">Back to <?php echo htmlspecialchars($section['title']); ?></a></p>
<?php else: ?>
<p><a href="index.php">Back to Index</a></p>
<?php endif; ?>
</body>
</html>
