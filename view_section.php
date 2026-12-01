<?php
define('BLOG_LIST_PAGE_ENTRY', true);
$requested_section_id = (int)($_GET['id'] ?? 0);
require __DIR__ . '/list_page.php';
