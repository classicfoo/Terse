<?php
function blog_display_timezone(): DateTimeZone {
    static $timezone = null;
    if ($timezone instanceof DateTimeZone) {
        return $timezone;
    }

    $timezone_name = getenv('BLOG_TIMEZONE') ?: 'UTC';
    try {
        $timezone = new DateTimeZone($timezone_name);
    } catch (Exception $exception) {
        $timezone = new DateTimeZone('UTC');
    }
    return $timezone;
}

function blog_timestamp_to_datetime($timestamp) {
    if (!$timestamp) {
        return null;
    }

    try {
        $value = trim((string)$timestamp);
        $has_timezone = preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $value) === 1;
        $source_timezone = $has_timezone ? null : new DateTimeZone('UTC');
        $date = new DateTimeImmutable($value, $source_timezone);
        return $date->setTimezone(blog_display_timezone());
    } catch (Exception $exception) {
        return null;
    }
}

function post_timestamp_to_iso($timestamp) {
    $date = blog_timestamp_to_datetime($timestamp);
    return $date ? $date->setTimezone(new DateTimeZone('UTC'))->format('c') : '';
}

function post_timestamp_to_display_date($timestamp) {
    $date = blog_timestamp_to_datetime($timestamp);
    return $date ? $date->format('j F Y') : '';
}

function should_show_updated_date($published_at, $updated_at) {
    $published_date = blog_timestamp_to_datetime($published_at);
    $updated_date = blog_timestamp_to_datetime($updated_at);
    if (!$published_date || !$updated_date || $updated_date <= $published_date) {
        return false;
    }

    return $published_date->format('Y-m-d') !== $updated_date->format('Y-m-d');
}

function render_post_dates($published_at, $updated_at = null) {
    $published_iso = post_timestamp_to_iso($published_at);
    $published_display = post_timestamp_to_display_date($published_at);
    if ($published_iso === '' || $published_display === '') {
        return '';
    }

    $html = '<p class="post-dates">Published <time datetime="' . htmlspecialchars($published_iso, ENT_QUOTES) . '">' . htmlspecialchars($published_display) . '</time>';

    if (should_show_updated_date($published_at, $updated_at)) {
        $updated_iso = post_timestamp_to_iso($updated_at);
        $updated_display = post_timestamp_to_display_date($updated_at);
        if ($updated_iso !== '' && $updated_display !== '') {
            $html .= ' &middot; Updated <time datetime="' . htmlspecialchars($updated_iso, ENT_QUOTES) . '">' . htmlspecialchars($updated_display) . '</time>';
        }
    }

    return $html . '</p>';
}
?>
