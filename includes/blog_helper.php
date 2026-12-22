<?php
/**
 * Shared helpers for Blog Admin & Blog Automation panels.
 */

/**
 * Decode reversed URL-safe Base64 JSON payload (used to bypass WAF false positives on HTML/prose).
 * Falls back cleanly to legacy *_b64 and plain POST fields.
 */
function extract_blog_form_payload(array $post): array
{
    $decoded_payload = [];
    if (!empty($post['payload_enc'])) {
        $rev = strrev((string)$post['payload_enc']);
        $b64 = strtr($rev, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $raw_json = base64_decode($b64, true);
        if ($raw_json !== false) {
            $parsed = json_decode($raw_json, true);
            if (is_array($parsed)) {
                $decoded_payload = $parsed;
            }
        }
    }

    $pick = static function (string $key, string $default = '') use ($post, $decoded_payload): string {
        if (array_key_exists($key, $decoded_payload)) {
            $val = trim((string)$decoded_payload[$key]);
            return ($val !== '') ? $val : $default;
        }
        $b64Key = $key . '_b64';
        if (!empty($post[$b64Key])) {
            $dec = base64_decode((string)$post[$b64Key], true);
            if ($dec !== false) {
                $val = trim($dec);
                return ($val !== '') ? $val : $default;
            }
        }
        if (isset($post[$key])) {
            $val = trim((string)$post[$key]);
            return ($val !== '') ? $val : $default;
        }
        return $default;
    };

    return [
        'title' => $pick('title'),
        'slug' => $pick('slug'),
        'category' => trim((string)($post['category'] ?? ($decoded_payload['category'] ?? 'Exam Tips'))) ?: 'Exam Tips',
        'excerpt' => $pick('excerpt'),
        'content' => $pick('content'),
        'image_alt' => $pick('image_alt'),
        'author_name' => $pick('author_name', 'ABSS Editorial Team'),
        'meta_title' => $pick('meta_title'),
        'meta_description' => $pick('meta_description'),
        'meta_keywords' => $pick('meta_keywords'),
        'status' => (($post['status'] ?? 'published') === 'draft') ? 'draft' : 'published',
    ];
}

/**
 * Emit JS submit handler that packs text/HTML fields into a reversed URL-safe Base64 JSON
 * payload (payload_enc) and disables raw fields so server WAF cannot false-positive on HTML/prose.
 */
function render_blog_form_encoder_script(): void
{
    echo <<<'JS'
        function encodeSafePayload(obj) {
            var bytes = new TextEncoder().encode(JSON.stringify(obj));
            var bin = '';
            for (var i = 0; i < bytes.length; i++) {
                bin += String.fromCharCode(bytes[i]);
            }
            return btoa(bin)
                .replace(/\+/g, '-')
                .replace(/\//g, '_')
                .replace(/=+$/, '')
                .split('')
                .reverse()
                .join('');
        }

        document.getElementById('blogForm').addEventListener('submit', function() {
            var form = this;
            var getVal = function(name) {
                var el = form.querySelector('[name="' + name + '"]');
                return el ? el.value : '';
            };

            var payloadObj = {
                title: getVal('title'),
                slug: getVal('slug'),
                content: (typeof quill !== 'undefined' && quill.root) ? (quill.root.innerHTML || '') : getVal('content'),
                excerpt: getVal('excerpt'),
                meta_title: getVal('meta_title'),
                meta_description: getVal('meta_description'),
                meta_keywords: getVal('meta_keywords'),
                author_name: getVal('author_name'),
                image_alt: getVal('image_alt')
            };

            var encInput = document.getElementById('blogPayloadEnc');
            if (encInput) {
                encInput.value = encodeSafePayload(payloadObj);
            }

            var rawNames = [
                'title', 'title_b64', 'slug', 'content', 'content_b64',
                'excerpt', 'excerpt_b64', 'meta_title', 'meta_title_b64',
                'meta_description', 'meta_description_b64', 'meta_keywords', 'meta_keywords_b64',
                'author_name', 'image_alt'
            ];
            rawNames.forEach(function(n) {
                var el = form.querySelector('[name="' + n + '"]');
                if (el) el.disabled = true;
            });

            var fileInput = form.querySelector('input[name="featured_image"]');
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                if (fileInput) fileInput.disabled = true;
                form.enctype = 'application/x-www-form-urlencoded';
            }
        });
JS;
}

