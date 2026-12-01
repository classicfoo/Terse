# Terse

Minimal blogging, maximum clarity.

Terse is a small PHP and SQLite blog with nested sections, Markdown posts, and a private admin account.

## Requirements

- PHP 8.1 or later with PDO SQLite
- SQLite 3.35 or later
- Composer

## Setup

1. Install the Markdown dependency:

   ```sh
   composer install --no-dev --prefer-dist
   ```

2. Set `BLOG_DATABASE_PATH` to an absolute path outside the configured web root for a public deployment. A new local install defaults to `terse-data/blog.db` beside the application directory. For an existing install, Terse keeps using an existing `blog.db` in the application directory unless this variable is set. The PHP process needs write access to the database directory.
3. Optionally set `BLOG_TIMEZONE` to an IANA timezone such as `Australia/Sydney`. Dates default to UTC.
4. Start the built-in PHP server from the repository root:

   ```sh
   php -S localhost:8000
   ```

5. Visit `http://localhost:8000/index.php` and sign in with the initial credentials:

   - **Username:** `admin`
   - **Password:** `password`

   Change the initial credentials from **Edit Account**.

## Features

- Create and edit Markdown posts. The first `# Heading` in a post supplies its title.
- Render CommonMark with raw HTML escaped and unsafe links disabled.
- Protect individual posts with a password and optional hint.
- Make posts and nested sections private. A private section keeps all of its descendants private.
- Set default visibility for new posts and sections.
- Apply section templates when composing posts.
- Search posts and sections from each listing page.
- Show publish and update dates, ordered by the latest update.
- Change the blog title and admin account.

On the first request, Terse migrates existing post titles into Markdown headings and updates the SQLite schema. Install Composer dependencies before opening an existing database so the migration can use the Markdown renderer.
