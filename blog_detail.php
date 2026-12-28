<?php
// blog_detail.php - SEO-Optimized Single Blog Article Page (2-Column Editorial Layout)
require_once 'includes/security.php';
require_once 'config/db.php';
require_once 'includes/seo_helper.php';

$conn = getDB();
$settings = getAllSettings();
$slug = trim($_GET['slug'] ?? '');

if (empty($slug)) {
    header("Location: blog");
    exit();
}

$is_admin = isset($_SESSION['admin_id']);
$sql = $is_admin
    ? "SELECT * FROM blogs WHERE slug = ? LIMIT 1"
    : "SELECT * FROM blogs WHERE slug = ? AND status = 'published' LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $slug);
$stmt->execute();
$post = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$post) {
    http_response_code(404);
    include '404.php';
    exit();
}

// Increment views once per session per article
if (!isset($_SESSION['viewed_blogs'])) {
    $_SESSION['viewed_blogs'] = [];
}
if (!in_array($post['id'], $_SESSION['viewed_blogs'])) {
    $_SESSION['viewed_blogs'][] = $post['id'];
    $v_stmt = $conn->prepare("UPDATE blogs SET views = views + 1 WHERE id = ?");
    $v_stmt->bind_param("i", $post['id']);
    $v_stmt->execute();
    $v_stmt->close();
    $post['views']++;
}

// Fetch Related / Recent Posts for bottom grid & sidebar
$related = [];
$r_stmt = $conn->prepare("SELECT title, slug, category, featured_image, image_alt, reading_time, published_at, created_at FROM blogs WHERE status = 'published' AND id != ? ORDER BY (category = ?) DESC, COALESCE(published_at, created_at) DESC LIMIT 4");
$r_stmt->bind_param("is", $post['id'], $post['category']);
$r_stmt->execute();
$r_res = $r_stmt->get_result();
while ($r = $r_res->fetch_assoc()) {
    $related[] = $r;
}
$r_stmt->close();

// Fetch Categories with counts for sidebar
$sidebar_cats = [];
$cat_res = $conn->query("SELECT category, COUNT(*) AS cnt FROM blogs WHERE status = 'published' GROUP BY category ORDER BY cnt DESC, category ASC");
if ($cat_res) {
    while ($c = $cat_res->fetch_assoc()) {
        $sidebar_cats[] = $c;
    }
}

$base_url = get_base_url();
$canonical = $base_url . '/blog/' . $post['slug'];
$pub_iso = date('c', strtotime($post['published_at'] ?: $post['created_at']));
$mod_iso = date('c', strtotime($post['updated_at'] ?: $post['created_at']));
$og_img = !empty($post['featured_image']) ? ($base_url . '/' . $post['featured_image']) : ($base_url . '/assets/logo.png');

$seo_title = !empty($post['meta_title']) ? $post['meta_title'] : ($post['title'] . ' | ABSS Blog');
$seo_plain = strip_tags($post['content']);
$seo_desc = !empty($post['meta_description']) ? $post['meta_description'] : ($post['excerpt'] ?: (function_exists('mb_substr') ? mb_substr($seo_plain, 0, 155, 'UTF-8') : substr($seo_plain, 0, 155)));
$seo_keywords = !empty($post['meta_keywords']) ? $post['meta_keywords'] : ($post['category'] . ', ABSS Imamganj, residential coaching Bihar');

$article_schema = [
    '@context' => 'https://schema.org',
    '@type' => 'BlogPosting',
    'mainEntityOfPage' => [
        '@type' => 'WebPage',
        '@id' => $canonical
    ],
    'headline' => $post['title'],
    'description' => $seo_desc,
    'image' => $og_img,
    'author' => [
        '@type' => 'Person',
        'name' => $post['author_name'] ?: 'ABSS Editorial Team'
    ],
    'publisher' => [
        '@type' => 'EducationalOrganization',
        'name' => $settings['school_name'] ?? 'Awasiya Bal Shikshan Sansthan',
        'logo' => [
            '@type' => 'ImageObject',
            'url' => $base_url . '/assets/logo.png'
        ]
    ],
    'datePublished' => $pub_iso,
    'dateModified' => $mod_iso
];

$page_seo_config = [
    'title' => $seo_title,
    'description' => $seo_desc,
    'keywords' => $seo_keywords,
    'canonical' => $canonical,
    'type' => 'article',
    'image' => $og_img,
    'published_time' => $pub_iso,
    'modified_time' => $mod_iso,
    'section' => $post['category'],
    'article_schema' => $article_schema
];

// Sidebar Advertisement Config
$blog_ad_enabled = ($settings['blog_ad_enabled'] ?? '1') === '1';
$blog_ad_image = trim($settings['blog_ad_image'] ?? '');
$blog_ad_link = trim($settings['blog_ad_link'] ?? 'admission.php');
$blog_ad_title = trim($settings['blog_ad_title'] ?? 'Admissions Open 2026-27 — Apply Now');

include 'includes/header.php';
$pub_display = date('d M Y', strtotime($post['published_at'] ?: $post['created_at']));
$keyword_tags = array_filter(array_map('trim', explode(',', $post['meta_keywords'] ?? '')));
?>

<!-- Reading Progress Bar -->
<div id="readingProgressBar" style="position: fixed; top: 0; left: 0; height: 3.5px; width: 0%; background: linear-gradient(90deg, #38bdf8, #2563eb, #7c3aed); z-index: 9999; transition: width 0.1s linear;"></div>

<section class="blog-detail-wrapper">
    <div class="container">
        <!-- Breadcrumb -->
        <nav aria-label="Breadcrumb" class="blog-breadcrumb">
            <a href="index.php"><i class="fas fa-home"></i> Home</a>
            <i class="fas fa-chevron-right sep"></i>
            <a href="blog">Blog</a>
            <i class="fas fa-chevron-right sep"></i>
            <a href="blog?cat=<?= urlencode($post['category']) ?>"><?= htmlspecialchars($post['category']) ?></a>
            <i class="fas fa-chevron-right sep"></i>
            <span class="current"><?= htmlspecialchars(function_exists('mb_strimwidth') ? mb_strimwidth($post['title'], 0, 55, '...') : (strlen($post['title']) > 55 ? substr($post['title'], 0, 52) . '...' : $post['title'])) ?></span>
        </nav>

        <!-- 2-COLUMN LAYOUT: LEFT = BLOG ARTICLE | RIGHT = RELEVANT LINKS & ADVERTISEMENT -->
        <div class="blog-layout-2col">

            <!-- LEFT COLUMN: MAIN BLOG ARTICLE -->
            <main class="blog-main-col">
                <article class="blog-article-card">
                    <!-- Meta Header -->
                    <div class="article-meta-row">
                        <a href="blog?cat=<?= urlencode($post['category']) ?>" class="article-cat-badge">
                            <?= htmlspecialchars($post['category']) ?>
                        </a>
                        <span class="meta-item"><i class="far fa-calendar-alt"></i> <?= $pub_display ?></span>
                        <span class="meta-item"><i class="far fa-clock"></i> <?= (int)$post['reading_time'] ?> min read</span>
                        <span class="meta-item"><i class="far fa-eye"></i> <?= number_format((int)$post['views']) ?> views</span>
                        <?php if ($post['status'] === 'draft'): ?>
                            <span class="meta-item" style="background:#fef3c7; color:#b45309; padding:3px 10px; border-radius:50px;">Draft Preview</span>
                        <?php endif; ?>
                    </div>

                    <h1 class="article-h1"><?= htmlspecialchars($post['title']) ?></h1>

                    <!-- Author & Share Toolbar -->
                    <div class="article-author-bar">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <div class="author-avatar">
                                <i class="fas fa-user-graduate"></i>
                            </div>
                            <div>
                                <div style="font-weight: 800; color: #0f172a; font-size: 0.92rem;"><?= htmlspecialchars($post['author_name']) ?></div>
                                <div style="font-size: 0.78rem; color: #64748b; font-weight: 600;">Awasiya Bal Shikshan Sansthan • Imamganj</div>
                            </div>
                        </div>

                        <div class="share-toolbar">
                            <span style="font-size: 0.78rem; font-weight: 800; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em;">Share</span>
                            <a href="https://wa.me/?text=<?= urlencode($post['title'] . ' - ' . $canonical) ?>" target="_blank" rel="noopener" aria-label="Share on WhatsApp" class="share-btn share-wa"><i class="fab fa-whatsapp"></i></a>
                            <a href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($canonical) ?>" target="_blank" rel="noopener" aria-label="Share on Facebook" class="share-btn share-fb"><i class="fab fa-facebook-f"></i></a>
                            <a href="https://twitter.com/intent/tweet?text=<?= urlencode($post['title']) ?>&url=<?= urlencode($canonical) ?>" target="_blank" rel="noopener" aria-label="Share on X" class="share-btn share-x"><i class="fab fa-twitter"></i></a>
                            <button type="button" onclick="copyArticleUrl('<?= htmlspecialchars($canonical, ENT_QUOTES) ?>', this)" aria-label="Copy Link" class="share-btn share-copy"><i class="fas fa-link"></i></button>
                        </div>
                    </div>

                    <?php if (!empty($post['featured_image'])): ?>
                        <figure class="article-featured-figure">
                            <img src="<?= htmlspecialchars($post['featured_image']) ?>" alt="<?= htmlspecialchars($post['image_alt'] ?: $post['title']) ?>" decoding="async">
                            <?php if (!empty($post['image_alt'])): ?>
                                <figcaption><?= htmlspecialchars($post['image_alt']) ?></figcaption>
                            <?php endif; ?>
                        </figure>
                    <?php endif; ?>

                    <!-- Main Body -->
                    <div class="blog-article-content">
                        <?php
                        $clean_content = (string)$post['content'];
                        // Strip empty Quill/editor paragraphs like <p><br></p> or <p>&nbsp;</p>
                        $clean_content = preg_replace('/<p[^>]*>(?:\s|&nbsp;|<br\s*\/?>)*<\/p>/i', '', $clean_content);
                        // Collapse multiple consecutive <br> tags
                        $clean_content = preg_replace('/(<br\s*\/?>\s*){2,}/i', '<br>', $clean_content);
                        // Convert plain-text double-newlines to clean paragraphs if no HTML block tags exist
                        if (!preg_match('/<(p|h[1-6]|ul|ol|div|blockquote|table)\b/i', $clean_content)) {
                            $paragraphs = array_filter(array_map('trim', preg_split('/\r?\n\s*\r?\n/', trim($clean_content))));
                            $clean_content = '<p>' . implode('</p><p>', array_map('nl2br', $paragraphs)) . '</p>';
                        }
                        echo $clean_content;
                        ?>
                    </div>

                    <!-- Keywords / Tags -->
                    <?php if (!empty($keyword_tags)): ?>
                        <div class="article-tags-box">
                            <span style="font-size:0.8rem; font-weight:800; color:#64748b; margin-right:6px;"><i class="fas fa-tags"></i> Topics:</span>
                            <?php foreach (array_slice($keyword_tags, 0, 6) as $tag): ?>
                                <a href="blog?q=<?= urlencode($tag) ?>" class="article-tag-pill">#<?= htmlspecialchars($tag) ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Bottom Admission CTA -->
                    <div class="article-cta-banner">
                        <div style="flex: 1; min-width: 220px;">
                            <div style="font-size: 0.76rem; font-weight: 800; color: #38bdf8; text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 4px;">
                                <i class="fas fa-graduation-cap"></i> Admissions Open 2026-27
                            </div>
                            <h3 style="margin: 0 0 6px 0; font-size: 1.25rem; font-weight: 900; color: #ffffff;">Preparing for Netarhat, Sainik or Navodaya?</h3>
                            <p style="margin: 0; color: #cbd5e1; font-size: 0.9rem; line-height: 1.5;">Join ABSS Imamganj residential batches for weekly OMR evaluation &amp; expert mentorship.</p>
                        </div>
                        <a href="admission.php" class="article-cta-btn">
                            Apply Online Now <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                </article>

                <!-- Related Articles Grid -->
                <?php if (!empty($related)): ?>
                    <div style="margin-top: 38px;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px;">
                            <h2 style="font-size: 1.35rem; font-weight: 900; color: #0f172a; margin: 0;">Recommended Reading</h2>
                            <a href="blog" style="font-size:0.85rem; font-weight:800; color:#2563eb; text-decoration:none;">View All <i class="fas fa-arrow-right"></i></a>
                        </div>
                        <div class="related-articles-grid">
                            <?php foreach (array_slice($related, 0, 3) as $rel): 
                                $r_img = !empty($rel['featured_image']) ? $rel['featured_image'] : 'images/home.jpeg';
                            ?>
                            <a href="blog/<?= urlencode($rel['slug']) ?>" class="related-card">
                                <div class="related-img-wrap">
                                    <img src="<?= htmlspecialchars($r_img) ?>" alt="<?= htmlspecialchars($rel['image_alt'] ?: $rel['title']) ?>" loading="lazy" decoding="async">
                                </div>
                                <div style="padding:16px;">
                                    <span class="related-cat"><?= htmlspecialchars($rel['category']) ?></span>
                                    <h3 class="related-title"><?= htmlspecialchars($rel['title']) ?></h3>
                                    <div style="font-size:0.76rem; color:#64748b; font-weight:700;"><i class="far fa-clock"></i> <?= (int)$rel['reading_time'] ?> min read</div>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </main>

            <!-- RIGHT COLUMN: SIDEBAR (SCROLLABLE TOP WIDGETS + STICKY RELEVANT LINKS) -->
            <aside class="blog-sidebar-col">
                <!-- 1. ADVERTISEMENT / PROMOTIONAL BANNER OPTION -->
                <?php if ($blog_ad_enabled): ?>
                    <div class="sidebar-widget ad-widget">
                        <div class="ad-label">Featured Announcement</div>
                        <?php if (!empty($blog_ad_image) && file_exists(__DIR__ . '/' . $blog_ad_image)): ?>
                            <a href="<?= htmlspecialchars($blog_ad_link) ?>" <?= (strpos($blog_ad_link, 'http') === 0) ? 'target="_blank" rel="noopener"' : '' ?> class="ad-image-link">
                                <img src="<?= htmlspecialchars($blog_ad_image) ?>" alt="<?= htmlspecialchars($blog_ad_title) ?>" loading="lazy" decoding="async">
                            </a>
                        <?php else: ?>
                            <a href="<?= htmlspecialchars($blog_ad_link) ?>" class="default-ad-card">
                                <div class="default-ad-img">
                                    <img src="images/home.jpeg" alt="<?= htmlspecialchars($blog_ad_title) ?>" loading="lazy" decoding="async">
                                    <span class="default-ad-pill">Session 2026-27</span>
                                </div>
                                <div class="default-ad-body">
                                    <h4><?= htmlspecialchars($blog_ad_title) ?></h4>
                                    <p>Residential Coaching for Netarhat, Sainik School, Navodaya &amp; Simultala.</p>
                                    <span class="default-ad-cta">Register Now <i class="fas fa-arrow-right"></i></span>
                                </div>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- 2. RECENT / TRENDING ARTICLES -->
                <?php if (!empty($related)): ?>
                    <div class="sidebar-widget">
                        <h3 class="widget-title"><i class="fas fa-fire" style="color:#ea580c;"></i> More Study Guides</h3>
                        <div class="sidebar-posts-list">
                            <?php foreach ($related as $sp): 
                                $sp_img = !empty($sp['featured_image']) ? $sp['featured_image'] : 'images/home.jpeg';
                            ?>
                                <a href="blog/<?= urlencode($sp['slug']) ?>" class="sidebar-post-item">
                                    <img src="<?= htmlspecialchars($sp_img) ?>" alt="<?= htmlspecialchars($sp['image_alt'] ?: $sp['title']) ?>" loading="lazy" decoding="async">
                                    <div>
                                        <span class="sp-cat"><?= htmlspecialchars($sp['category']) ?></span>
                                        <h4><?= htmlspecialchars(function_exists('mb_strimwidth') ? mb_strimwidth($sp['title'], 0, 62, '...') : (strlen($sp['title']) > 62 ? substr($sp['title'], 0, 59) . '...' : $sp['title'])) ?></h4>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- 3. TOPICS / CATEGORIES -->
                <?php if (!empty($sidebar_cats)): ?>
                    <div class="sidebar-widget">
                        <h3 class="widget-title"><i class="fas fa-folder-open" style="color:#0d9488;"></i> Categories</h3>
                        <div style="display:flex; flex-direction:column; gap:8px;">
                            <?php foreach ($sidebar_cats as $sc): ?>
                                <a href="blog?cat=<?= urlencode($sc['category']) ?>" class="sidebar-cat-row">
                                    <span><?= htmlspecialchars($sc['category']) ?></span>
                                    <span class="sc-count"><?= (int)$sc['cnt'] ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- 4. RELEVANT LINKS WIDGET (STICKY ONLY) -->
                <div class="sidebar-widget relevant-links-sticky">
                    <h3 class="widget-title"><i class="fas fa-link" style="color:#2563eb;"></i> Relevant Links</h3>
                    <ul class="relevant-links-list">
                        <li>
                            <a href="admission.php">
                                <span class="rl-icon" style="background:#eff6ff; color:#2563eb;"><i class="fas fa-user-plus"></i></span>
                                <div>
                                    <strong>Online Admission 2026-27</strong>
                                    <small>Reserve entrance test seat</small>
                                </div>
                                <i class="fas fa-chevron-right rl-arrow"></i>
                            </a>
                        </li>
                        <li>
                            <a href="assets/Prospectus ABSS.pdf" download>
                                <span class="rl-icon" style="background:#fef2f2; color:#dc2626;"><i class="fas fa-file-pdf"></i></span>
                                <div>
                                    <strong>Download Prospectus (PDF)</strong>
                                    <small>Fee structure &amp; syllabus</small>
                                </div>
                                <i class="fas fa-download rl-arrow"></i>
                            </a>
                        </li>
                        <li>
                            <a href="parent/login.php">
                                <span class="rl-icon" style="background:#f0fdf4; color:#16a34a;"><i class="fas fa-user-friends"></i></span>
                                <div>
                                    <strong>Parent &amp; Student Portal</strong>
                                    <small>Results, attendance &amp; fees</small>
                                </div>
                                <i class="fas fa-chevron-right rl-arrow"></i>
                            </a>
                        </li>
                        <li>
                            <a href="gallery.php">
                                <span class="rl-icon" style="background:#f5f3ff; color:#7c3aed;"><i class="fas fa-images"></i></span>
                                <div>
                                    <strong>Campus Photo &amp; Video Gallery</strong>
                                    <small>See hostel &amp; classroom life</small>
                                </div>
                                <i class="fas fa-chevron-right rl-arrow"></i>
                            </a>
                        </li>
                        <li>
                            <a href="contact.php">
                                <span class="rl-icon" style="background:#fffbeb; color:#d97706;"><i class="fas fa-phone-alt"></i></span>
                                <div>
                                    <strong>Admission Helpline</strong>
                                    <small>+91 9523012888 (Mon–Sat)</small>
                                </div>
                                <i class="fas fa-chevron-right rl-arrow"></i>
                            </a>
                        </li>
                    </ul>
                </div>
            </aside>
        </div>
    </div>
</section>

<style>
    body { overflow-x: clip !important; }
    .blog-detail-wrapper {
        background: #f8fafc;
        padding: 32px 0 80px;
    }
    .blog-breadcrumb {
        font-size: 0.84rem;
        font-weight: 700;
        color: #64748b;
        margin-bottom: 24px;
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
    }
    .blog-breadcrumb a {
        color: #2563eb;
        text-decoration: none;
        transition: color 0.15s;
    }
    .blog-breadcrumb a:hover { color: #1d4ed8; }
    .blog-breadcrumb .sep { font-size: 0.7rem; color: #94a3b8; }
    .blog-breadcrumb .current { color: #334155; font-weight: 600; }

    /* 2-Column Editorial Grid */
    .blog-layout-2col {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 340px;
        gap: 32px;
        align-items: stretch;
    }
    .blog-sidebar-col {
        display: flex;
        flex-direction: column;
        gap: 24px;
    }
    .relevant-links-sticky {
        position: sticky;
        top: 90px;
    }

    /* Main Article Card */
    .blog-article-card {
        background: #ffffff;
        border-radius: 26px;
        padding: clamp(22px, 4vw, 44px);
        border: 1px solid #e2e8f0;
        box-shadow: 0 10px 35px rgba(15, 23, 42, 0.04);
    }
    .article-meta-row {
        display: flex;
        align-items: center;
        gap: 14px;
        flex-wrap: wrap;
        margin-bottom: 16px;
    }
    .article-cat-badge {
        background: #eff6ff;
        color: #2563eb;
        padding: 5px 14px;
        border-radius: 50px;
        font-size: 0.78rem;
        font-weight: 800;
        text-transform: uppercase;
        text-decoration: none;
        letter-spacing: 0.04em;
    }
    .meta-item {
        font-size: 0.84rem;
        color: #64748b;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .article-h1 {
        font-size: clamp(1.7rem, 3.1vw, 2.45rem);
        font-weight: 900;
        color: #0f172a;
        line-height: 1.22;
        margin: 0 0 20px 0;
        letter-spacing: -0.02em;
    }
    .article-author-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
        padding-bottom: 22px;
        margin-bottom: 26px;
        border-bottom: 1px solid #f1f5f9;
    }
    .author-avatar {
        width: 42px;
        height: 42px;
        border-radius: 50%;
        background: linear-gradient(135deg, #eff6ff, #dbeafe);
        color: #2563eb;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
    }
    .share-toolbar {
        display: flex;
        gap: 8px;
        align-items: center;
    }
    .share-btn {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        border: none;
        cursor: pointer;
        transition: transform 0.2s ease;
    }
    .share-btn:hover { transform: translateY(-2px); }
    .share-wa { background: #dcfce7; color: #16a34a; }
    .share-fb { background: #dbeafe; color: #2563eb; }
    .share-x { background: #e0f2fe; color: #0284c7; }
    .share-copy { background: #f1f5f9; color: #334155; }

    .article-featured-figure {
        margin: 0 0 28px 0;
        border-radius: 20px;
        overflow: hidden;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
    }
    .article-featured-figure img {
        width: 100%;
        max-height: 440px;
        object-fit: cover;
        display: block;
    }
    .article-featured-figure figcaption {
        padding: 10px 16px;
        font-size: 0.78rem;
        color: #64748b;
        font-weight: 600;
        text-align: center;
        border-top: 1px solid #f1f5f9;
    }

    /* Editorial Typography */
    .blog-article-content {
        color: #1e293b;
        font-size: 1.05rem;
        line-height: 1.75;
    }
    .blog-article-content h2 {
        font-size: 1.42rem;
        font-weight: 900;
        color: #0f172a;
        margin: 26px 0 10px;
        padding-left: 14px;
        border-left: 4px solid #2563eb;
        line-height: 1.3;
    }
    .blog-article-content h3 {
        font-size: 1.16rem;
        font-weight: 800;
        color: #0f172a;
        margin: 20px 0 8px;
    }
    .blog-article-content p { margin: 0 0 14px; }
    .blog-article-content p:empty { display: none; }
    .blog-article-content br + br { display: none; }
    .blog-article-content ul, .blog-article-content ol {
        margin: 0 0 16px;
        padding-left: 24px;
    }
    .blog-article-content li { margin-bottom: 6px; }
    .blog-article-content blockquote {
        margin: 24px 0;
        padding: 18px 24px;
        background: #eff6ff;
        border-left: 4px solid #2563eb;
        border-radius: 0 16px 16px 0;
        color: #1e3a8a;
        font-weight: 600;
        font-style: italic;
    }
    .blog-article-content a { color: #2563eb; font-weight: 700; }
    .blog-article-content img { max-width: 100%; height: auto; border-radius: 14px; }

    .article-tags-box {
        margin-top: 28px;
        padding-top: 20px;
        border-top: 1px solid #f1f5f9;
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
    }
    .article-tag-pill {
        background: #f1f5f9;
        color: #475569;
        padding: 5px 12px;
        border-radius: 50px;
        font-size: 0.78rem;
        font-weight: 700;
        text-decoration: none;
        transition: all 0.15s;
    }
    .article-tag-pill:hover { background: #2563eb; color: #fff; }

    .article-cta-banner {
        margin-top: 34px;
        background: linear-gradient(135deg, #0f172a, #1e40af);
        border-radius: 22px;
        padding: 28px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 18px;
    }
    .article-cta-btn {
        background: linear-gradient(135deg, #f59e0b, #ea580c);
        color: #ffffff;
        padding: 13px 26px;
        border-radius: 50px;
        text-decoration: none;
        font-weight: 900;
        font-size: 0.92rem;
        white-space: nowrap;
        box-shadow: 0 8px 20px rgba(234, 88, 12, 0.35);
        transition: transform 0.2s;
    }
    .article-cta-btn:hover { transform: translateY(-2px); }

    /* Related Articles */
    .related-articles-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 18px;
    }
    .related-card {
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid #e2e8f0;
        overflow: hidden;
        text-decoration: none;
        color: inherit;
        display: flex;
        flex-direction: column;
        transition: transform 0.2s, box-shadow 0.2s;
    }
    .related-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 12px 24px rgba(15,23,42,0.06);
    }
    .related-img-wrap { height: 140px; overflow: hidden; background: #e2e8f0; }
    .related-img-wrap img { width: 100%; height: 100%; object-fit: cover; }
    .related-cat { font-size: 0.72rem; font-weight: 800; color: #2563eb; text-transform: uppercase; }
    .related-title { font-size: 0.98rem; font-weight: 800; color: #0f172a; margin: 6px 0 8px; line-height: 1.35; }

    /* Sidebar Widgets */
    .sidebar-widget {
        background: #ffffff;
        border-radius: 22px;
        padding: 22px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 6px 22px rgba(15, 23, 42, 0.03);
    }
    .widget-title {
        margin: 0 0 16px 0;
        font-size: 1.05rem;
        font-weight: 900;
        color: #0f172a;
        display: flex;
        align-items: center;
        gap: 9px;
        padding-bottom: 12px;
        border-bottom: 1px solid #f1f5f9;
    }

    /* Advertisement Widget */
    .ad-widget {
        padding: 14px;
        background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
    }
    .ad-label {
        font-size: 0.68rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #94a3b8;
        text-align: right;
        margin-bottom: 8px;
    }
    .ad-image-link {
        display: block;
        border-radius: 16px;
        overflow: hidden;
        transition: transform 0.25s ease;
    }
    .ad-image-link:hover { transform: scale(1.015); }
    .ad-image-link img {
        width: 100%;
        height: auto;
        display: block;
        border-radius: 16px;
    }
    .default-ad-card {
        display: block;
        text-decoration: none;
        border-radius: 16px;
        overflow: hidden;
        background: linear-gradient(135deg, #0f172a, #1e1b4b);
        color: #ffffff;
        transition: transform 0.25s ease;
    }
    .default-ad-card:hover { transform: translateY(-3px); }
    .default-ad-img { position: relative; height: 155px; overflow: hidden; }
    .default-ad-img img { width: 100%; height: 100%; object-fit: cover; opacity: 0.85; }
    .default-ad-pill {
        position: absolute;
        top: 12px;
        left: 12px;
        background: #f59e0b;
        color: #ffffff;
        font-size: 0.72rem;
        font-weight: 900;
        padding: 4px 10px;
        border-radius: 50px;
        text-transform: uppercase;
    }
    .default-ad-body { padding: 18px; }
    .default-ad-body h4 { margin: 0 0 6px; font-size: 1.05rem; font-weight: 900; color: #ffffff; }
    .default-ad-body p { margin: 0 0 14px; font-size: 0.84rem; color: #cbd5e1; line-height: 1.5; }
    .default-ad-cta {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #38bdf8;
        color: #0f172a;
        padding: 8px 16px;
        border-radius: 50px;
        font-weight: 900;
        font-size: 0.82rem;
    }

    /* Relevant Links List */
    .relevant-links-list {
        list-style: none;
        padding: 0;
        margin: 0;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .relevant-links-list a {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 10px 12px;
        border-radius: 14px;
        background: #f8fafc;
        border: 1px solid #f1f5f9;
        text-decoration: none;
        transition: all 0.2s ease;
    }
    .relevant-links-list a:hover {
        background: #eff6ff;
        border-color: #bfdbfe;
        transform: translateX(3px);
    }
    .rl-icon {
        width: 38px;
        height: 38px;
        border-radius: 11px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.95rem;
        flex-shrink: 0;
    }
    .relevant-links-list strong {
        display: block;
        color: #0f172a;
        font-size: 0.88rem;
        font-weight: 800;
        line-height: 1.2;
    }
    .relevant-links-list small {
        color: #64748b;
        font-size: 0.76rem;
        font-weight: 600;
    }
    .rl-arrow {
        margin-left: auto;
        font-size: 0.75rem;
        color: #94a3b8;
    }

    /* Sidebar Posts */
    .sidebar-posts-list { display: flex; flex-direction: column; gap: 14px; }
    .sidebar-post-item {
        display: flex;
        gap: 12px;
        align-items: center;
        text-decoration: none;
        transition: opacity 0.2s;
    }
    .sidebar-post-item:hover { opacity: 0.8; }
    .sidebar-post-item img {
        width: 68px;
        height: 54px;
        border-radius: 12px;
        object-fit: cover;
        flex-shrink: 0;
        border: 1px solid #e2e8f0;
    }
    .sp-cat { font-size: 0.7rem; font-weight: 800; color: #2563eb; text-transform: uppercase; display: block; margin-bottom: 2px; }
    .sidebar-post-item h4 { margin: 0; font-size: 0.86rem; font-weight: 800; color: #0f172a; line-height: 1.3; }

    /* Sidebar Categories */
    .sidebar-cat-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 9px 12px;
        border-radius: 10px;
        background: #f8fafc;
        color: #334155;
        font-weight: 700;
        font-size: 0.86rem;
        text-decoration: none;
        transition: all 0.15s;
    }
    .sidebar-cat-row:hover { background: #eff6ff; color: #2563eb; }
    .sc-count {
        background: #e2e8f0;
        color: #0f172a;
        padding: 2px 9px;
        border-radius: 50px;
        font-size: 0.75rem;
        font-weight: 800;
    }

    @media (max-width: 992px) {
        .blog-layout-2col {
            grid-template-columns: 1fr;
        }
        .relevant-links-sticky {
            position: static;
        }
    }
</style>

<script>
// Reading Progress Bar
window.addEventListener('scroll', function() {
    var bar = document.getElementById('readingProgressBar');
    var article = document.querySelector('.blog-article-card');
    if (!bar || !article) return;
    var rect = article.getBoundingClientRect();
    var total = article.offsetHeight - window.innerHeight * 0.5;
    var scrolled = Math.max(0, -rect.top);
    var pct = total > 0 ? Math.min(100, (scrolled / total) * 100) : 0;
    bar.style.width = pct + '%';
});

function copyArticleUrl(url, btn) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(function() {
            var orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check" style="color:#16a34a;"></i>';
            setTimeout(function() { btn.innerHTML = orig; }, 1800);
        });
    }
}
</script>

<?php include 'includes/footer.php'; ?>
