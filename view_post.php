<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/markdown.php';
$db = get_db();
$blog_title = get_blog_title();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT id, content, created_at, updated_at, section_id, is_public, password_hash, password_hint, automation_key, post_type FROM posts WHERE id = ?");
$stmt->execute([$id]);
$post = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$post || (!is_logged_in() && !is_post_publicly_visible($post))) {
    http_response_code(404);
    echo "<p>Post not found.</p>\n";
    exit();
}
$post_title = get_post_heading_title((string)$post['content']) ?? 'Untitled post';

$section = null;
if ($post['section_id']) {
    $secStmt = $db->prepare("SELECT id, title, is_public FROM sections WHERE id = ?");
    $secStmt->execute([$post['section_id']]);
    $section = $secStmt->fetch(PDO::FETCH_ASSOC);
}

$message = '';
$is_password_protected = is_post_password_protected($post);
$can_view_content = is_logged_in() || !$is_password_protected || is_post_unlocked($post['id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $is_password_protected && !is_logged_in()) {
    $password = $_POST['post_password'] ?? '';
    if (password_verify($password, $post['password_hash'])) {
        unlock_post($post['id']);
        header('Location: view_post.php?id=' . $post['id']);
        exit();
    }

    $message = 'Invalid password.';
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo htmlspecialchars($post_title); ?> - <?php echo htmlspecialchars($blog_title); ?></title>
<link rel="stylesheet" href="styles.css?v=<?php echo filemtime(__DIR__ . '/styles.css'); ?>">
</head>
<body>
<h1><a href="index.php"><?php echo htmlspecialchars($blog_title); ?></a></h1>
<article class="blog-content">
<?php if (!empty($post['post_type']) && $post['post_type'] !== 'general'): ?><p class="post-type post-type-detail"><?php echo htmlspecialchars(str_replace('_', ' ', $post['post_type'])); ?></p><?php endif; ?>
<?php echo render_post_dates($post['created_at'], $post['updated_at']); ?>
<?php if ($can_view_content): ?>
<?php echo render_markdown($post['content']); ?>
<?php else: ?>
<?php if ($message): ?>
<p><?php echo htmlspecialchars($message); ?></p>
<?php endif; ?>
<?php if (trim($post['password_hint'] ?? '') !== ''): ?>
<p><strong>Hint:</strong> <?php echo htmlspecialchars($post['password_hint']); ?></p>
<?php endif; ?>
<form method="post">
    <div class="form-field">
        <label for="post_password">Password</label>
        <input type="password" name="post_password" id="post_password">
    </div>
    <button type="submit">Unlock</button>
</form>
<?php endif; ?>
<?php if (is_logged_in()): ?>
<small><a href="edit_post.php?id=<?php echo $post['id']; ?>">Edit</a> | <a href="delete_post.php?id=<?php echo $post['id']; ?>" onclick="return confirm('Delete this post?');">Delete</a></small>
<?php endif; ?>
</article>
<?php if ($section): ?>
<p><a href="view_section.php?id=<?php echo $section['id']; ?>">Back to <?php echo htmlspecialchars($section['title']); ?></a></p>
<?php else: ?>
<p><a href="index.php">Back to Index</a></p>
<?php endif; ?>
</body>
</html>
