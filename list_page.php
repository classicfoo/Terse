<?php
if (!defined('BLOG_LIST_PAGE_ENTRY')) {
    http_response_code(404);
    exit();
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/markdown.php';

$db = get_db();
$blog_title = get_blog_title();
$section_id = $requested_section_id === null ? null : (int)$requested_section_id;
$is_root = $section_id === null;
$logged_in = is_logged_in();
$section = null;
$parent = null;

if (!$is_root) {
    $stmt = $db->prepare("SELECT id, title, parent_id, is_public FROM sections WHERE id = ?");
    $stmt->execute([$section_id]);
    $section = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$section || (!$logged_in && !is_section_publicly_visible($section['id']))) {
        http_response_code(404);
        echo "<p>Section not found.</p>\n";
        exit();
    }

    if ($section['parent_id']) {
        $parentStmt = $db->prepare("SELECT id, title, is_public FROM sections WHERE id = ?");
        $parentStmt->execute([$section['parent_id']]);
        $parent = $parentStmt->fetch(PDO::FETCH_ASSOC);

        if ($parent && !(int)($parent['is_public'] ?? 1) && !$logged_in) {
            $parent = null;
        }
    }
}

$sectionCondition = $is_root ? 'parent_id IS NULL' : 'parent_id = ?';
$sectionSql = "SELECT id, title, is_public FROM sections WHERE {$sectionCondition}";
if (!$logged_in) {
    $sectionSql .= ' AND is_public = 1';
}
$sectionSql .= ' ORDER BY title';

$sectionsStmt = $db->prepare($sectionSql);
$sectionsStmt->execute($is_root ? [] : [$section_id]);
$sections = $sectionsStmt->fetchAll(PDO::FETCH_ASSOC);
if (!$logged_in) {
    $sections = array_values(array_filter($sections, function($listed_section) {
        return is_section_publicly_visible($listed_section['id']);
    }));
}

$postCondition = $is_root ? 'section_id IS NULL' : 'section_id = ?';
$postSql = "SELECT id, content, section_id, is_public, password_hash, post_type FROM posts WHERE {$postCondition}";
if (!$logged_in) {
    $postSql .= ' AND is_public = 1';
}
$postSql .= ' ORDER BY COALESCE(updated_at, created_at) DESC, id DESC';

$postStmt = $db->prepare($postSql);
$postStmt->execute($is_root ? [] : [$section_id]);
$posts = $postStmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($posts as &$post) {
    $post['display_title'] = get_post_heading_title((string)$post['content']) ?? 'Untitled post';
}
unset($post);
if (!$logged_in) {
    $posts = array_values(array_filter($posts, 'is_post_publicly_visible'));
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php if ($is_root): ?><?php echo htmlspecialchars($blog_title); ?><?php else: ?><?php echo htmlspecialchars($section['title']); ?> - <?php echo htmlspecialchars($blog_title); ?><?php endif; ?></title>
<link rel="stylesheet" href="styles.css?v=<?php echo filemtime(__DIR__ . '/styles.css'); ?>">
</head>
<body>
<?php if ($is_root): ?>
<h1><?php echo htmlspecialchars($blog_title); ?></h1>
<h2>Index</h2>
<?php else: ?>
<h1><a href="index.php"><?php echo htmlspecialchars($blog_title); ?></a></h1>
<h2><?php echo render_section_breadcrumbs($section['id']); ?></h2>
<?php endif; ?>
<?php if ($logged_in): ?>
<?php if ($is_root): ?>
<p>Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?> | <a href="new_section.php">New Section</a> | <a href="new_post.php">New Post</a> | <a href="settings.php">Settings</a> | <a href="edit_title.php">Edit Title</a> | <a href="edit_user.php">Edit Account</a> | <a href="logout.php">Logout</a></p>
<?php else: ?>
<p><a href="new_section.php?parent_id=<?php echo $section['id']; ?>">New Subsection</a> | <a href="new_post.php?section_id=<?php echo $section['id']; ?>">New Post</a> | <a href="settings.php">Settings</a> | <a href="edit_section.php?id=<?php echo $section['id']; ?>">Edit Section</a> | <a href="delete_section.php?id=<?php echo $section['id']; ?>" onclick="return confirm('Delete this section?');">Delete Section</a></p>
<?php endif; ?>
<?php elseif ($is_root): ?>
<p><a href="login.php">Login</a></p>
<?php endif; ?>
<?php if (!empty($sections) || !empty($posts)): ?>
<div class="list-filter" data-list-filter>
<div class="list-filter-field list-filter-field-inline">
    <label for="list-filter-query">Search</label>
    <input type="search" id="list-filter-query" data-list-filter-input autocomplete="off">
</div>
<?php if (!empty($sections)): ?>
<section data-list-filter-group>
<h3>Sections</h3>
<ul>
<?php foreach ($sections as $listed_section): ?>
    <?php $is_private = $logged_in && !is_section_publicly_visible($listed_section['id']); ?>
    <li data-list-filter-item data-list-filter-text="<?php echo htmlspecialchars($listed_section['title'], ENT_QUOTES, 'UTF-8'); ?>"<?php if ($is_private): ?> class="private-item"<?php endif; ?>><a href="view_section.php?id=<?php echo $listed_section['id']; ?>"><?php echo htmlspecialchars($listed_section['title']); ?></a></li>
<?php endforeach; ?>
</ul>
</section>
<?php endif; ?>
<?php if (!empty($posts)): ?>
<section data-list-filter-group>
<h3>Posts</h3>
<ul>
<?php foreach ($posts as $post): ?>
    <?php $is_private = $logged_in && !is_post_publicly_visible($post); ?>
    <?php $is_protected = is_post_password_protected($post); ?>
    <?php $classes = trim(($is_private ? 'private-item ' : '') . ($is_protected ? 'protected-item' : '')); ?>
    <li data-list-filter-item data-list-filter-text="<?php echo htmlspecialchars($post['display_title'] . ' ' . ($post['post_type'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"<?php if ($classes): ?> class="<?php echo htmlspecialchars($classes); ?>"<?php endif; ?>><a href="view_post.php?id=<?php echo $post['id']; ?>"><?php echo htmlspecialchars($post['display_title']); ?></a><?php if (!empty($post['post_type']) && $post['post_type'] !== 'general'): ?> <small class="post-type"><?php echo htmlspecialchars(str_replace('_', ' ', $post['post_type'])); ?></small><?php endif; ?></li>
<?php endforeach; ?>
</ul>
</section>
<?php endif; ?>
<p class="list-filter-empty" data-list-filter-empty role="status" hidden>No matching sections or posts.</p>
</div>
<?php endif; ?>
<?php if (!$is_root): ?>
<?php if ($parent): ?>
<p><a href="view_section.php?id=<?php echo $parent['id']; ?>">Back to <?php echo htmlspecialchars($parent['title']); ?></a></p>
<?php else: ?>
<p><a href="index.php">Back to Index</a></p>
<?php endif; ?>
<?php endif; ?>
<script src="list-filter.js?v=<?php echo filemtime(__DIR__ . '/list-filter.js'); ?>" defer></script>
</body>
</html>
