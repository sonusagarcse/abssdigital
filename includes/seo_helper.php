<?php
/**
 * includes/seo_helper.php
 * Centralized SEO, Social Graph (OpenGraph & Twitter Card), and Schema.org JSON-LD Helper
 * Amar Bharat Siksha Sansthan (ABSS)
 */

if (!function_exists('get_base_url')) {
    function get_base_url() {
        if (defined('APP_URL') && !empty(APP_URL)) {
            return rtrim(APP_URL, '/');
        }
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['SERVER_PORT'] ?? 80) == 443) ? "https" : "http";
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $dir = str_replace('\\', '/', dirname($script));
        if ($dir === '/' || $dir === '\\') {
            $dir = '';
        }
        // If subfolder abss exists in script path
        if (strpos($script, '/abss/') !== false && strpos($dir, '/abss') === false) {
            $dir = '/abss';
        }
        return rtrim("$protocol://$host$dir", '/');
    }
}

if (!function_exists('render_seo_tags')) {
    function render_seo_tags($custom = []) {
        require_once __DIR__ . '/../config/db.php';
        $settings = getAllSettings();

        $base_url = get_base_url();
        $school_name = $settings['school_name'] ?? 'Awasiya Bal Shikshan Sansthan';
        $contact_phone = $settings['contact_phone'] ?? ($settings['phone'] ?? '+91 9523012888');
        $contact_email = $settings['contact_email'] ?? ($settings['email'] ?? 'abssimamganj@gmail.com');
        $contact_address = $settings['contact_address'] ?? ($settings['address'] ?? 'Lok Kala Bhavan, Main Road, Imamganj, Gaya, Bihar - 824206');

        // Determine current canonical URL
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['SERVER_PORT'] ?? 80) == 443) ? "https" : "http";
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $request_uri = $_SERVER['REQUEST_URI'] ?? '/';
        $clean_uri = strtok($request_uri, '?');
        if (substr($clean_uri, -9) === 'index.php') {
            $clean_uri = substr($clean_uri, 0, -9);
        }
        $canonical_url = $custom['canonical'] ?? ("$protocol://$host" . $clean_uri);

        // Titles and descriptions
        $default_title = "$school_name | Premier Residential Competitive Education Center • Imamganj, Gaya";
        $title = !empty($custom['title']) ? $custom['title'] : (!empty($GLOBALS['page_title']) ? $GLOBALS['page_title'] : $default_title);

        $default_desc = "Awasiya Bal Shikshan Sansthan (ABSS) in Imamganj, Gaya (Bihar) is a premier residential institute specializing in preparation for Netarhat, Sainik School, Navodaya Vidyalaya, and Simultala residential entrance examinations.";
        $description = !empty($custom['description']) ? $custom['description'] : (!empty($GLOBALS['page_desc']) ? $GLOBALS['page_desc'] : $default_desc);

        $default_keywords = "ABSS Imamganj, Awasiya Bal Shikshan Sansthan, Netarhat entrance exam coaching, Sainik School preparation Gaya, Navodaya Vidyalaya coaching Bihar, Simultala Awasiya Vidyalaya entrance, residential school Imamganj, top boarding school Gaya";
        $keywords = !empty($custom['keywords']) ? $custom['keywords'] : (!empty($GLOBALS['page_keywords']) ? $GLOBALS['page_keywords'] : $default_keywords);

        $og_type = $custom['type'] ?? 'website';
        $og_image = !empty($custom['image']) ? $custom['image'] : ($base_url . '/assets/logo.png');

        // Social profile links
        $social_links = array_values(array_filter([
            $settings['facebook'] ?? null,
            $settings['instagram'] ?? null,
            $settings['twitter'] ?? null,
            $settings['linkedin'] ?? null
        ]));
        if (empty($social_links)) {
            $social_links = [
                'https://facebook.com',
                'https://instagram.com'
            ];
        }

        // Schema.org JSON-LD
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'EducationalOrganization',
            'name' => $school_name,
            'alternateName' => 'ABSS Imamganj',
            'url' => $base_url,
            'logo' => $base_url . '/assets/logo.png',
            'image' => $og_image,
            'description' => $description,
            'foundingDate' => '2011',
            'telephone' => $contact_phone,
            'email' => $contact_email,
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => 'Lok Kala Bhavan, Main Road',
                'addressLocality' => 'Imamganj',
                'addressRegion' => 'Bihar',
                'postalCode' => '824206',
                'addressCountry' => 'IN'
            ],
            'sameAs' => $social_links,
            'hasOfferCatalog' => [
                '@type' => 'OfferCatalog',
                'name' => 'Competitive Entrance Preparation Programs',
                'itemListElement' => [
                    [
                        '@type' => 'Course',
                        'name' => 'Netarhat Vidyalaya Entrance Preparation',
                        'description' => 'Comprehensive residential coaching for Netarhat Vidyalaya entrance examination.'
                    ],
                    [
                        '@type' => 'Course',
                        'name' => 'All India Sainik Schools Entrance Examination (AISSEE)',
                        'description' => 'Rigorous physical and mental training program for Sainik School admissions.'
                    ],
                    [
                        '@type' => 'Course',
                        'name' => 'Jawahar Navodaya Vidyalaya Selection Test (JNVST)',
                        'description' => 'Mental ability, arithmetic, and language training for Navodaya Vidyalaya entrance.'
                    ],
                    [
                        '@type' => 'Course',
                        'name' => 'Simultala Awasiya Vidyalaya Entrance Program',
                        'description' => 'Targeted syllabus mastery and test series for Simultala residential admission.'
                    ]
                ]
            ]
        ];

        ?>
    <!-- Primary SEO Meta Tags -->
    <title><?php echo htmlspecialchars($title); ?></title>
    <meta name="title" content="<?php echo htmlspecialchars($title); ?>">
    <meta name="description" content="<?php echo htmlspecialchars($description); ?>">
    <meta name="keywords" content="<?php echo htmlspecialchars($keywords); ?>">
    <meta name="author" content="<?php echo htmlspecialchars($school_name); ?>">
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    <link rel="canonical" href="<?php echo htmlspecialchars($canonical_url); ?>">

    <!-- Open Graph / Facebook / WhatsApp -->
    <meta property="og:type" content="<?php echo htmlspecialchars($og_type); ?>">
    <meta property="og:url" content="<?php echo htmlspecialchars($canonical_url); ?>">
    <meta property="og:title" content="<?php echo htmlspecialchars($title); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($description); ?>">
    <meta property="og:image" content="<?php echo htmlspecialchars($og_image); ?>">
    <meta property="og:site_name" content="<?php echo htmlspecialchars($school_name); ?>">
    <meta property="og:locale" content="en_IN">
    <?php if ($og_type === 'article'): ?>
        <?php if (!empty($custom['published_time'])): ?>
    <meta property="article:published_time" content="<?php echo htmlspecialchars($custom['published_time']); ?>">
        <?php endif; ?>
        <?php if (!empty($custom['modified_time'])): ?>
    <meta property="article:modified_time" content="<?php echo htmlspecialchars($custom['modified_time']); ?>">
        <?php endif; ?>
        <?php if (!empty($custom['section'])): ?>
    <meta property="article:section" content="<?php echo htmlspecialchars($custom['section']); ?>">
        <?php endif; ?>
    <?php endif; ?>

    <!-- Twitter Cards -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:url" content="<?php echo htmlspecialchars($canonical_url); ?>">
    <meta name="twitter:title" content="<?php echo htmlspecialchars($title); ?>">
    <meta name="twitter:description" content="<?php echo htmlspecialchars($description); ?>">
    <meta name="twitter:image" content="<?php echo htmlspecialchars($og_image); ?>">

    <!-- Schema.org JSON-LD Structured Data -->
    <script type="application/ld+json">
    <?php echo json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); ?>
    </script>
    <?php if (!empty($custom['article_schema']) && is_array($custom['article_schema'])): ?>
    <script type="application/ld+json">
    <?php echo json_encode($custom['article_schema'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); ?>
    </script>
    <?php endif; ?>
        <?php
    }
}
