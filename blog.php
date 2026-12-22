<?php
// blog.php - Public SEO-Friendly Blog & Study Guides Listing
require_once 'includes/security.php';
require_once 'config/db.php';
require_once 'includes/seo_helper.php';

$conn = getDB();
$settings = getAllSettings();

$selected_cat = trim($_GET['cat'] ?? 'all');
$search_q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 9;
$offset = ($page - 1) * $per_page;

// Fetch available categories from published posts
$categories = [];
$cat_res = $conn->query("SELECT DISTINCT category FROM blogs WHERE status = 'published' ORDER BY category ASC");
if ($cat_res) {
    while ($c = $cat_res->fetch_assoc()) {
        if (!empty($c['category'])) {
            $categories[] = $c['category'];
        }
    }
}

// Build filtered query
$where = "status = 'published'";
$types = "";
$params = [];

if ($selected_cat !== 'all' && !empty($selected_cat)) {
    $where .= " AND category = ?";
    $types .= "s";
    $params[] = $selected_cat;
}
if (!empty($search_q)) {
    $where .= " AND (title LIKE ? OR excerpt LIKE ? OR meta_keywords LIKE ?)";
    $like = "%$search_q%";
    $types .= "sss";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

// Count total matching posts
$count_sql = "SELECT COUNT(*) AS cnt FROM blogs WHERE $where";
$c_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $c_stmt->bind_param($types, ...$params);
}
$c_stmt->execute();
$total_posts = (int)($c_stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
$c_stmt->close();

$total_pages = max(1, (int)ceil($total_posts / $per_page));
if ($page > $total_pages) {
    $page = $total_pages;
    $offset = ($page - 1) * $per_page;
}

// Fetch paginated posts
$posts = [];
$list_sql = "SELECT id, title, slug, category, excerpt, featured_image, image_alt, author_name, reading_time, views, published_at, created_at FROM blogs WHERE $where ORDER BY COALESCE(published_at, created_at) DESC LIMIT ? OFFSET ?";
$l_stmt = $conn->prepare($list_sql);
$l_types = $types . "ii";
$l_params = array_merge($params, [$per_page, $offset]);
$l_stmt->bind_param($l_types, ...$l_params);
$l_stmt->execute();
$res = $l_stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $posts[] = $row;
}
$l_stmt->close();

$base_url = get_base_url();
$page_title = ($selected_cat !== 'all' ? htmlspecialchars($selected_cat) . " Articles | " : "") . "Blog & Entrance Exam Guides | Awasiya Bal Shikshan Sansthan (ABSS)";
$page_desc = "Read expert study tips, syllabus guides, and preparation strategies for Netarhat, Sainik School, Navodaya Vidyalaya, and Simultala entrance exams from ABSS Imamganj.";
$page_keywords = "ABSS blog, Netarhat exam preparation guide, Sainik School study tips, Navodaya syllabus, Simultala entrance guide, Imamganj education blog";
$page_seo_config = [
    'canonical' => $base_url . '/blog' . ($selected_cat !== 'all' ? '?cat=' . urlencode($selected_cat) : '')
];

include 'includes/header.php';
?>

<!-- Blog Hero Section -->
<section style="background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 50%, #1e40af 100%); padding: 70px 0 55px; color: #ffffff; position: relative; overflow: hidden;">
    <div style="position: absolute; top: -100px; right: -100px; width: 380px; height: 380px; background: rgba(56, 189, 248, 0.15); filter: blur(90px); border-radius: 50%; pointer-events: none;"></div>
    <div class="container" style="position: relative; z-index: 2; text-align: center; max-width: 820px;">
        <span style="display: inline-flex; align-items: center; gap: 8px; background: rgba(56, 189, 248, 0.15); border: 1px solid rgba(56, 189, 248, 0.35); color: #38bdf8; padding: 6px 18px; border-radius: 50px; font-size: 0.82rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 16px;">
            <i class="fas fa-book-open"></i> ABSS Knowledge Hub &amp; Blog
        </span>
        <h1 style="font-size: clamp(2rem, 3.6vw, 3rem); font-weight: 900; margin: 0 0 14px 0; line-height: 1.15;">
            Entrance Guides &amp; <span style="background: linear-gradient(135deg, #38bdf8, #818cf8); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Study Insights</span>
        </h1>
        <p style="color: #cbd5e1; font-size: 1.02rem; margin: 0 auto 26px; font-weight: 500; line-height: 1.6;">
            Expert strategies, exam notifications, and residential preparation guides for Netarhat, Sainik School, Navodaya &amp; Simultala.
        </p>

        <!-- Search Form -->
        <form action="blog" method="GET" style="max-width: 520px; margin: 0 auto; display: flex; gap: 8px; background: rgba(255,255,255,0.1); padding: 6px; border-radius: 50px; border: 1px solid rgba(255,255,255,0.2); backdrop-filter: blur(10px);">
            <?php if ($selected_cat !== 'all'): ?>
                <input type="hidden" name="cat" value="<?= htmlspecialchars($selected_cat) ?>">
            <?php endif; ?>
            <input type="text" name="q" value="<?= htmlspecialchars($search_q) ?>" placeholder="Search exam guides, tips, topics..." style="flex:1; border:none; background:transparent; color:#fff; padding: 10px 18px; outline:none; font-size:0.92rem; font-family:inherit;">
            <button type="submit" style="background: linear-gradient(135deg, #38bdf8, #2563eb); color:#fff; border:none; padding: 10px 22px; border-radius: 50px; font-weight: 800; cursor: pointer; font-size: 0.88rem;">
                <i class="fas fa-search"></i> Search
            </button>
        </form>
    </div>
</section>

<!-- Main Blog Grid -->
<section style="padding: 55px 0 80px; background: #f8fafc;">
    <div class="container">
        <!-- Category Filter Pills -->
        <div style="display: flex; gap: 10px; flex-wrap: wrap; justify-content: center; margin-bottom: 40px;">
            <a href="blog" class="blog-cat-pill <?= $selected_cat === 'all' ? 'active' : '' ?>">All Articles</a>
            <?php foreach ($categories as $cat): ?>
                <a href="blog?cat=<?= urlencode($cat) ?>" class="blog-cat-pill <?= $selected_cat === $cat ? 'active' : '' ?>">
                    <?= htmlspecialchars($cat) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($posts)): ?>
            <div class="blog-public-grid">
                <?php foreach ($posts as $post): 
                    $pub_date = $post['published_at'] ?: $post['created_at'];
                    $img_url = !empty($post['featured_image']) ? $post['featured_image'] : 'images/home.jpeg';
                ?>
                <article class="blog-public-card">
                    <a href="blog/<?= urlencode($post['slug']) ?>" class="blog-card-img-wrap">
                        <img src="<?= htmlspecialchars($img_url) ?>" alt="<?= htmlspecialchars($post['image_alt'] ?: $post['title']) ?>" loading="lazy" decoding="async">
                        <span class="blog-card-cat"><?= htmlspecialchars($post['category']) ?></span>
                    </a>
                    <div class="blog-card-body">
                        <div class="blog-card-meta">
                            <span><i class="far fa-calendar-alt"></i> <?= date('d M Y', strtotime($pub_date)) ?></span>
                            <span><i class="far fa-clock"></i> <?= (int)$post['reading_time'] ?> min read</span>
                        </div>
                        <h2 class="blog-card-title">
                            <a href="blog/<?= urlencode($post['slug']) ?>"><?= htmlspecialchars($post['title']) ?></a>
                        </h2>
                        <p class="blog-card-excerpt"><?= htmlspecialchars($post['excerpt']) ?></p>
                        <div class="blog-card-footer">
                            <span style="font-size:0.8rem; color:#64748b; font-weight:700;"><i class="fas fa-user-edit" style="color:#2563eb;"></i> <?= htmlspecialchars($post['author_name']) ?></span>
                            <a href="blog/<?= urlencode($post['slug']) ?>" class="blog-read-more">Read More <i class="fas fa-arrow-right"></i></a>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>

            <?php if ($total_pages > 1): ?>
                <div style="display:flex; justify-content:center; align-items:center; gap:8px; margin-top:45px; flex-wrap:wrap;">
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="blog?cat=<?= urlencode($selected_cat) ?>&q=<?= urlencode($search_q) ?>&page=<?= $i ?>" style="display:inline-flex; width:42px; height:42px; border-radius:12px; align-items:center; justify-content:center; text-decoration:none; font-weight:800; font-size:0.9rem; <?= ($i === $page) ? 'background:#2563eb; color:#fff; box-shadow:0 4px 12px rgba(37,99,235,0.3);' : 'background:#ffffff; color:#334155; border:1px solid #cbd5e1;' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div style="background:#fff; border-radius:24px; padding:60px 24px; text-align:center; border:1px solid #e2e8f0; max-width:600px; margin:0 auto;">
                <i class="fas fa-newspaper" style="font-size:3rem; color:#cbd5e1; margin-bottom:14px;"></i>
                <h3 style="margin:0 0 8px 0; color:#0f172a; font-weight:800;">No Articles Found</h3>
                <p style="margin:0 0 20px 0; color:#64748b;">We couldn't find any published articles matching your selection.</p>
                <a href="blog" style="display:inline-block; background:#2563eb; color:#fff; padding:10px 22px; border-radius:50px; text-decoration:none; font-weight:800;">View All Articles</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<style>
    .blog-cat-pill {
        padding: 8px 18px;
        border-radius: 50px;
        background: #ffffff;
        color: #475569;
        border: 1px solid #e2e8f0;
        font-weight: 700;
        font-size: 0.85rem;
        text-decoration: none;
        transition: all 0.2s ease;
    }
    .blog-cat-pill:hover, .blog-cat-pill.active {
        background: #2563eb;
        color: #ffffff;
        border-color: #2563eb;
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25);
    }
    .blog-public-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 28px;
    }
    .blog-public-card {
        background: #ffffff;
        border-radius: 22px;
        border: 1px solid #e2e8f0;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        transition: transform 0.25s ease, box-shadow 0.25s ease;
        box-shadow: 0 4px 20px rgba(15, 23, 42, 0.03);
    }
    .blog-public-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 16px 35px rgba(15, 23, 42, 0.08);
    }
    .blog-card-img-wrap {
        display: block;
        position: relative;
        height: 210px;
        overflow: hidden;
        background: #e2e8f0;
    }
    .blog-card-img-wrap img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.4s ease;
    }
    .blog-public-card:hover .blog-card-img-wrap img {
        transform: scale(1.05);
    }
    .blog-card-cat {
        position: absolute;
        top: 14px;
        left: 14px;
        background: rgba(15, 23, 42, 0.82);
        backdrop-filter: blur(6px);
        color: #38bdf8;
        font-size: 0.74rem;
        font-weight: 800;
        padding: 5px 12px;
        border-radius: 50px;
        text-transform: uppercase;
    }
    .blog-card-body {
        padding: 22px;
        display: flex;
        flex-direction: column;
        flex: 1;
    }
    .blog-card-meta {
        display: flex;
        gap: 14px;
        font-size: 0.78rem;
        color: #64748b;
        font-weight: 700;
        margin-bottom: 10px;
    }
    .blog-card-title {
        margin: 0 0 10px 0;
        font-size: 1.18rem;
        line-height: 1.35;
        font-weight: 800;
    }
    .blog-card-title a {
        color: #0f172a;
        text-decoration: none;
        transition: color 0.2s;
    }
    .blog-card-title a:hover {
        color: #2563eb;
    }
    .blog-card-excerpt {
        margin: 0 0 18px 0;
        color: #475569;
        font-size: 0.9rem;
        line-height: 1.6;
        flex: 1;
    }
    .blog-card-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-top: 14px;
        border-top: 1px solid #f1f5f9;
    }
    .blog-read-more {
        color: #2563eb;
        font-weight: 800;
        font-size: 0.85rem;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    @media (max-width: 480px) {
        .blog-public-grid { grid-template-columns: 1fr; }
    }
</style>

<?php include 'includes/footer.php'; ?>
