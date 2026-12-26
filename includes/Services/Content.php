<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Time;
use ManasFresh\Core\Url;
use ManasFresh\Core\Validator;

/** Hero slides, blog posts, about page and policy pages. */
final class Content
{
    /** page slug => [title, setting key] */
    public const PAGES = [
        'privacy' => ['Privacy Policy', 'privacy_policy_content'],
        'terms' => ['Terms & Conditions', 'terms_content'],
        'refund' => ['Cancellation & Refund Policy', 'refund_policy_content'],
        'shipping' => ['Shipping Policy', 'shipping_policy_content'],
        'grievance' => ['Grievance Redressal', null],
        'account-deletion' => ['Account Deletion', 'account_deletion_content'],
    ];

    public static function slides(): array
    {
        return array_map(static fn($s) => [
            'id' => (int) $s['id'], 'title' => $s['title'], 'subtitle' => $s['subtitle'],
            'image' => Url::upload('slides', $s['image']), 'button_text' => $s['button_text'],
            'button_link' => self::safeLink($s['button_link']),
        ], Database::fetchAll("SELECT * FROM hero_slides WHERE status = 'active' ORDER BY display_order, id"));
    }

    /** Same-site relative links only. */
    public static function safeLink(?string $link): ?string
    {
        if ($link === null || $link === '') {
            return null;
        }
        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $link) || str_starts_with($link, '//') || str_contains($link, '\\')) {
            $host = parse_url(Url::base(), PHP_URL_HOST);
            if (preg_match('#^https?://#i', $link) && parse_url($link, PHP_URL_HOST) === $host) {
                return $link;
            }
            return null;
        }
        return str_starts_with($link, '/') ? $link : Url::to($link);
    }

    public static function formatPost(array $p, bool $detail = false): array
    {
        $out = [
            'id' => (int) $p['id'], 'title' => $p['title'], 'slug' => $p['slug'], 'excerpt' => $p['excerpt'],
            'image' => $p['image'] ? Url::upload('blog', $p['image']) : null,
            'published_at' => Time::iso($p['published_at']),
            'url' => Url::to('blog.php', ['slug' => $p['slug']]),
        ];
        if ($detail) {
            $out['content'] = $p['content'];
            $out['views'] = (int) $p['views'];
        }
        return $out;
    }

    public static function posts(int $page, int $size): array
    {
        $where = "status = 'published' AND published_at <= UTC_TIMESTAMP()";
        $total = (int) Database::fetchValue("SELECT COUNT(*) FROM blog_posts WHERE {$where}");
        $rows = Database::fetchAll("SELECT * FROM blog_posts WHERE {$where} ORDER BY published_at DESC, id DESC LIMIT {$size} OFFSET " . (($page - 1) * $size));
        return [
            'items' => array_map([self::class, 'formatPost'], $rows),
            'page' => $page, 'page_size' => $size, 'total' => $total, 'total_pages' => (int) ceil($total / max(1, $size)),
        ];
    }

    public static function post(int|string $idOrSlug): ?array
    {
        $col = is_int($idOrSlug) ? 'id' : 'slug';
        return Database::fetch("SELECT * FROM blog_posts WHERE {$col} = ? AND status = 'published' AND published_at <= UTC_TIMESTAMP()", [$idOrSlug]);
    }

    public static function countPostView(int $id): void
    {
        $seen = \ManasFresh\Core\Session::get('viewed_posts', []);
        if (!is_array($seen) || in_array($id, $seen, true) || \ManasFresh\Core\Request::isBot()) {
            return;
        }
        $seen[] = $id;
        \ManasFresh\Core\Session::set('viewed_posts', array_slice($seen, -100));
        Database::execute('UPDATE blog_posts SET views = views + 1 WHERE id = ?', [$id]);
    }

    public static function page(string $slug): ?array
    {
        if (!isset(self::PAGES[$slug])) {
            return null;
        }
        [$title, $key] = self::PAGES[$slug];
        if ($slug === 'grievance') {
            $html = '<p>In accordance with the Consumer Protection (E-Commerce) Rules, 2020, the details of our Grievance Officer are below. '
                . 'We acknowledge complaints within 48 hours and resolve them within one month.</p>'
                . '<ul><li><strong>Name:</strong> ' . e(Settings::str('grievance_officer_name') ?: '—') . '</li>'
                . '<li><strong>Email:</strong> ' . e(Settings::str('grievance_officer_email') ?: '—') . '</li>'
                . '<li><strong>Phone:</strong> ' . e(Settings::str('grievance_officer_phone') ?: '—') . '</li>'
                . '<li><strong>Seller:</strong> ' . e(Settings::str('seller_legal_name') ?: Settings::str('site_name')) . '</li>'
                . '<li><strong>Address:</strong> ' . e(Settings::str('seller_address') ?: Settings::str('site_address')) . '</li></ul>';
        } else {
            $html = HtmlSanitizer::clean(Settings::str($key));
        }
        return ['slug' => $slug, 'title' => $title, 'content' => $html, 'url' => Url::to('page.php', ['slug' => $slug])];
    }

    public static function about(): array
    {
        return ['title' => 'About ' . Settings::str('site_name', 'ManasFresh'), 'content' => HtmlSanitizer::clean(Settings::str('about_us_content'))];
    }

    // ---- admin ------------------------------------------------------------------------------------

    public static function saveSlide(array $admin, ?int $id, array $d, ?string $image): int
    {
        $v = new Validator($d);
        $vals = [
            'title' => $v->text('title', 190, true),
            'subtitle' => $v->text('subtitle', 500),
            'button_text' => $v->text('button_text', 80),
            'button_link' => $v->text('button_link', 255),
            'display_order' => $v->int('display_order', 0, 100000, false) ?? 0,
            'status' => $v->enum('status', ['active', 'inactive']) ?? 'active',
        ];
        if ($vals['button_link'] !== null && self::safeLink($vals['button_link']) === null) {
            $v->error('button_link', 'Use a relative path on this site (e.g. products.php?category=honey).');
        }
        if ($id === null && $image === null) {
            $v->error('image', 'An image is required.');
        }
        $v->throwIfErrors();
        if ($image !== null) {
            $vals['image'] = $image;
        }
        $cols = array_keys($vals);
        if ($id === null) {
            $nid = Database::insert('INSERT INTO hero_slides (' . implode(', ', $cols) . ') VALUES (' . Database::placeholders(count($cols)) . ')', array_values($vals));
            Audit::log($admin, 'slide.created', 'hero_slide', $nid, null, $vals);
            return $nid;
        }
        $before = Database::fetch('SELECT * FROM hero_slides WHERE id = ?', [$id]);
        if (!$before) {
            throw ApiException::notFound('Slide not found.');
        }
        Database::execute('UPDATE hero_slides SET ' . implode(', ', array_map(static fn($c) => "{$c} = ?", $cols)) . ' WHERE id = ?', [...array_values($vals), $id]);
        Audit::log($admin, 'slide.updated', 'hero_slide', $id, $before, $vals);
        if ($image !== null && $before['image'] !== $image) {
            Upload::deletePublic('slides', $before['image']);
        }
        return $id;
    }

    public static function deleteSlide(array $admin, int $id): void
    {
        $s = Database::fetch('SELECT * FROM hero_slides WHERE id = ?', [$id]);
        if (!$s) {
            throw ApiException::notFound('Slide not found.');
        }
        Database::execute('DELETE FROM hero_slides WHERE id = ?', [$id]);
        Audit::log($admin, 'slide.deleted', 'hero_slide', $id, $s, null);
        Upload::deletePublic('slides', $s['image']);
    }

    public static function savePost(array $admin, ?int $id, array $d, ?string $image): int
    {
        $v = new Validator($d);
        $title = $v->text('title', 190, true);
        $slug = trim((string) ($d['slug'] ?? '')) ?: Catalog::slugify((string) $title);
        if (!Validator::isSlug($slug)) {
            $v->error('slug', 'Slug: lowercase letters, digits and dashes.');
        } elseif (Database::fetchValue('SELECT id FROM blog_posts WHERE slug = ? AND id <> ?', [$slug, $id ?? 0])) {
            $v->error('slug', 'This slug is already used.');
        }
        $status = $v->enum('status', ['draft', 'published', 'inactive']) ?? 'draft';
        $content = HtmlSanitizer::clean((string) ($d['content'] ?? ''));
        if ($content === '') {
            $v->error('content', 'Content is required.');
        }
        $pub = trim((string) ($d['published_at'] ?? ''));
        $publishedAt = null;
        if ($pub !== '') {
            $publishedAt = Time::storeDateToUtc(substr($pub, 0, 10));
            if ($publishedAt === null) {
                $v->error('published_at', 'Use YYYY-MM-DD.');
            }
        }
        $vals = ['title' => $title, 'slug' => $slug, 'excerpt' => $v->text('excerpt', 500), 'content' => $content, 'status' => $status];
        $v->throwIfErrors();
        if ($status === 'published') {
            $vals['published_at'] = $publishedAt ?? (Database::fetchValue('SELECT published_at FROM blog_posts WHERE id = ?', [$id ?? 0]) ?: Time::nowDb());
        } elseif ($publishedAt !== null) {
            $vals['published_at'] = $publishedAt;
        }
        if ($image !== null) {
            $vals['image'] = $image;
        }
        $cols = array_keys($vals);
        if ($id === null) {
            $vals['created_by_admin_id'] = (int) $admin['id'];
            $cols = array_keys($vals);
            $nid = Database::insert('INSERT INTO blog_posts (' . implode(', ', $cols) . ') VALUES (' . Database::placeholders(count($cols)) . ')', array_values($vals));
            Audit::log($admin, 'blog.created', 'blog_post', $nid, null, ['title' => $title, 'status' => $status]);
            return $nid;
        }
        $before = Database::fetch('SELECT id, title, status, image FROM blog_posts WHERE id = ?', [$id]);
        if (!$before) {
            throw ApiException::notFound('Post not found.');
        }
        Database::execute('UPDATE blog_posts SET ' . implode(', ', array_map(static fn($c) => "{$c} = ?", $cols)) . ' WHERE id = ?', [...array_values($vals), $id]);
        Audit::log($admin, 'blog.updated', 'blog_post', $id, $before, ['title' => $title, 'status' => $status]);
        if ($image !== null && $before['image'] && $before['image'] !== $image) {
            Upload::deletePublic('blog', $before['image']);
        }
        return $id;
    }

    public static function deletePost(array $admin, int $id): void
    {
        $p = Database::fetch('SELECT id, title, image FROM blog_posts WHERE id = ?', [$id]);
        if (!$p) {
            throw ApiException::notFound('Post not found.');
        }
        Database::execute('DELETE FROM blog_posts WHERE id = ?', [$id]);
        Audit::log($admin, 'blog.deleted', 'blog_post', $id, $p, null);
        Upload::deletePublic('blog', $p['image']);
    }

    /** Save a policy page / about page body (sanitized). */
    public static function savePage(array $admin, string $key, string $html): void
    {
        $allowed = ['about_us_content', 'privacy_policy_content', 'terms_content', 'refund_policy_content', 'shipping_policy_content', 'account_deletion_content'];
        if (!in_array($key, $allowed, true)) {
            throw ApiException::notFound('Unknown page.');
        }
        $clean = HtmlSanitizer::clean($html);
        $before = Settings::str($key);
        Settings::set($key, $clean, 'html');
        Audit::log($admin, 'page.updated', 'setting', $key, ['length' => mb_strlen($before)], ['length' => mb_strlen($clean)]);
    }
}
