<?php
function is_section_publicly_visible($section_id) {
    $db = get_db();
    $current_id = (int)$section_id;
    $seen = [];

    while ($current_id > 0) {
        if (isset($seen[$current_id])) {
            return false;
        }
        $seen[$current_id] = true;

        $stmt = $db->prepare("SELECT parent_id, is_public FROM sections WHERE id = ?");
        $stmt->execute([$current_id]);
        $section = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$section || !(int)($section['is_public'] ?? 1)) {
            return false;
        }

        $current_id = (int)($section['parent_id'] ?? 0);
    }

    return true;
}

function is_post_publicly_visible($post) {
    if (!$post || !(int)($post['is_public'] ?? 1)) {
        return false;
    }

    $section_id = (int)($post['section_id'] ?? 0);
    return $section_id === 0 || is_section_publicly_visible($section_id);
}

function is_post_password_protected($post) {
    return !empty($post['password_hash']);
}

function is_post_unlocked($post_id) {
    $post_id = (int)$post_id;
    return isset($_SESSION['unlocked_posts'][$post_id]) && $_SESSION['unlocked_posts'][$post_id] === true;
}

function unlock_post($post_id) {
    $post_id = (int)$post_id;
    if (!isset($_SESSION['unlocked_posts']) || !is_array($_SESSION['unlocked_posts'])) {
        $_SESSION['unlocked_posts'] = [];
    }

    $_SESSION['unlocked_posts'][$post_id] = true;
}

function can_be_public_in_section($section_id) {
    $section_id = (int)$section_id;
    return $section_id === 0 || is_section_publicly_visible($section_id);
}

function get_section_breadcrumbs($section_id) {
    $db = get_db();
    $current_id = (int)$section_id;
    $seen = [];
    $breadcrumbs = [];

    while ($current_id > 0) {
        if (isset($seen[$current_id])) {
            break;
        }
        $seen[$current_id] = true;

        $stmt = $db->prepare("SELECT id, title, parent_id, is_public FROM sections WHERE id = ?");
        $stmt->execute([$current_id]);
        $section = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$section) {
            break;
        }

        array_unshift($breadcrumbs, $section);
        $current_id = (int)($section['parent_id'] ?? 0);
    }

    return $breadcrumbs;
}

function render_section_breadcrumbs($section_id) {
    $parts = [];

    foreach (get_section_breadcrumbs($section_id) as $section) {
        $label = htmlspecialchars($section['title']);
        if (is_logged_in() && !is_section_publicly_visible($section['id'])) {
            $label = '&#x25C7; ' . $label;
        }
        $parts[] = '<a href="view_section.php?id=' . (int)$section['id'] . '">' . $label . '</a>';
    }

    return implode(' &gt; ', $parts);
}
?>
