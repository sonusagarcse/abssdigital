<?php
// superadmin/website_settings.php — Global Portal, Contact, Modes, Extra Charges & Plan Features (Super Admin Only)
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/tenant_helper.php';

$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_website_settings'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_msg = "Security token expired. Please refresh and try again.";
    } else {
        // 1. Save Contact & Enquiry Settings globally
        $allowed_keys = [
            'contact_phone',
            'contact_whatsapp',
            'contact_map_iframe',
            'contact_map_link',
            'contact_map_query',
            'contact_address',
            'contact_hours_weekday',
            'contact_hours_sunday',
        ];
        if (!empty($_POST['settings']) && is_array($_POST['settings'])) {
            foreach ($allowed_keys as $k) {
                if (array_key_exists($k, $_POST['settings'])) {
                    savePlatformSetting($k, trim((string)$_POST['settings'][$k]), $conn);
                }
            }
        }

        // 2. Save Dynamic Tuition / Scholar Modes & Rates
        if (isset($_POST['mode_names']) && isset($_POST['mode_amounts'])) {
            $modes = [];
            for ($i = 0; $i < count($_POST['mode_names']); $i++) {
                $name = trim((string)$_POST['mode_names'][$i]);
                $amt = (float)($_POST['mode_amounts'][$i] ?? 0);
                if ($name !== '' && $amt >= 0) {
                    $modes[$name] = $amt;
                    if ($name === 'Day Scholar') savePlatformSetting('fee_day_scholar', $amt, $conn);
                    if ($name === 'Hostler') savePlatformSetting('fee_hostler', $amt, $conn);
                    if ($name === 'Tuition') savePlatformSetting('fee_tuition', $amt, $conn);
                }
            }
            savePlatformSetting('tuition_modes', json_encode($modes), $conn);
        }

        // 3. Save Initial Extra Charges
        if (isset($_POST['extra_fee_names']) && isset($_POST['extra_fee_amounts'])) {
            $extra_fees = [];
            for ($i = 0; $i < count($_POST['extra_fee_names']); $i++) {
                $name = trim((string)$_POST['extra_fee_names'][$i]);
                $amt = (float)($_POST['extra_fee_amounts'][$i] ?? 0);
                if ($name !== '' && $amt >= 0) {
                    $extra_fees[$name] = $amt;
                }
            }
            savePlatformSetting('extra_fees', json_encode($extra_fees), $conn);
        }

        // 4. Save Plan Features & Facilities Matrix
        if (isset($_POST['feature_names'])) {
            $features = [];
            foreach ($_POST['feature_names'] as $index => $feat_name) {
                $feat_name = trim((string)$feat_name);
                if ($feat_name !== '') {
                    $f_modes = isset($_POST['feature_modes'][$index]) ? (array)$_POST['feature_modes'][$index] : [];
                    $features[] = [
                        'feature' => $feat_name,
                        'modes' => array_values($f_modes),
                    ];
                }
            }
            savePlatformSetting('plan_features', json_encode($features), $conn);
        }

        // 5. Handle Director Photo Upload
        if (!empty($_FILES['director_image']['name'])) {
            $ext = strtolower(pathinfo($_FILES['director_image']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'webp'];
            if (in_array($ext, $allowed, true) && $_FILES['director_image']['size'] < 5 * 1024 * 1024) {
                $upload_dir = __DIR__ . '/../uploads/site/';
                if (!is_dir($upload_dir)) {
                    @mkdir($upload_dir, 0755, true);
                }
                $filename = 'director_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['director_image']['tmp_name'], $upload_dir . $filename)) {
                    savePlatformSetting('director_image_path', 'uploads/site/' . $filename, $conn);
                } else {
                    $error_msg = "Failed to upload director image.";
                }
            } else {
                $error_msg = "Invalid image type or file too large (Max 5MB).";
            }
        }

        if ($error_msg === '') {
            $success_msg = "Common website, contact, rates, and features settings saved for all branches!";
        }
    }
}

$settings = getPlatformSettings($conn);

$tuition_modes = !empty($settings['tuition_modes'])
    ? (json_decode($settings['tuition_modes'], true) ?: [])
    : ['Day Scholar' => 3000, 'Hostler' => 5000, 'Tuition' => 1500];

$extra_fees = isset($settings['extra_fees'])
    ? (json_decode($settings['extra_fees'], true) ?: [])
    : [
        'Registration Fee' => $settings['registration_fee'] ?? '100',
        'Admission Fee' => $settings['admission_fee'] ?? '2000',
        'Annual Development' => $settings['development_fee'] ?? '1000',
    ];

$plan_features = [];
if (isset($settings['plan_features'])) {
    $loaded_features = json_decode($settings['plan_features'], true) ?: [];
    foreach ($loaded_features as $feat) {
        if (isset($feat['modes'])) {
            $plan_features[] = $feat;
        } else {
            $f_modes = [];
            if (!empty($feat['res'])) { $f_modes[] = 'Hostler'; $f_modes[] = 'Residential Scholar'; }
            if (!empty($feat['day'])) { $f_modes[] = 'Day Scholar'; }
            $plan_features[] = ['feature' => $feat['feature'] ?? '', 'modes' => $f_modes];
        }
    }
} else {
    $plan_features = [
        ['feature' => '24/7 Secure Residential Hostel Stay', 'modes' => ['Hostler', 'Residential Scholar']],
        ['feature' => 'Hygienic Organic Meals & RO Drinking Water', 'modes' => ['Hostler', 'Residential Scholar']],
        ['feature' => 'Full-Day Intensive Classroom Coaching', 'modes' => ['Hostler', 'Day Scholar', 'Residential Scholar']],
        ['feature' => 'Specialized Mental Ability & Reasoning Drills', 'modes' => ['Hostler', 'Day Scholar', 'Residential Scholar']],
        ['feature' => 'Weekly OMR Test Series & National Ranks', 'modes' => ['Hostler', 'Day Scholar', 'Residential Scholar']],
        ['feature' => '24/7 Warden & Medical Supervision', 'modes' => ['Hostler', 'Residential Scholar']],
        ['feature' => 'Core Subject Foundation & Tuition Classes', 'modes' => ['Hostler', 'Day Scholar', 'Tuition', 'Residential Scholar']],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Website &amp; Portal Settings | Super Admin Console</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .ws-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; align-items: start; }
        .fg { margin-bottom: 14px; }
        .mode-row { display: grid; grid-template-columns: 2fr 1fr auto; gap: 10px; margin-bottom: 10px; align-items: center; }
        .feature-row { display: grid; grid-template-columns: 1.8fr auto auto; gap: 12px; margin-bottom: 10px; align-items: center; background: #f8fafc; padding: 12px; border-radius: 12px; border: 1px solid #e2e8f0; }
        .feature-checkbox { display: flex; flex-direction: column; align-items: center; font-size: 0.72rem; font-weight: 700; color: #475569; gap: 3px; }
        .feature-checkbox input { width: 16px; height: 16px; accent-color: #6366f1; cursor: pointer; }
        .btn-rm { background: #fee2e2; color: #dc2626; border: none; padding: 9px 12px; border-radius: 10px; cursor: pointer; }
        .btn-rm:hover { background: #dc2626; color: #fff; }
        @media (max-width: 1024px) { .ws-grid-2 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="sa-layout">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <main class="sa-main">
            <div class="sa-topbar">
                <div class="sa-topbar-left">
                    <button type="button" class="sa-menu-btn" onclick="toggleSaSidebar()"><i class="fas fa-bars"></i></button>
                    <div class="sa-page-heading">
                        <h1>Website &amp; Portal Settings</h1>
                        <p>Common contact details, director photo, scholar modes, extra charges &amp; plan features shared across all branches</p>
                    </div>
                </div>
                <div class="sa-topbar-right">
                    <a href="../contact.php" target="_blank" class="sa-btn-ghost" style="text-decoration:none;">
                        <i class="fas fa-external-link-alt"></i> Preview Contact
                    </a>
                </div>
            </div>

            <?php if ($success_msg): ?>
                <div class="sa-alert sa-alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="sa-alert sa-alert-error"><i class="fas fa-circle-exclamation"></i> <?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">

                <div class="ws-grid-2">
                    <!-- COLUMN 1: CONTACT PAGE & DIRECTOR PHOTO -->
                    <div>
                        <div class="sa-card" style="border-left: 4px solid #2563eb;">
                            <div class="sa-card-header">
                                <h2 class="sa-card-title"><i class="fas fa-headset" style="color:#2563eb;"></i> Contact Page &amp; Enquiry Settings</h2>
                                <a href="inquiries" class="sa-btn-ghost" style="font-size:0.76rem; padding:6px 12px; text-decoration:none;">
                                    <i class="fas fa-inbox"></i> View Enquiries
                                </a>
                            </div>

                            <div class="sa-grid-2">
                                <div class="fg">
                                    <label class="sa-label"><i class="fas fa-phone-alt" style="color:#2563eb;"></i> Helpline Phone Number</label>
                                    <input class="sa-input" type="text" name="settings[contact_phone]" value="<?php echo htmlspecialchars($settings['contact_phone'] ?? '+91 9523012888'); ?>">
                                </div>
                                <div class="fg">
                                    <label class="sa-label"><i class="fab fa-whatsapp" style="color:#16a34a;"></i> WhatsApp Support Number</label>
                                    <input class="sa-input" type="text" name="settings[contact_whatsapp]" value="<?php echo htmlspecialchars($settings['contact_whatsapp'] ?? '919523012888'); ?>">
                                </div>
                            </div>

                            <div class="fg">
                                <label class="sa-label"><i class="fas fa-map-marked-alt" style="color:#ea580c;"></i> Google Map Embed Code (iFrame / Embed URL)</label>
                                <textarea class="sa-input" name="settings[contact_map_iframe]" id="contact_map_iframe" rows="3" style="font-family:monospace; font-size:0.82rem;" oninput="updateMapPreview()"><?php echo htmlspecialchars($settings['contact_map_iframe'] ?? ''); ?></textarea>
                            </div>

                            <div class="sa-grid-2">
                                <div class="fg">
                                    <label class="sa-label">Direct Google Maps Link</label>
                                    <input class="sa-input" type="text" name="settings[contact_map_link]" value="<?php echo htmlspecialchars($settings['contact_map_link'] ?? 'https://maps.google.com/?q=Lok+Kala+Bhavan+Imamganj+Gaya+Bihar'); ?>">
                                </div>
                                <div class="fg">
                                    <label class="sa-label">Fallback Search Query</label>
                                    <input class="sa-input" type="text" name="settings[contact_map_query]" value="<?php echo htmlspecialchars($settings['contact_map_query'] ?? 'Imamganj, Gaya, Bihar 824206'); ?>">
                                </div>
                            </div>

                            <div class="fg">
                                <label class="sa-label">Live Map Preview</label>
                                <div id="mapPreviewContainer" style="height:180px; border-radius:12px; overflow:hidden; border:1px solid #cbd5e1; background:#f8fafc;">
                                    <?php
                                        $saved_map = trim($settings['contact_map_iframe'] ?? '');
                                        if ($saved_map !== '') {
                                            if (strpos($saved_map, '<iframe') !== false) {
                                                echo preg_replace('/width="[^"]*"/', 'width="100%"', preg_replace('/height="[^"]*"/', 'height="100%"', $saved_map));
                                            } else {
                                                echo '<iframe src="' . htmlspecialchars($saved_map) . '" width="100%" height="100%" style="border:0;" loading="lazy"></iframe>';
                                            }
                                        } else {
                                            echo '<iframe src="https://maps.google.com/maps?q=' . urlencode($settings['contact_map_query'] ?? 'Imamganj, Gaya, Bihar 824206') . '&t=&z=14&ie=UTF8&iwloc=&output=embed" width="100%" height="100%" style="border:0;" loading="lazy"></iframe>';
                                        }
                                    ?>
                                </div>
                            </div>

                            <div class="fg">
                                <label class="sa-label">Campus Physical Address</label>
                                <input class="sa-input" type="text" name="settings[contact_address]" value="<?php echo htmlspecialchars($settings['contact_address'] ?? 'Lok Kala Bhavan, Main Road, Imamganj, Gaya, Bihar - 824206'); ?>">
                            </div>

                            <div class="sa-grid-2">
                                <div class="fg" style="margin-bottom:0;">
                                    <label class="sa-label">Weekday Visiting Hours</label>
                                    <input class="sa-input" type="text" name="settings[contact_hours_weekday]" value="<?php echo htmlspecialchars($settings['contact_hours_weekday'] ?? 'Mon - Sat: 8:00 AM - 7:00 PM'); ?>">
                                </div>
                                <div class="fg" style="margin-bottom:0;">
                                    <label class="sa-label">Sunday Visiting Hours</label>
                                    <input class="sa-input" type="text" name="settings[contact_hours_sunday]" value="<?php echo htmlspecialchars($settings['contact_hours_sunday'] ?? 'Sunday: 9:00 AM - 1:00 PM'); ?>">
                                </div>
                            </div>
                        </div>

                        <!-- Director Photo Upload -->
                        <div class="sa-card" style="border-left: 4px solid #059669;">
                            <div class="sa-card-header">
                                <h2 class="sa-card-title"><i class="fas fa-image" style="color:#059669;"></i> Director Photo Upload</h2>
                            </div>
                            <label class="sa-label">Secretary / Director Image</label>
                            <?php if (!empty($settings['director_image_path'])): ?>
                                <div style="margin-bottom:12px;">
                                    <img src="../<?php echo htmlspecialchars($settings['director_image_path']); ?>" alt="Director Image" style="height:100px; border-radius:12px; box-shadow:0 4px 12px rgba(0,0,0,0.1);">
                                </div>
                            <?php endif; ?>
                            <input class="sa-input" type="file" name="director_image" accept="image/*">
                            <small style="color:#64748b; display:block; margin-top:6px;">Displayed on the common public homepage across the platform (Max 5MB).</small>
                        </div>
                    </div>

                    <!-- COLUMN 2: SCHOLAR MODES, EXTRA FEES & PLAN FEATURES MATRIX -->
                    <div>
                        <div class="sa-card">
                            <div class="sa-card-header">
                                <h2 class="sa-card-title"><i class="fas fa-money-bill-wave" style="color:#2563eb;"></i> Scholar Modes &amp; Rates</h2>
                                <button type="button" class="sa-btn-ghost" style="font-size:0.78rem; padding:6px 12px;" onclick="addModeRow()"><i class="fas fa-plus"></i> Add Mode</button>
                            </div>
                            <div id="modes-container">
                                <?php foreach ($tuition_modes as $name => $amount): ?>
                                    <div class="mode-row">
                                        <input class="sa-input" type="text" name="mode_names[]" value="<?php echo htmlspecialchars($name); ?>" placeholder="Mode Name" required>
                                        <input class="sa-input" type="number" name="mode_amounts[]" value="<?php echo htmlspecialchars($amount); ?>" placeholder="Fee (₹)" step="0.01" required>
                                        <button type="button" class="btn-rm" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="sa-card">
                            <div class="sa-card-header">
                                <h2 class="sa-card-title"><i class="fas fa-calculator" style="color:#059669;"></i> Initial Extra Charges</h2>
                                <button type="button" class="sa-btn-ghost" style="font-size:0.78rem; padding:6px 12px;" onclick="addExtraFeeRow()"><i class="fas fa-plus"></i> Add Extra Fee</button>
                            </div>
                            <div id="extra-fees-container">
                                <?php foreach ($extra_fees as $name => $amount): ?>
                                    <div class="mode-row">
                                        <input class="sa-input" type="text" name="extra_fee_names[]" value="<?php echo htmlspecialchars($name); ?>" placeholder="Fee Name" required>
                                        <input class="sa-input" type="number" name="extra_fee_amounts[]" value="<?php echo htmlspecialchars($amount); ?>" placeholder="Fee (₹)" step="0.01" required>
                                        <button type="button" class="btn-rm" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="sa-card">
                            <div class="sa-card-header">
                                <h2 class="sa-card-title"><i class="fas fa-list-ul" style="color:#7c3aed;"></i> Plan Features &amp; Facilities Matrix</h2>
                                <button type="button" class="sa-btn-ghost" style="font-size:0.78rem; padding:6px 12px;" onclick="addFeatureRow()"><i class="fas fa-plus"></i> Add Feature</button>
                            </div>
                            <p style="font-size:0.82rem; color:#64748b; margin-top:-6px; margin-bottom:14px;">Check the modes that include each facility (shown as tick/cross badges on public pricing cards).</p>
                            <div id="features-container">
                                <?php foreach ($plan_features as $index => $feat): ?>
                                    <div class="feature-row">
                                        <input class="sa-input" type="text" name="feature_names[<?php echo $index; ?>]" value="<?php echo htmlspecialchars($feat['feature']); ?>" placeholder="Feature title" required>
                                        <div style="display:flex; gap:10px; flex-wrap:wrap;">
                                            <?php foreach ($tuition_modes as $mode_name => $mode_amount): ?>
                                                <div class="feature-checkbox">
                                                    <span><?php echo htmlspecialchars($mode_name); ?></span>
                                                    <input type="checkbox" name="feature_modes[<?php echo $index; ?>][]" value="<?php echo htmlspecialchars($mode_name); ?>" <?php echo in_array($mode_name, $feat['modes'] ?? [], true) ? 'checked' : ''; ?>>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <button type="button" class="btn-rm" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <button type="submit" name="save_website_settings" class="sa-btn-primary" style="width:100%; justify-content:center; padding:15px; font-size:1rem;">
                            <i class="fas fa-save"></i> Save Common Website &amp; Portal Settings
                        </button>
                    </div>
                </div>
            </form>
        </main>
    </div>

    <script>
        function addModeRow() {
            const c = document.getElementById('modes-container');
            const r = document.createElement('div');
            r.className = 'mode-row';
            r.innerHTML = `<input class="sa-input" type="text" name="mode_names[]" placeholder="Mode Name (e.g. Hostler)" required><input class="sa-input" type="number" name="mode_amounts[]" placeholder="Fee (₹)" step="0.01" required><button type="button" class="btn-rm" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>`;
            c.appendChild(r);
        }
        function addExtraFeeRow() {
            const c = document.getElementById('extra-fees-container');
            const r = document.createElement('div');
            r.className = 'mode-row';
            r.innerHTML = `<input class="sa-input" type="text" name="extra_fee_names[]" placeholder="Fee Name (e.g. Exam Fee)" required><input class="sa-input" type="number" name="extra_fee_amounts[]" placeholder="Fee (₹)" step="0.01" required><button type="button" class="btn-rm" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>`;
            c.appendChild(r);
        }
        let featureIndex = 999;
        function addFeatureRow() {
            featureIndex++;
            const c = document.getElementById('features-container');
            const modeNames = Array.from(document.querySelectorAll('input[name="mode_names[]"]')).map(i => i.value).filter(v => v.trim() !== '');
            const cbs = modeNames.map(m => `<div class="feature-checkbox"><span>${m}</span><input type="checkbox" name="feature_modes[${featureIndex}][]" value="${m}"></div>`).join('');
            const r = document.createElement('div');
            r.className = 'feature-row';
            r.innerHTML = `<input class="sa-input" type="text" name="feature_names[${featureIndex}]" placeholder="Feature title" required><div style="display:flex; gap:10px; flex-wrap:wrap;">${cbs}</div><button type="button" class="btn-rm" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>`;
            c.appendChild(r);
        }
        function updateMapPreview() {
            const rawVal = (document.getElementById('contact_map_iframe')?.value || '').trim();
            const box = document.getElementById('mapPreviewContainer');
            if (!box) return;
            if (!rawVal) {
                const q = document.querySelector('input[name="settings[contact_map_query]"]')?.value || 'Imamganj, Gaya, Bihar 824206';
                box.innerHTML = `<iframe src="https://maps.google.com/maps?q=${encodeURIComponent(q)}&t=&z=14&ie=UTF8&iwloc=&output=embed" width="100%" height="100%" style="border:0;" loading="lazy"></iframe>`;
            } else if (rawVal.includes('<iframe')) {
                box.innerHTML = rawVal.replace(/width="[^"]*"/gi, 'width="100%"').replace(/height="[^"]*"/gi, 'height="100%"');
            } else if (rawVal.startsWith('http://') || rawVal.startsWith('https://')) {
                box.innerHTML = `<iframe src="${rawVal}" width="100%" height="100%" style="border:0;" loading="lazy"></iframe>`;
            }
        }
    </script>
</body>
</html>
