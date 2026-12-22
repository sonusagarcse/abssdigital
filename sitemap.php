<?php
/**
 * sitemap.php - Dynamic XML Sitemap Generator
 * Amar Bharat Siksha Sansthan (ABSS)
 */
require_once __DIR__ . '/includes/seo_helper.php';
require_once __DIR__ . '/config/db.php';

header("Content-Type: application/xml; charset=utf-8");
header("X-Robots-Tag: noindex, follow");

$base_url = get_base_url();

$pages = [
    [
        'loc' => $base_url . '/',
        'file' => __DIR__ . '/index.php',
        'changefreq' => 'weekly',
        'priority' => '1.0'
    ],
    [
        'loc' => $base_url . '/admission.php',
        'file' => __DIR__ . '/admission.php',
        'changefreq' => 'daily',
        'priority' => '0.95'
    ],
    [
        'loc' => $base_url . '/gallery.php',
        'file' => __DIR__ . '/gallery.php',
        'changefreq' => 'weekly',
        'priority' => '0.85'
    ],
    [
        'loc' => $base_url . '/pyq',
        'file' => __DIR__ . '/pyq/index.php',
        'changefreq' => 'weekly',
        'priority' => '0.90'
    ],
    [
        'loc' => $base_url . '/blog',
        'file' => __DIR__ . '/blog.php',
        'changefreq' => 'daily',
        'priority' => '0.90'
    ],
    [
        'loc' => $base_url . '/contact.php',
        'file' => __DIR__ . '/contact.php',
        'changefreq' => 'monthly',
        'priority' => '0.80'
    ],
    [
        'loc' => $base_url . '/app/index.php',
        'file' => __DIR__ . '/app/index.php',
        'changefreq' => 'monthly',
        'priority' => '0.75'
    ]
];

// Dynamically append published blog posts
$blog_urls = [];
try {
    $conn = getDB();
    $res = $conn->query("SELECT slug, updated_at, published_at FROM blogs WHERE status = 'published' ORDER BY COALESCE(published_at, created_at) DESC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $dt = $row['updated_at'] ?: ($row['published_at'] ?: 'now');
            $blog_urls[] = [
                'loc' => $base_url . '/blog/' . urlencode($row['slug']),
                'lastmod' => date('Y-m-d', strtotime($dt)),
                'changefreq' => 'weekly',
                'priority' => '0.80'
            ];
        }
    }
} catch (Throwable $e) {
    // Graceful fallback if blogs table is not yet initialized
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9
        http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd">
<?php foreach ($pages as $p): 
    $lastmod = (file_exists($p['file'])) ? date('Y-m-d', filemtime($p['file'])) : date('Y-m-d');
?>
    <url>
        <loc><?php echo htmlspecialchars($p['loc']); ?></loc>
        <lastmod><?php echo $lastmod; ?></lastmod>
        <changefreq><?php echo $p['changefreq']; ?></changefreq>
        <priority><?php echo $p['priority']; ?></priority>
    </url>
<?php endforeach; ?>
<?php foreach ($blog_urls as $b): ?>
    <url>
        <loc><?php echo htmlspecialchars($b['loc']); ?></loc>
        <lastmod><?php echo $b['lastmod']; ?></lastmod>
        <changefreq><?php echo $b['changefreq']; ?></changefreq>
        <priority><?php echo $b['priority']; ?></priority>
    </url>
<?php endforeach; ?>
</urlset>
