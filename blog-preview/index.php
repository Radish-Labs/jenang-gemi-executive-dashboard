<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/ed4.php';

require dirname(__DIR__) . '/blog-builder-bootstrap.php';

header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; img-src 'self' data: https://i.ytimg.com; style-src 'self'; style-src-attr 'unsafe-inline'; font-src 'self'; script-src 'self'; frame-src https://www.youtube-nocookie.com; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");

$token = strtolower(trim((string) ($_GET['token'] ?? '')));
$post = null;
try {
    $post = jg_blog_shared_post(jg_blog_db(), $token);
} catch (Throwable $error) {
    if (!($error instanceof OutOfBoundsException)) {
        error_log('ZERO blog preview: ' . $error->getMessage());
    }
}

if (!is_array($post)) {
    http_response_code(404);
}

$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$topics = jg_blog_topics();
$topic = is_array($post) ? ($topics[$post['topic']] ?? $topics['healthy-eating']) : $topics['healthy-eating'];
$bodyHtml = is_array($post) ? jg_blog_public_body_html((string) $post['body_html'], $token) : '';
$coverUrl = is_array($post) && !empty($post['featured_asset_id'])
    ? '/blog-preview/asset.php?token=' . rawurlencode($token) . '&amp;id=' . (int) $post['featured_asset_id']
    : '';
$updatedLabel = '';
if (is_array($post) && !empty($post['updated_at'])) {
    try {
        $updatedLabel = (new DateTimeImmutable((string) $post['updated_at']))
            ->setTimezone(new DateTimeZone(JG_BLOG_TIMEZONE))
            ->format('j M Y, H:i') . ' WIB';
    } catch (Throwable) {
        $updatedLabel = '';
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title><?php echo $post ? $escape($post['title']) . ' · Private ZERO preview' : 'Preview unavailable · ZERO'; ?></title>
    <?php /* The public preview reads like the ZERO website, so it is always light. Its strict security
             policy allows no inline script, so the head leaves out the prefetch rules. */ ?>
    <?php ed4_head([], ['ed4/pages-growth.css'], false); ?>
</head>
<body class="ed-growth ed-preview">
    <header class="preview-bar">
        <span class="preview-brand">ZERO</span>
    </header>
<?php if (!$post): ?>
    <main class="preview-unavailable">
        <div class="preview-unavailable-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 13a5 5 0 0 0 7.5.5l2-2a5 5 0 0 0-7-7l-1 1"/><path d="M14 11a5 5 0 0 0-7.5-.5l-2 2a5 5 0 0 0 7 7l1-1"/><path d="M4 4l16 16"/></svg></div>
        <h1>This preview is unavailable</h1>
        <p>The link may have been replaced, or sharing was turned off. Ask the ZERO team for a new preview link.</p>
    </main>
<?php else: ?>
    <main>
        <article class="preview-article" data-article-font="<?php echo $escape($post['font_key']); ?>" data-topic="<?php echo $escape($post['topic']); ?>">
            <header class="preview-article-header">
                <span class="preview-topic"><?php echo $escape(ucfirst(strtolower((string) $topic['label']))); ?> · <?php echo (int) $post['reading_minutes']; ?> min read</span>
                <h1><?php echo $escape($post['title']); ?></h1>
                <div class="preview-meta">
                    <span><?php echo $escape($post['author']); ?></span>
                    <?php if ($updatedLabel !== ''): ?><span>Updated <?php echo $escape($updatedLabel); ?></span><?php endif; ?>
                </div>
                <?php if ((string) $post['excerpt'] !== ''): ?><p class="preview-excerpt"><?php echo $escape($post['excerpt']); ?></p><?php endif; ?>
            </header>
            <?php if ($coverUrl !== ''): ?><img class="preview-cover" src="<?php echo $coverUrl; ?>" alt="<?php echo $escape($post['title']); ?>" loading="eager"><?php endif; ?>
            <div class="preview-body blog-preview-body"><?php echo $bodyHtml !== '' ? $bodyHtml : '<p class="preview-empty">This draft has no article text yet.</p>'; ?></div>
        </article>
    </main>
    <aside class="preview-dock" aria-label="Private preview">
        <span class="preview-dock-status"><i aria-hidden="true"></i>Preview · not published</span>
        <button type="button" class="preview-dock-copy" data-copy-preview-link>Copy link</button>
    </aside>
<?php endif; ?>
    <dialog class="preview-youtube-dialog g-dialog is-wide" data-youtube-player-dialog aria-label="YouTube video">
        <div class="preview-youtube-card">
            <header class="g-dialog-head"><div><h2>YouTube video</h2><p>The player loads from YouTube once you choose to watch.</p></div><button type="button" class="g-icon-close" data-youtube-player-close aria-label="Close video player"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></header>
            <div class="preview-youtube-frame" data-youtube-player-frame></div>
            <footer class="g-dialog-foot"><a class="ed-btn is-small" href="#" target="_blank" rel="noopener noreferrer" data-youtube-player-link>View on YouTube <span aria-hidden="true">↗</span></a></footer>
        </div>
    </dialog>
    <script type="module" src="./blog-preview.js?v=<?php echo urlencode((string) (@filemtime(__DIR__ . '/blog-preview.js') ?: '1')); ?>"></script>
</body>
</html>
