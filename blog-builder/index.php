<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';
require_once dirname(__DIR__) . '/blog-builder-bootstrap.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}
$csrfToken = jg_admin_csrf_token();
jg_admin_release_session();

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$pageCssVersion = (string) @filemtime(__DIR__ . '/blog-builder.css');
$pageJsVersion = (string) @filemtime(__DIR__ . '/blog-builder.js');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>ZERO Blog Studio | Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('website'); ?>
    <?php ed4_head([], ['ed4/pages-growth.css']); ?>
</head>
<body class="admin-body is-dashboard is-blog-builder-page ed-growth">
    <div class="admin-build-badge" aria-label="Dashboard build version">Build exec4.2.0</div>
    <div class="admin-app admin-app-suite" data-blog-builder data-blog-mode="library" data-blog-may="<?php echo jg_access_may('blogs', 'publish') ? 'publish' : (jg_access_may('blogs', 'write') ? 'write' : 'read'); ?>" data-endpoint="../api/blogs/" data-csrf-token="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
        <div class="admin-shell">
            <?php render_admin_sidebar('blog-builder'); ?>
            <div class="admin-shell-main blog-builder-page">
                <header class="admin-topbar blog-builder-topbar">
                    <div class="admin-topbar-left g-titletab">
                        <div class="admin-topbar-brand" data-blog-only="library">
                            <h1>Blog studio</h1>
                        </div>
                        <button type="button" class="g-back" data-back-to-library data-blog-only="editor" aria-label="Back to Blog studio" title="Back to Blog studio">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
                        </button>
                        <div class="admin-topbar-brand g-titlestack" data-blog-only="editor">
                            <button type="button" class="g-crumb" data-back-to-library>Blog studio</button>
                            <h1 data-editor-heading>Untitled article</h1>
                        </div>
                        <span class="ed-pill blog-status-badge" data-current-status data-blog-only="editor">Draft</span>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="g-top-actions" data-blog-only="library">
                            <button type="button" class="ed-frame-btn is-primary" data-new-post>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg>
                                <span>New article</span>
                            </button>
                        </div>
                        <div class="g-top-actions blog-editor-actions" data-blog-only="editor">
                            <button type="button" class="ed-frame-btn g-collapse-label" data-preview-post title="Preview article" aria-label="Preview article">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.8"/></svg>
                                <span>Preview</span>
                            </button>
                            <button type="button" class="ed-frame-btn g-collapse-label blog-share-button" data-share-preview title="Share private preview" aria-label="Share private preview">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="18" cy="5.5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="18.5" r="2.5"/><path d="m8.3 10.8 7.4-4.1M8.3 13.2l7.4 4.1"/></svg>
                                <span>Share</span><i class="g-share-dot" aria-hidden="true"></i>
                            </button>
                            <div class="g-menu-wrap">
                                <button type="button" class="ed-frame-btn blog-more-button" data-more-toggle aria-expanded="false" aria-haspopup="menu" aria-label="More article actions">
                                    <span>More</span>
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg>
                                </button>
                                <div class="blog-more-menu ed-menu g-menu" data-more-menu role="menu" hidden>
                                    <button type="button" role="menuitem" data-duplicate-post>Duplicate article</button>
                                    <button type="button" role="menuitem" data-history-toggle>Version history</button>
                                    <button type="button" role="menuitem" class="is-danger" data-archive-post>Archive article</button>
                                </div>
                            </div>
                            <button type="button" class="ed-frame-btn" data-save-draft>Save draft</button>
                            <button type="button" class="ed-frame-btn is-primary" data-schedule-post>Schedule</button>
                            <button type="button" class="ed-frame-btn is-primary" data-review-post>Send for review</button>
                        </div>
                        <?php render_admin_topbar_action_buttons('blog-builder'); ?>
                    </div>
                </header>

                <main class="blog-studio" aria-label="ZERO blog writing workspace">
                    <div class="g-blog-library" data-blog-only="library">
                        <div class="g-blog-head">
                            <section class="ed-card g-publish" data-delivery-control>
                                <div class="g-publish-copy">
                                    <h2>Publishing</h2>
                                    <p data-delivery-label>Loading…</p>
                                </div>
                                <a class="g-quiet-link" href="https://zerofoods.id/articles/sandbox/" target="_blank" rel="noopener noreferrer" data-sandbox-link hidden>Open sandbox <span aria-hidden="true">↗</span></a>
                                <div class="ed-seg blog-delivery-switch" role="group" aria-label="Website article visibility">
                                    <button type="button" data-delivery-mode="off"><i aria-hidden="true"></i>Off</button>
                                    <button type="button" data-delivery-mode="sandbox"><i aria-hidden="true"></i>Sandbox</button>
                                    <button type="button" data-delivery-mode="live"><i aria-hidden="true"></i>Live</button>
                                </div>
                            </section>
                            <button type="button" class="g-start-card" data-new-post>
                                <span class="g-start-plus" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 6v12M6 12h12"/></svg></span>
                                <span><strong>Start a ZERO story</strong><small>Healthy eating, keeping fit, losing weight</small></span>
                            </button>
                        </div>

                        <section class="g-table-card blog-library" aria-label="Article library">
                            <div class="g-table-head">
                                <div class="ed-seg g-tabs" role="group" aria-label="Filter by status">
                                    <button type="button" class="is-active" aria-pressed="true" data-library-status="" style="min-width:64px"><span>All</span><b data-stat="total">0</b></button>
                                    <button type="button" aria-pressed="false" data-library-status="draft" style="min-width:76px"><span>Drafts</span><b data-stat="draft">0</b></button>
                                    <button type="button" aria-pressed="false" data-library-status="in_review" style="min-width:97px"><span>In review</span><b data-stat="in_review">0</b></button>
                                    <button type="button" aria-pressed="false" data-library-status="scheduled" style="min-width:97px"><span>Scheduled</span><b data-stat="scheduled">0</b></button>
                                    <button type="button" aria-pressed="false" data-library-status="ready" style="min-width:69px"><span>Queue</span><b data-stat="ready">0</b></button>
                                </div>
                                <span class="g-grow"></span>
                                <label class="g-search">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg>
                                    <input type="search" data-library-search placeholder="Title, author or topic" aria-label="Search articles">
                                </label>
                                <label class="g-filter">
                                    <span>Topic</span>
                                    <select data-library-topic aria-label="Filter articles by topic">
                                        <option value="">All</option>
<?php foreach (jg_blog_topics() as $topicKey => $topic): ?>
                                        <option value="<?php echo htmlspecialchars($topicKey, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(ucfirst(strtolower($topic['label'])), ENT_QUOTES, 'UTF-8'); ?></option>
<?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="g-filter">
                                    <span>Sort</span>
                                    <select data-library-sort aria-label="Sort articles">
                                        <option value="updated">Recently edited</option>
                                        <option value="scheduled">Schedule date</option>
                                        <option value="title">Title A–Z</option>
                                    </select>
                                </label>
                            </div>
                            <div class="g-table-scroll">
                                <table class="g-table is-stack blog-library-table">
                                    <thead>
                                        <tr><th scope="col">Title</th><th scope="col">Topic</th><th scope="col">Author</th><th scope="col">Status</th><th scope="col">Date</th></tr>
                                    </thead>
                                    <tbody data-library-list aria-live="polite">
                                        <tr class="g-skel-row"><td colspan="5"><span class="ed-skel"></span></td></tr>
                                        <tr class="g-skel-row"><td colspan="5"><span class="ed-skel"></span></td></tr>
                                        <tr class="g-skel-row"><td colspan="5"><span class="ed-skel"></span></td></tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="g-table-foot">
                                <span data-library-count></span>
                                <span class="g-grow"></span>
                                <div class="g-pager" data-library-pager hidden>
                                    <button type="button" class="g-page-btn" data-library-page="-1" aria-label="Previous page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
                                    <span data-library-page-text>1 / 1</span>
                                    <button type="button" class="g-page-btn" data-library-page="1" aria-label="Next page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                                </div>
                            </div>
                        </section>
                    </div>

                    <div class="blog-workbench" data-blog-only="editor">
                        <section class="blog-editor-shell" data-editor-shell>
                            <div class="blog-editor-empty ed-empty" data-editor-empty hidden>
                                <strong>Start a ZERO story</strong>
                                <span>Choose an article from the library, or create a new draft.</span>
                                <button type="button" class="ed-btn is-primary" data-new-post>Create an article</button>
                            </div>

                            <form class="blog-editor" data-editor-form hidden>
                                <input type="hidden" name="id" value="">
                                <input type="hidden" name="version" value="0">
                                <input type="hidden" name="featured_asset_id" value="">
                                <p class="blog-lock-note" data-lock-note role="note" hidden></p>
                                <div class="blog-writing-page">
                                    <div class="blog-writing-intro">
                                        <label class="blog-topic-field">
                                            <span class="ed-sr">Article topic</span>
                                            <select name="topic">
<?php foreach (jg_blog_topics() as $topicKey => $topic): ?>
                                                <option value="<?php echo htmlspecialchars($topicKey, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(ucfirst(strtolower($topic['label'])), ENT_QUOTES, 'UTF-8'); ?></option>
<?php endforeach; ?>
                                            </select>
                                        </label>
                                        <textarea class="blog-title-input" name="title" rows="1" maxlength="240" placeholder="Write a clear, helpful title" aria-label="Article title"></textarea>
                                        <div class="blog-slug-preview"><span>zerofoods.id/blog/</span><strong data-slug-preview>untitled-article</strong></div>
                                        <label class="blog-excerpt-field">
                                            <span class="ed-sr">Summary</span>
                                            <textarea name="excerpt" rows="2" maxlength="400" placeholder="Summary: what readers will learn, in one or two sentences"></textarea>
                                            <small><span data-excerpt-count>0</span>/400</small>
                                        </label>
                                    </div>

                                    <div class="blog-format-toolbar" role="toolbar" aria-label="Article formatting">
                                        <label class="blog-font-control" title="Font on the ZERO website"><span class="ed-sr">Website font</span><select name="font_key" data-article-font-select aria-label="Article font on the ZERO website">
<?php foreach (jg_blog_fonts() as $fontKey => $fontLabel): ?>
                                            <option value="<?php echo htmlspecialchars($fontKey, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($fontLabel, ENT_QUOTES, 'UTF-8'); ?></option>
<?php endforeach; ?>
                                        </select></label>
                                        <div class="blog-format-group" role="group" aria-label="History controls">
                                            <button type="button" data-undo title="Undo (Ctrl+Z)" aria-label="Undo" disabled>
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg>
                                            </button>
                                            <button type="button" data-redo title="Redo (Ctrl+Shift+Z)" aria-label="Redo" disabled>
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 14 5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/></svg>
                                            </button>
                                        </div>
                                        <div class="blog-format-group" role="group" aria-label="Text style">
                                            <button type="button" data-format="formatBlock" data-value="p" title="Paragraph">P</button>
                                            <button type="button" data-format="formatBlock" data-value="h2" title="Heading 2">H2</button>
                                            <button type="button" data-format="formatBlock" data-value="h3" title="Heading 3">H3</button>
                                        </div>
                                        <div class="blog-format-group" role="group" aria-label="Text formatting">
                                            <button type="button" data-format="bold" title="Bold" aria-label="Bold"><strong>B</strong></button>
                                            <button type="button" data-format="italic" title="Italic" aria-label="Italic"><em>I</em></button>
                                            <button type="button" data-format="insertOrderedList" title="Numbered list" aria-label="Numbered list">
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 6h10M10 12h10M10 18h10M4 4.5h1.5V9M4 9h3M4 14.5c0-.8.7-1.5 1.5-1.5s1.5.6 1.5 1.3c0 1.2-3 2.2-3 3.7h3"/></svg>
                                            </button>
                                            <button type="button" data-format="insertUnorderedList" title="Bulleted list" aria-label="Bulleted list">
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01"/></svg>
                                            </button>
                                            <button type="button" data-format="formatBlock" data-value="blockquote" title="Quote" aria-label="Quote">
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 7H6.5A1.5 1.5 0 0 0 5 8.5V12h5V7ZM10 12c0 3-1.5 5-4.5 5.5M19 7h-3.5A1.5 1.5 0 0 0 14 8.5V12h5V7ZM19 12c0 3-1.5 5-4.5 5.5"/></svg>
                                            </button>
                                        </div>
                                        <div class="blog-format-group" role="group" aria-label="Links and media">
                                            <button type="button" data-add-link title="Add link" aria-label="Add link">
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l2-2a5 5 0 0 0-7-7l-1 1"/><path d="M14 11a5 5 0 0 0-7.5-.5l-2 2a5 5 0 0 0 7 7l1-1"/></svg>
                                            </button>
                                            <button type="button" data-inline-image title="Insert image" aria-label="Insert image">
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="9.5" r="1.5"/><path d="m20.5 15.5-4.5-4.5-9 8.5"/></svg>
                                            </button>
                                            <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple data-inline-image-input hidden>
                                            <button type="button" data-add-youtube title="Embed YouTube video" aria-label="Embed YouTube video">
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5.5" width="18" height="13" rx="3.5"/><path d="m10.5 9.5 4 2.5-4 2.5Z"/></svg>
                                            </button>
                                            <button type="button" data-format="removeFormat" title="Clear formatting" aria-label="Clear formatting">
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5h12M12 5l-3.5 14M15 13l5 5M20 13l-5 5"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                    <section class="blog-image-layout" data-image-layout hidden contenteditable="false" aria-label="Selected image layout">
                                        <div class="blog-image-layout-head">
                                            <strong>Image layout</strong>
                                            <small>Drag to move · corners resize · double-click to crop</small>
                                            <button type="button" class="g-icon-close" data-image-layout-close aria-label="Close image controls"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                                        </div>
                                        <div class="ed-seg blog-image-flow" role="group" aria-label="Text flow around image">
                                            <button type="button" data-image-align="center">No wrap</button>
                                            <button type="button" data-image-align="right">Text left</button>
                                            <button type="button" data-image-align="left">Text right</button>
                                        </div>
                                        <label class="blog-image-alt"><span>Alt text</span><input type="text" maxlength="240" placeholder="Describe this image for accessibility" data-image-alt></label>
                                        <div class="blog-image-layout-foot">
                                            <button type="button" class="ed-btn is-quiet is-small blog-image-reset-crop" data-image-reset-crop>Reset crop</button>
                                            <button type="button" class="ed-btn is-danger is-small blog-image-remove" data-image-remove>Remove image</button>
                                        </div>
                                    </section>
                                    <div class="blog-body-editor" data-body-editor contenteditable="true" role="textbox" aria-multiline="true" aria-label="Article body" data-placeholder="Begin with the idea your reader needs most. Drag images into the article, then use short paragraphs, useful headings and practical steps."></div>
                                    <footer class="blog-writing-footer">
                                        <span><strong data-word-count>0</strong> words</span>
                                        <span><strong data-read-time>1</strong> min read</span>
                                        <span data-article-meta hidden>New article</span>
                                        <span class="blog-topbar-state" aria-live="polite"><i class="blog-save-dot" data-save-dot aria-hidden="true"></i><strong data-save-state>Ready</strong><span class="g-save-note">· saves after each change</span></span>
                                    </footer>
                                </div>
                            </form>
                        </section>

                        <aside class="blog-inspector" data-inspector hidden aria-label="Article settings">
                            <div class="blog-inspector-tabs" role="tablist" aria-label="Article settings">
                                <button type="button" class="is-active" data-inspector-tab="settings" role="tab" aria-selected="true">Settings</button>
                                <button type="button" data-inspector-tab="seo" role="tab" aria-selected="false">Search</button>
                                <button type="button" data-inspector-tab="checklist" role="tab" aria-selected="false">Checks <b data-checks-count>0/7</b></button>
                            </div>

                            <div class="blog-inspector-panel is-active" data-inspector-panel="settings">
                                <div class="blog-field">
                                    <span>Status</span>
                                    <select name="status" data-status-select class="ed-sr" tabindex="-1" aria-hidden="true"><option value="draft">Draft</option><option value="in_review">In review</option><option value="scheduled">Scheduled</option><option value="archived">Archived</option></select>
                                    <div class="ed-seg blog-status-seg" role="radiogroup" aria-label="Status">
                                        <button type="button" role="radio" aria-checked="true" data-status-option="draft">Draft</button>
                                        <button type="button" role="radio" aria-checked="false" data-status-option="in_review">In review</button>
                                        <button type="button" role="radio" aria-checked="false" data-status-option="scheduled">Scheduled</button>
                                        <button type="button" role="radio" aria-checked="false" data-status-option="archived">Archived</button>
                                    </div>
                                </div>
                                <label class="blog-field"><span>Author</span><input name="author" maxlength="120" value="ZERO Editorial" placeholder="Author name" data-author-input></label>
                                <label class="blog-field"><span>Link</span><span class="blog-prefix-input"><span>/blog/</span><input name="slug" maxlength="220" placeholder="article-url" data-slug-input></span></label>
                                <div class="blog-field">
                                    <span>Cover image</span>
                                    <label class="blog-cover-drop" data-cover-drop>
                                        <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-cover-input>
                                        <span class="blog-cover-thumb"><img data-cover-preview alt="" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="9.5" r="1.5"/><path d="m20.5 15.5-4.5-4.5-9 8.5"/></svg></span>
                                        <span class="blog-cover-copy"><strong data-cover-name>No cover yet</strong><small>JPEG, PNG, WebP or GIF, 5 MB max</small></span>
                                        <span class="blog-cover-empty" data-cover-empty>Upload</span>
                                        <span class="blog-cover-change" data-cover-change hidden>Change</span>
                                    </label>
                                </div>
                                <div class="blog-field blog-schedule-card" data-schedule-card>
                                    <label for="blog-schedule-at">Publish at · Jakarta time</label>
                                    <span class="g-date-field"><span class="g-date-text" data-schedule-text>Pick a time</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5.5h12a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7.5a2 2 0 0 1 2-2zM4 10h16M8.5 3.5v4M15.5 3.5v4"/></svg><input id="blog-schedule-at" class="g-date-native" type="datetime-local" name="scheduled_at" data-schedule-input></span>
                                    <div class="blog-schedule-shortcuts">
                                        <button type="button" class="ed-btn is-small" data-schedule-shortcut="tomorrow">Tomorrow 09.00</button>
                                        <button type="button" class="ed-btn is-small" data-schedule-shortcut="monday">Next Monday</button>
                                    </div>
                                </div>
                                <div class="blog-distribution-note" role="note">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
                                    <p>The schedule is saved here, but this release doesn't upload anything to zerofoods.id.</p>
                                </div>
                            </div>

                            <div class="blog-inspector-panel" data-inspector-panel="seo" hidden>
                                <label class="blog-field"><span>Search title</span><input name="seo_title" maxlength="240" placeholder="Uses the article title when empty" data-seo-title><small><b data-seo-title-count>0</b>/60 recommended</small></label>
                                <label class="blog-field"><span>Meta description</span><textarea name="seo_description" rows="5" maxlength="320" placeholder="A short summary for search results" data-seo-description></textarea><small><b data-seo-description-count>0</b>/160 recommended</small></label>
                                <div class="blog-field">
                                    <span>Search result preview</span>
                                    <article class="blog-serp-preview">
                                        <small>zerofoods.id › blog › <span data-serp-slug>untitled-article</span></small>
                                        <h3 data-serp-title>Untitled article</h3>
                                        <p data-serp-description>Add a meta description or a summary to see how the page may look in search.</p>
                                    </article>
                                </div>
                            </div>

                            <div class="blog-inspector-panel" data-inspector-panel="checklist" hidden>
                                <div class="blog-readiness-score"><span>Ready to schedule</span><strong data-readiness-score>0%</strong><div><i data-readiness-bar></i></div></div>
                                <ul class="blog-checklist" data-checklist>
                                    <li data-check="title"><span aria-hidden="true"></span><p><strong>Clear title</strong><small>At least 8 characters</small></p></li>
                                    <li data-check="excerpt"><span aria-hidden="true"></span><p><strong>Useful summary</strong><small>At least 40 characters</small></p></li>
                                    <li data-check="body"><span aria-hidden="true"></span><p><strong>Substantial article</strong><small>At least 100 words</small></p></li>
                                    <li data-check="author"><span aria-hidden="true"></span><p><strong>Author credited</strong><small>Name is present</small></p></li>
                                    <li data-check="schedule"><span aria-hidden="true"></span><p><strong>Future schedule</strong><small>Jakarta date and time picked</small></p></li>
                                    <li data-check="image"><span aria-hidden="true"></span><p><strong>Cover image</strong><small>Recommended, not required</small></p></li>
                                    <li data-check="seo"><span aria-hidden="true"></span><p><strong>Search description</strong><small>Recommended, not required</small></p></li>
                                </ul>
                            </div>
                        </aside>
                    </div>
                </main>
            </div>
        </div>

        <dialog class="blog-preview-dialog g-dialog is-wide" data-preview-dialog aria-label="Article preview">
            <div class="blog-preview-frame">
                <header class="g-dialog-head">
                    <div><h2>Preview</h2><p>How the article reads on a desktop screen</p></div>
                    <button type="button" class="g-icon-close" data-preview-close aria-label="Close preview"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                </header>
                <article class="blog-preview-article">
                    <span class="blog-preview-topic"><span data-preview-topic>Healthy eating</span> · <span data-preview-reading>1 min read</span></span>
                    <h1 data-preview-title>Untitled article</h1>
                    <p class="blog-preview-excerpt" data-preview-excerpt></p>
                    <div class="blog-preview-byline"><span data-preview-author>ZERO Editorial</span></div>
                    <img data-preview-image alt="" hidden>
                    <div class="blog-preview-body" data-preview-body></div>
                </article>
            </div>
        </dialog>

        <dialog class="blog-youtube-dialog g-dialog" data-youtube-dialog aria-labelledby="blog-youtube-title">
            <form class="blog-youtube-card" data-youtube-form>
                <header class="g-dialog-head">
                    <div><h2 id="blog-youtube-title">Add a video</h2><p>Readers see a light preview first, then play it in a pop-up or on YouTube.</p></div>
                    <button type="button" class="g-icon-close" data-youtube-close aria-label="Close YouTube video dialog"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                </header>
                <label class="blog-youtube-url-field g-field">
                    <span>YouTube link</span>
                    <input type="url" inputmode="url" autocomplete="off" placeholder="https://www.youtube.com/watch?v=…" data-youtube-url required>
                    <small data-youtube-error>youtube.com and youtu.be links work</small>
                </label>
                <div class="blog-youtube-insert-preview" data-youtube-insert-preview hidden>
                    <img data-youtube-insert-image alt="YouTube video preview">
                    <span class="g-play" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M9 6.5v11l9-5.5z"/></svg></span>
                    <small class="g-preview-ready"><i aria-hidden="true"></i>Preview ready</small>
                </div>
                <footer class="g-dialog-foot">
                    <button type="button" class="ed-btn is-quiet" data-youtube-cancel>Cancel</button>
                    <button type="submit" class="ed-btn is-primary" data-youtube-insert disabled>Insert video</button>
                </footer>
            </form>
        </dialog>

        <dialog class="blog-youtube-player-dialog g-dialog is-wide" data-youtube-player-dialog aria-label="Video preview">
            <div class="blog-youtube-player-card">
                <header class="g-dialog-head">
                    <div><h2>Video preview</h2><p>Playing from YouTube</p></div>
                    <button type="button" class="g-icon-close" data-youtube-player-close aria-label="Close video player"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                </header>
                <div class="blog-youtube-player-frame" data-youtube-player-frame></div>
                <footer class="g-dialog-foot is-split">
                    <small>YouTube may use cookies and collect viewing data once playback starts.</small>
                    <a class="ed-btn is-small" href="#" target="_blank" rel="noopener noreferrer" data-youtube-player-link>View on YouTube <span aria-hidden="true">↗</span></a>
                </footer>
            </div>
        </dialog>

        <dialog class="blog-share-dialog g-dialog" data-share-dialog aria-labelledby="blog-share-title">
            <div class="blog-share-card">
                <header class="g-dialog-head">
                    <div><h2 id="blog-share-title">Share this draft</h2><p class="blog-share-intro">Anyone with the link can read the latest saved version without signing in. It never appears on the ZERO website.</p></div>
                    <button type="button" class="g-icon-close" data-share-close aria-label="Close share preview"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                </header>
                <div class="blog-share-link" data-share-link-wrap hidden>
                    <label for="blog-share-url">Preview link</label>
                    <div class="g-copy-field"><input id="blog-share-url" type="url" readonly data-share-url><button type="button" class="ed-btn is-quiet is-small" data-share-copy>Copy</button></div>
                    <span class="g-live-note"><i aria-hidden="true"></i>Active · new saves show up automatically</span>
                </div>
                <div class="blog-share-empty" data-share-empty>
                    <strong>No preview link yet</strong>
                    <span>Create an unlisted link when the draft is ready to share.</span>
                </div>
                <footer class="g-dialog-foot">
                    <a class="ed-btn" data-share-open target="_blank" rel="noopener" hidden>Open preview</a>
                    <span class="blog-share-manage" data-share-management hidden>
                        <button type="button" class="ed-btn" data-share-regenerate>New link</button>
                        <span class="g-grow"></span>
                        <button type="button" class="ed-btn is-danger" data-share-disable>Stop sharing</button>
                    </span>
                    <button type="button" class="ed-btn is-primary" data-share-enable>Create preview link</button>
                </footer>
            </div>
        </dialog>

        <dialog class="blog-history-dialog g-dialog" data-history-dialog aria-labelledby="blog-history-title">
            <div class="blog-history-card">
                <header class="g-dialog-head">
                    <div><h2 id="blog-history-title">Earlier versions</h2><p>Restoring keeps your current text in history, so you can always come back.</p></div>
                    <button type="button" class="g-icon-close" data-history-close aria-label="Close history"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                </header>
                <div class="blog-history-list" data-history-list><p class="blog-muted">No earlier versions yet.</p></div>
            </div>
        </dialog>

        <?php render_admin_notification_drawer(); ?>
    </div>
    <?php render_admin_chrome_script('../'); ?>
    <script type="module" src="./blog-builder.js?v=<?php echo urlencode($pageJsVersion ?: '1'); ?>"></script>
</body>
</html>
