<?php
// superadmin/marketing_shared.php — Super Admin Marketing Kit (Images + Visual Poster Builder, Videos, Audio + Drive Links)
require_once __DIR__ . '/includes/auth.php';

$mk_type = in_array($MK_TYPE ?? 'image', ['image', 'video', 'audio'], true) ? $MK_TYPE : 'image';
$meta_map = [
    'image' => [
        'title'  => 'Marketing Kit — Images & Dynamic Posters',
        'sub'    => 'Create 1 poster with visual School Name, Email & Mobile placement — auto-personalized for every branch.',
        'icon'   => 'fa-image',
        'accept' => '.jpg,.jpeg,.png,.webp,image/*',
        'btn'    => 'Add Poster / Image',
        'drive_key' => 'marketing_drive_image',
        'drive_label' => 'Shared Google Drive Folder Link (Images)',
    ],
    'video' => [
        'title'  => 'Marketing Kit — Videos',
        'sub'    => 'Share promotional & admission videos (upload MP4, YouTube, or Google Drive links) for all schools.',
        'icon'   => 'fa-video',
        'accept' => '.mp4,.webm,.mov,video/*',
        'btn'    => 'Add Marketing Video',
        'drive_key' => 'marketing_drive_video',
        'drive_label' => 'Shared Google Drive Folder Link (Videos)',
    ],
    'audio' => [
        'title'  => 'Marketing Kit — Audio',
        'sub'    => 'Share admission jingles, voice-overs & announcements (MP3/WAV/M4A or Google Drive links) for all schools.',
        'icon'   => 'fa-headphones',
        'accept' => '.mp3,.wav,.ogg,.m4a,audio/*',
        'btn'    => 'Add Marketing Audio',
        'drive_key' => 'marketing_drive_audio',
        'drive_label' => 'Shared Google Drive Folder Link (Audio)',
    ],
];
$meta = $meta_map[$mk_type];

function mk_sa_youtube_id(string $url): ?string {
    if ($url === '') return null;
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $url, $m)) {
        return $m[1];
    }
    return null;
}

function mk_default_poster_config(): array {
    return [
        'show_name'    => 1,
        'show_email'   => 1,
        'show_mobile'  => 1,
        'show_address' => 1,
        'name_x'       => 50, 'name_y' => 76, 'name_w' => 84, 'name_fs' => 22, 'name_color' => '#ffffff', 'name_align' => 'center',
        'address_x'    => 50, 'address_y' => 84, 'address_w' => 84, 'address_fs' => 14, 'address_color' => '#ffffff', 'address_align' => 'center',
        'email_x'      => 28, 'email_y' => 92, 'email_w' => 44, 'email_fs' => 14, 'email_color' => '#ffffff', 'email_align' => 'left',
        'mobile_x'     => 76, 'mobile_y' => 92, 'mobile_w' => 36, 'mobile_fs' => 14, 'mobile_color' => '#ffffff', 'mobile_align' => 'right',
        'font_size'      => 18,
        'font_family'    => 'Plus Jakarta Sans',
        'font_weight'    => '800',
        'text_transform' => 'none',
        'letter_spacing' => 0,
        'border_radius'  => 6,
        'text_shadow'    => 0,
        'stroke_width'   => 0,
        'stroke_color'   => '#000000',
        'text_color'     => '#ffffff',
        'bg_color'            => '#0f172a',
        'bg_opacity'          => 92,
        'use_bg'              => 0,
        'footer_bar'          => 1,
        'footer_bar_color'    => '#0f172a',
        'footer_bar_opacity'  => 94,
        'footer_bar_height'   => 24,
        'footer_accent_color' => '#facc15',
    ];
}

$msg = '';
$err = '';
$upload_dir = __DIR__ . '/../uploads/marketing_kit/';
if (!is_dir($upload_dir)) {
    @mkdir($upload_dir, 0755, true);
}

// Save Category Drive Link
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_drive_folder'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $err = "Security token expired. Please refresh and try again.";
    } else {
        $dkey = $meta['drive_key'];
        $dval = trim((string)($_POST['category_drive_link'] ?? ''));
        $chk = $conn->prepare("SELECT id FROM settings WHERE setting_key = ? LIMIT 1");
        $existing_id = 0;
        if ($chk) {
            $chk->bind_param("s", $dkey);
            $chk->execute();
            if ($row = $chk->get_result()->fetch_assoc()) {
                $existing_id = (int)$row['id'];
            }
            $chk->close();
        }
        if ($existing_id > 0) {
            $u = $conn->prepare("UPDATE settings SET setting_value = ?, category = 'marketing' WHERE id = ?");
            if ($u) {
                $u->bind_param("si", $dval, $existing_id);
                $u->execute();
                $u->close();
            }
        } else {
            $i = $conn->prepare("INSERT INTO settings (setting_key, setting_value, category) VALUES (?, ?, 'marketing')");
            if ($i) {
                $i->bind_param("ss", $dkey, $dval);
                $i->execute();
                $i->close();
            }
        }
        $msg = "Shared Drive Link updated for " . ucfirst($mk_type) . "!";
    }
}

// Fetch Category Drive Link
$category_drive_link = '';
$dq = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1");
if ($dq) {
    $dq->bind_param("s", $meta['drive_key']);
    $dq->execute();
    if ($dr = $dq->get_result()->fetch_assoc()) {
        $category_drive_link = (string)($dr['setting_value'] ?? '');
    }
    $dq->close();
}

// Toggle Active Status (CSRF protected)
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    if (!validate_csrf_token($_GET['token'] ?? '')) {
        $err = "Security token expired. Please refresh and try again.";
    } else {
        $rid = (int)$_GET['toggle'];
        $tq = $conn->prepare("UPDATE marketing_resources SET is_active = IF(is_active = 1, 0, 1) WHERE id = ? AND resource_type = ?");
        if ($tq) {
            $tq->bind_param("is", $rid, $mk_type);
            $tq->execute();
            $tq->close();
            $msg = "Resource visibility updated.";
        }
    }
}

// Delete Resource (CSRF protected)
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    if (!validate_csrf_token($_GET['token'] ?? '')) {
        $err = "Security token expired. Please refresh and try again.";
    } else {
        $rid = (int)$_GET['delete'];
        $fq = $conn->prepare("SELECT file_path FROM marketing_resources WHERE id = ? AND resource_type = ? LIMIT 1");
        if ($fq) {
            $fq->bind_param("is", $rid, $mk_type);
            $fq->execute();
            if ($fr = $fq->get_result()->fetch_assoc()) {
                if (!empty($fr['file_path'])) {
                    $abs = __DIR__ . '/../' . ltrim($fr['file_path'], '/');
                    if (is_file($abs)) @unlink($abs);
                }
            }
            $fq->close();
        }
        $del = $conn->prepare("DELETE FROM marketing_resources WHERE id = ? AND resource_type = ?");
        if ($del) {
            $del->bind_param("is", $rid, $mk_type);
            $del->execute();
            $del->close();
            $msg = "Resource deleted successfully.";
        }
    }
}

// Add or Update Resource
$edit_item = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_marketing_resource'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $err = "Security token expired. Please refresh and try again.";
    } else {
        $edit_id = (int)($_POST['edit_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $school = trim((string)($_POST['target_school'] ?? 'All Schools'));
        $drive_link = trim((string)($_POST['drive_link'] ?? ''));
        $is_active = !empty($_POST['is_active']) ? 1 : 0;
        $file_path = '';
        $old_file_path = '';

        if ($edit_id > 0) {
            $eq = $conn->prepare("SELECT * FROM marketing_resources WHERE id = ? AND resource_type = ? LIMIT 1");
            if ($eq) {
                $eq->bind_param("is", $edit_id, $mk_type);
                $eq->execute();
                $existing = $eq->get_result()->fetch_assoc();
                $eq->close();
                if ($existing) {
                    $old_file_path = (string)($existing['file_path'] ?? '');
                    $file_path = $old_file_path;
                } else {
                    $err = "Resource not found for editing.";
                }
            }
        }

        if ($err === '' && !empty($_FILES['resource_file']['name']) && $_FILES['resource_file']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['resource_file']['name'], PATHINFO_EXTENSION));
            $allowed_map = [
                'image' => ['jpg', 'jpeg', 'png', 'webp'],
                'video' => ['mp4', 'webm', 'mov'],
                'audio' => ['mp3', 'wav', 'ogg', 'm4a'],
            ];
            $allowed = $allowed_map[$mk_type];
            $max_bytes = ($mk_type === 'image') ? (15 * 1024 * 1024) : (60 * 1024 * 1024);
            $mime_ok = true;
            if (function_exists('finfo_open')) {
                $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo) {
                    $mime = (string)@finfo_file($finfo, $_FILES['resource_file']['tmp_name']);
                    finfo_close($finfo);
                    if (preg_match('/^(text\/x-php|application\/x-php|application\/x-httpd-php|application\/x-executable|application\/x-sh)/i', $mime)) {
                        $mime_ok = false;
                    }
                    if ($mk_type === 'image' && $mime !== '' && stripos($mime, 'image/') !== 0) {
                        $mime_ok = false;
                    }
                    if ($mk_type === 'video' && $mime !== '' && stripos($mime, 'video/') !== 0 && $mime !== 'application/octet-stream') {
                        $mime_ok = false;
                    }
                    if ($mk_type === 'audio' && $mime !== '' && stripos($mime, 'audio/') !== 0 && $mime !== 'application/octet-stream' && $mime !== 'video/mp4') {
                        $mime_ok = false;
                    }
                }
            }
            if ($mime_ok && in_array($ext, $allowed, true) && $_FILES['resource_file']['size'] <= $max_bytes) {
                $fname = 'mk_' . $mk_type . '_' . time() . '_' . random_int(100, 999) . '.' . $ext;
                if (move_uploaded_file($_FILES['resource_file']['tmp_name'], $upload_dir . $fname)) {
                    if ($old_file_path !== '') {
                        $old_abs = __DIR__ . '/../' . ltrim($old_file_path, '/');
                        if (is_file($old_abs)) @unlink($old_abs);
                    }
                    $file_path = 'uploads/marketing_kit/' . $fname;
                }
            } else {
                $err = "Invalid file type or size limit exceeded.";
            }
        }

        $poster_cfg_json = null;
        if ($mk_type === 'image') {
            $def_tc = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['text_color'] ?? '')) ? $_POST['text_color'] : '#ffffff';
            $valid_align = static fn($v, $fb) => in_array((string)$v, ['left', 'center', 'right'], true) ? (string)$v : $fb;
            $valid_hex   = static fn($v, $fb) => preg_match('/^#[0-9a-fA-F]{6}$/', (string)$v) ? (string)$v : $fb;
            $cfg = [
                'show_name'      => !empty($_POST['show_name']) ? 1 : 0,
                'show_email'     => !empty($_POST['show_email']) ? 1 : 0,
                'show_mobile'    => !empty($_POST['show_mobile']) ? 1 : 0,
                'show_address'   => !empty($_POST['show_address']) ? 1 : 0,
                'name_x'         => max(2, min(98, (float)($_POST['name_x'] ?? 50))),
                'name_y'         => max(2, min(98, (float)($_POST['name_y'] ?? 76))),
                'name_w'         => max(10, min(98, (float)($_POST['name_w'] ?? 84))),
                'name_fs'        => max(8, min(60, (int)($_POST['name_fs'] ?? 22))),
                'name_color'     => $valid_hex($_POST['name_color'] ?? '', $def_tc),
                'name_align'     => $valid_align($_POST['name_align'] ?? '', 'center'),
                'address_x'      => max(2, min(98, (float)($_POST['address_x'] ?? 50))),
                'address_y'      => max(2, min(98, (float)($_POST['address_y'] ?? 84))),
                'address_w'      => max(10, min(98, (float)($_POST['address_w'] ?? 84))),
                'address_fs'     => max(8, min(60, (int)($_POST['address_fs'] ?? 14))),
                'address_color'  => $valid_hex($_POST['address_color'] ?? '', $def_tc),
                'address_align'  => $valid_align($_POST['address_align'] ?? '', 'center'),
                'email_x'        => max(2, min(98, (float)($_POST['email_x'] ?? 28))),
                'email_y'        => max(2, min(98, (float)($_POST['email_y'] ?? 92))),
                'email_w'        => max(10, min(98, (float)($_POST['email_w'] ?? 44))),
                'email_fs'       => max(8, min(60, (int)($_POST['email_fs'] ?? 14))),
                'email_color'    => $valid_hex($_POST['email_color'] ?? '', $def_tc),
                'email_align'    => $valid_align($_POST['email_align'] ?? '', 'left'),
                'mobile_x'       => max(2, min(98, (float)($_POST['mobile_x'] ?? 76))),
                'mobile_y'       => max(2, min(98, (float)($_POST['mobile_y'] ?? 92))),
                'mobile_w'       => max(10, min(98, (float)($_POST['mobile_w'] ?? 36))),
                'mobile_fs'      => max(8, min(60, (int)($_POST['mobile_fs'] ?? 14))),
                'mobile_color'   => $valid_hex($_POST['mobile_color'] ?? '', $def_tc),
                'mobile_align'   => $valid_align($_POST['mobile_align'] ?? '', 'right'),
                'font_size'      => max(10, min(48, (int)($_POST['font_size'] ?? 18))),
                'font_family'    => in_array($_POST['font_family'] ?? '', ['Plus Jakarta Sans', 'Poppins', 'Montserrat', 'Playfair Display', 'Merriweather', 'Bebas Neue', 'Oswald', 'Roboto Slab'], true) ? $_POST['font_family'] : 'Plus Jakarta Sans',
                'font_weight'    => in_array((string)($_POST['font_weight'] ?? '800'), ['500', '600', '700', '800', '900'], true) ? (string)$_POST['font_weight'] : '800',
                'text_transform' => in_array($_POST['text_transform'] ?? '', ['none', 'uppercase', 'capitalize'], true) ? $_POST['text_transform'] : 'none',
                'letter_spacing' => max(0, min(6, (int)($_POST['letter_spacing'] ?? 0))),
                'border_radius'  => max(0, min(24, (int)($_POST['border_radius'] ?? 6))),
                'text_shadow'    => !empty($_POST['text_shadow']) ? 1 : 0,
                'stroke_width'   => max(0, min(4, (float)($_POST['stroke_width'] ?? 0))),
                'stroke_color'   => $valid_hex($_POST['stroke_color'] ?? '', '#000000'),
                'text_color'     => $def_tc,
                'bg_color'            => $valid_hex($_POST['bg_color'] ?? '', '#0f172a'),
                'bg_opacity'          => max(15, min(100, (int)($_POST['bg_opacity'] ?? 92))),
                'use_bg'              => !empty($_POST['use_bg']) ? 1 : 0,
                'footer_bar'          => !empty($_POST['footer_bar']) ? 1 : 0,
                'footer_bar_color'    => $valid_hex($_POST['footer_bar_color'] ?? '', '#0f172a'),
                'footer_bar_opacity'  => max(25, min(100, (int)($_POST['footer_bar_opacity'] ?? 94))),
                'footer_bar_height'   => max(10, min(42, (int)($_POST['footer_bar_height'] ?? 24))),
                'footer_accent_color' => $valid_hex($_POST['footer_accent_color'] ?? '', '#facc15'),
            ];
            $poster_cfg_json = json_encode($cfg);
        }

        if ($err === '' && $title === '') {
            $err = "Title is required.";
        } elseif ($err === '' && $file_path === '' && $drive_link === '') {
            $err = "Please upload a file or provide a Google Drive / external link.";
        }

        $saved_preview_item = null;
        if ($err === '') {
            if ($edit_id > 0) {
                $upd = $conn->prepare("
                    UPDATE marketing_resources
                    SET title = ?, description = ?, target_school = ?, file_path = ?, drive_link = ?, poster_config = ?, is_active = ?
                    WHERE id = ? AND resource_type = ?
                ");
                if ($upd) {
                    $upd->bind_param("ssssssiis", $title, $desc, $school, $file_path, $drive_link, $poster_cfg_json, $is_active, $edit_id, $mk_type);
                    if ($upd->execute()) {
                        $msg = "Marketing resource updated successfully!";
                        if ($mk_type === 'image' && $file_path !== '') {
                            $saved_preview_item = [
                                'title' => $title,
                                'src'   => '../' . ltrim($file_path, '/'),
                                'cfg'   => json_decode((string)$poster_cfg_json, true) ?: mk_default_poster_config(),
                            ];
                        }
                    } else {
                        $err = "Database error: " . $upd->error;
                    }
                    $upd->close();
                }
            } else {
                $ins = $conn->prepare("
                    INSERT INTO marketing_resources (resource_type, title, description, target_school, file_path, drive_link, poster_config, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                if ($ins) {
                    $ins->bind_param("sssssssi", $mk_type, $title, $desc, $school, $file_path, $drive_link, $poster_cfg_json, $is_active);
                    if ($ins->execute()) {
                        $msg = "Added to Marketing Kit & shared with schools!";
                        if ($mk_type === 'image' && $file_path !== '') {
                            $saved_preview_item = [
                                'title' => $title,
                                'src'   => '../' . ltrim($file_path, '/'),
                                'cfg'   => json_decode((string)$poster_cfg_json, true) ?: mk_default_poster_config(),
                            ];
                        }
                    } else {
                        $err = "Database error: " . $ins->error;
                    }
                    $ins->close();
                }
            }
        }
    }
}

if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $eq = $conn->prepare("SELECT * FROM marketing_resources WHERE id = ? AND resource_type = ? LIMIT 1");
    if ($eq) {
        $eq->bind_param("is", $eid, $mk_type);
        $eq->execute();
        $edit_item = $eq->get_result()->fetch_assoc() ?: null;
        $eq->close();
    }
}

$school_opts = ['All Schools', 'Navodaya Vidyalaya', 'Sainik School', 'Netarhat', 'Simultala', 'BHU (CHS)', 'General Coaching'];
try {
    $sq = $conn->query("SELECT DISTINCT school_name FROM schools WHERE COALESCE(school_name, '') != '' ORDER BY school_name ASC");
    if ($sq) {
        while ($sr = $sq->fetch_assoc()) {
            $nm = trim((string)$sr['school_name']);
            if ($nm !== '' && !in_array($nm, $school_opts, true)) $school_opts[] = $nm;
        }
    }
} catch (Throwable $e) {
}

$items = [];
$iq = $conn->prepare("SELECT * FROM marketing_resources WHERE resource_type = ? ORDER BY id DESC");
if ($iq) {
    $iq->bind_param("s", $mk_type);
    $iq->execute();
    $items = $iq->get_result()->fetch_all(MYSQLI_ASSOC);
    $iq->close();
}

// Fetch all branches with 3-tier dynamic fallback (saas_tenants -> tenant_settings -> settings for id=1)
$preview_branches = [];
if ($mk_type === 'image') {
    try {
        $global_fb = ['school_name' => '', 'address' => '', 'email' => '', 'phone' => ''];
        $gsr = $conn->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('school_name', 'address', 'contact_address', 'email', 'contact_email', 'phone', 'contact_phone')");
        if ($gsr) {
            $gm = [];
            while ($gr = $gsr->fetch_assoc()) $gm[$gr['setting_key']] = trim((string)($gr['setting_value'] ?? ''));
            $global_fb['school_name'] = $gm['school_name'] ?? '';
            $global_fb['address']     = !empty($gm['address']) ? $gm['address'] : ($gm['contact_address'] ?? '');
            $global_fb['email']       = !empty($gm['email']) ? $gm['email'] : ($gm['contact_email'] ?? '');
            $global_fb['phone']       = !empty($gm['phone']) ? $gm['phone'] : ($gm['contact_phone'] ?? '');
        }

        $ts_map = [];
        $tsr = $conn->query("SELECT tenant_id, setting_key, setting_value FROM tenant_settings WHERE setting_key IN ('school_name', 'school_address', 'school_email', 'school_phone')");
        if ($tsr) {
            while ($trw = $tsr->fetch_assoc()) {
                $val = trim((string)($trw['setting_value'] ?? ''));
                if ($val !== '') $ts_map[(int)$trw['tenant_id']][$trw['setting_key']] = $val;
            }
        }

        $brs = $conn->query("SELECT id, school_code, school_name, branch_name, address, school_email, email, phone, principal_mobile FROM saas_tenants ORDER BY id ASC");
        if ($brs) {
            while ($b = $brs->fetch_assoc()) {
                $bid = (int)$b['id'];
                $tfb = $ts_map[$bid] ?? [];
                $bname = trim((string)($b['school_name'] ?: ($tfb['school_name'] ?? ($bid === 1 ? $global_fb['school_name'] : 'ABSS School'))));
                $baddr = trim((string)($b['address'] ?: ($tfb['school_address'] ?? ($bid === 1 ? $global_fb['address'] : ''))));
                $bmail = trim((string)($b['school_email'] ?: $b['email'] ?: ($tfb['school_email'] ?? ($bid === 1 ? $global_fb['email'] : ''))));
                $bph   = trim((string)($b['phone'] ?: $b['principal_mobile'] ?: ($tfb['school_phone'] ?? ($bid === 1 ? $global_fb['phone'] : ''))));
                $label = (!empty($b['school_code']) ? $b['school_code'] . ' • ' : '') . $bname . (!empty($b['branch_name']) ? ' (' . $b['branch_name'] . ')' : '');
                $preview_branches[] = [
                    'id'      => $bid,
                    'label'   => $label,
                    'name'    => $bname,
                    'address' => $baddr,
                    'email'   => $bmail,
                    'mobile'  => $bph,
                ];
            }
        }
    } catch (Throwable $e) {
        error_log('marketing_shared preview_branches error: ' . $e->getMessage());
    }
    if (empty($preview_branches)) {
        $preview_branches[] = [
            'id'      => 1,
            'label'   => 'ABSS Model School (Default)',
            'name'    => 'ABSS Model School',
            'address' => 'Main Road, Gaya, Bihar',
            'email'   => 'school@abss.in',
            'mobile'  => '+91 9876543210',
        ];
    }
}

$active_cfg = mk_default_poster_config();
if (!empty($edit_item['poster_config'])) {
    $decoded = json_decode((string)$edit_item['poster_config'], true);
    if (is_array($decoded)) {
        $active_cfg = array_merge($active_cfg, $decoded);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($meta['title']); ?> | Super Admin</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <?php if ($mk_type === 'image'): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Merriweather:wght@700;900&family=Montserrat:wght@600;700;800;900&family=Oswald:wght@500;600;700&family=Playfair+Display:wght@600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Poppins:wght@500;600;700;800;900&family=Roboto+Slab:wght@600;700;800&display=swap" rel="stylesheet">
    <?php endif; ?>
    <style>
        .mk-drive-bar {
            background: #ffffff; border: 1px solid #dbeafe; border-radius: 16px;
            padding: 16px 20px; margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(37, 99, 235, 0.05);
        }
        .mk-drive-form {
            display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-top: 8px;
        }
        .mk-drive-form input {
            flex: 1; min-width: 240px; height: 42px; border: 1.5px solid #cbd5e1; border-radius: 10px;
            padding: 0 13px; font-weight: 600; font-size: 0.88rem; background: #f8fafc;
        }
        .mk-grid { display: grid; grid-template-columns: minmax(0, 440px) minmax(0, 1fr); gap: 20px; }
        @media (max-width: 1050px) { .mk-grid { grid-template-columns: 1fr; } }
        .panel { background: #fff; border-radius: 18px; border: 1px solid #e6ebf5; padding: 22px; box-shadow: 0 2px 12px rgba(15,23,66,0.03); }
        .fg { margin-bottom: 12px; }
        .fg label { display: block; font-size: 0.74rem; font-weight: 800; text-transform: uppercase; color: #334155; margin-bottom: 5px; }
        .fg input[type="text"], .fg input[type="url"], .fg input[type="number"], .fg input[type="file"], .fg select, .fg textarea {
            width: 100%; padding: 9px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-family: inherit; font-weight: 600; font-size: 0.86rem; background: #f8fafc;
        }
        .mk-item {
            border: 1px solid #e6ebf5; border-radius: 14px; padding: 14px; margin-bottom: 12px;
            display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap;
        }
        .mk-tag { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 0.71rem; font-weight: 800; }
        .mk-poster-outer {
            width: 100%; min-height: 240px; background: #0f172a;
            border-radius: 14px; border: 2px dashed #cbd5e1;
            display: flex; align-items: center; justify-content: center;
            padding: 8px; margin-bottom: 12px; overflow: hidden;
        }
        .mk-poster-stage {
            position: relative; display: inline-block; max-width: 100%;
            user-select: none; line-height: 0;
        }
        .mk-poster-stage img {
            max-width: 100%; max-height: 400px; width: auto; height: auto; display: block; pointer-events: none;
        }
        .mk-drag-badge {
            position: absolute; transform: translate(-50%, -50%);
            padding: 0.2em 0.5em; border-radius: 6px; font-weight: 800; white-space: nowrap;
            cursor: grab; box-shadow: none;
            border: 1px dashed rgba(56, 189, 248, 0.45); line-height: 1.25;
            text-align: center; box-sizing: border-box; overflow: visible;
            display: flex; align-items: center; justify-content: center;
            z-index: 3; transition: border-color 0.15s ease;
        }
        .mk-drag-badge:hover { border-color: rgba(56, 189, 248, 0.95); }
        .mk-drag-badge .mk-resize-handle { opacity: 0; transition: opacity 0.15s ease; }
        .mk-drag-badge:hover .mk-resize-handle, .mk-drag-badge.mk-selected .mk-resize-handle { opacity: 1; }
        .mk-footer-bar {
            position: absolute; left: 0; right: 0; bottom: 0;
            pointer-events: none; z-index: 2; box-sizing: border-box;
        }
        .mk-theme-strip {
            display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px;
        }
        .mk-theme-btn {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 5px 10px; border-radius: 999px; border: 1.5px solid #cbd5e1;
            background: #ffffff; color: #1e293b; font-size: 0.72rem; font-weight: 800;
            cursor: pointer; transition: all 0.15s ease;
        }
        .mk-theme-btn:hover { border-color: #7c3aed; background: #f5f3ff; }
        .mk-theme-btn.auto {
            background: linear-gradient(135deg, #4f46e5, #7c3aed); color: #fff; border-color: transparent;
        }
        .mk-theme-btn.auto:hover { filter: brightness(1.08); }
        .mk-swatch {
            width: 12px; height: 12px; border-radius: 50%; border: 1.5px solid rgba(0,0,0,0.18); flex-shrink: 0;
        }
        .mk-drag-badge span.mk-badge-txt {
            display: block; width: 100%; overflow: hidden; text-overflow: clip; pointer-events: none;
        }
        .mk-resize-handle {
            position: absolute; right: -6px; top: 50%; transform: translateY(-50%);
            width: 10px; height: 70%; min-height: 16px; border-radius: 4px;
            background: #38bdf8; border: 1.5px solid #0f172a; cursor: ew-resize;
            z-index: 5;
        }
        .mk-drag-badge:active { cursor: grabbing; }
        .mk-drag-badge.mk-selected {
            border: 2px solid #facc15 !important;
            box-shadow: 0 0 0 3px rgba(250, 204, 21, 0.35), 0 4px 12px rgba(0,0,0,0.3);
        }
        .mk-coord-grid {
            display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px;
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 10px; margin-bottom: 12px;
        }
        .mk-coord-box { font-size: 0.72rem; font-weight: 700; color: #334155; background: #fff; border: 1.5px solid #e2e8f0; border-radius: 10px; padding: 8px; cursor: pointer; }
        .mk-coord-box.mk-box-active { border-color: #7c3aed; background: #faf5ff; }
        .mk-coord-box input[type="number"], .mk-coord-box select { padding: 4px 6px; font-size: 0.75rem; margin-top: 2px; border: 1px solid #cbd5e1; border-radius: 6px; width: 100%; }
        .mk-mini-row { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 5px; margin-top: 4px; }
        .mk-thumb { width: 120px; height: 120px; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; background: #f8fafc; flex-shrink: 0; position: relative; }
        .mk-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .mk-yt-box { width: 220px; aspect-ratio: 16 / 9; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; background: #0f172a; flex-shrink: 0; }
        .mk-yt-box iframe, .mk-yt-box video { width: 100%; height: 100%; border: 0; display: block; object-fit: cover; }
        @media (max-width: 640px) { .mk-yt-box { width: 100%; } }
        .mk-big-modal {
            position: fixed; inset: 0; z-index: 9999; background: rgba(15, 23, 42, 0.92);
            display: none; align-items: center; justify-content: center; padding: 12px; backdrop-filter: blur(4px);
        }
        .mk-big-modal.open { display: flex; }
        .mk-big-box {
            background: #ffffff; border-radius: 18px; width: 96vw; max-width: 1440px;
            height: 94vh; display: flex; flex-direction: column; overflow: hidden;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.45);
        }
        .mk-big-head {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            padding: 11px 18px; border-bottom: 1px solid #e2e8f0; flex-shrink: 0;
        }
        .mk-big-split {
            display: grid; grid-template-columns: minmax(0, 1fr) 400px;
            flex: 1; min-height: 0; overflow: hidden;
        }
        .mk-big-body {
            background: #0f172a; padding: 16px; display: flex; align-items: center; justify-content: center;
            overflow: auto; min-height: 0;
        }
        .mk-big-sidebar {
            background: #ffffff; border-left: 1px solid #e2e8f0; padding: 14px 16px;
            overflow-y: auto; min-height: 0;
        }
        .mk-poster-stage-big {
            position: relative; display: inline-block; max-width: 100%; user-select: none; line-height: 0;
        }
        .mk-poster-stage-big img {
            max-width: 100%; max-height: calc(94vh - 102px); width: auto; height: auto; display: block; pointer-events: none;
        }
        @media (max-width: 960px) {
            .mk-big-split { grid-template-columns: 1fr; grid-template-rows: minmax(260px, 50vh) 1fr; }
            .mk-big-sidebar { border-left: none; border-top: 1px solid #e2e8f0; }
            .mk-poster-stage-big img { max-height: 44vh; }
        }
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
                        <h1><i class="fas <?php echo $meta['icon']; ?>" style="color:#6d28d9;"></i> <?php echo htmlspecialchars($meta['title']); ?></h1>
                        <p><?php echo htmlspecialchars($meta['sub']); ?></p>
                    </div>
                </div>
            </div>

            <?php if ($msg): ?>
                <div class="sa-alert sa-alert-success" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
                    <span><?php echo htmlspecialchars($msg); ?></span>
                    <?php if (!empty($saved_preview_item)): ?>
                        <button type="button" class="sa-btn sa-btn-primary sa-btn-sm" onclick='openSaBranchPreview(<?php echo json_encode($saved_preview_item["src"]); ?>, <?php echo json_encode($saved_preview_item["cfg"]); ?>, <?php echo json_encode($saved_preview_item["title"]); ?>)'>
                            <i class="fas fa-eye"></i> Preview with Branch
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($err): ?><div class="sa-alert sa-alert-error"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

            <!-- Separate Google Drive Folder Link for This Category -->
            <div class="mk-drive-bar">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                    <strong style="font-size:0.88rem; color:#0f172a;">
                        <i class="fab fa-google-drive" style="color:#2563eb;"></i> <?php echo htmlspecialchars($meta['drive_label']); ?>
                    </strong>
                    <?php if ($category_drive_link !== ''): ?>
                        <a href="<?php echo htmlspecialchars($category_drive_link); ?>" target="_blank" rel="noopener noreferrer" class="sa-btn sa-btn-outline sa-btn-sm">
                            <i class="fas fa-arrow-up-right-from-square"></i> Open Shared Drive
                        </a>
                    <?php endif; ?>
                </div>
                <form method="POST" class="mk-drive-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">
                    <input type="url" name="category_drive_link" placeholder="https://drive.google.com/drive/folders/..." value="<?php echo htmlspecialchars($category_drive_link); ?>">
                    <button type="submit" name="save_drive_folder" class="sa-btn sa-btn-primary">
                        <i class="fas fa-save"></i> Save Drive Link
                    </button>
                </form>
            </div>

            <div class="mk-grid">
                <div class="panel">
                    <?php $is_editing = !empty($edit_item); ?>
                    <h3 style="margin:0 0 15px; color:#0f172a;">
                        <i class="fas <?php echo $is_editing ? 'fa-pen-to-square' : 'fa-plus-circle'; ?>" style="color:#7c3aed;"></i>
                        <?php echo $is_editing ? 'Edit ' . htmlspecialchars($meta['title']) : htmlspecialchars($meta['btn']); ?>
                    </h3>
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(get_csrf_token()); ?>">
                        <input type="hidden" name="edit_id" value="<?php echo $is_editing ? (int)$edit_item['id'] : 0; ?>">

                        <div class="fg">
                            <label>Title *</label>
                            <input type="text" name="title" required placeholder="e.g. Admission Open 2027 Poster" value="<?php echo htmlspecialchars((string)($edit_item['title'] ?? '')); ?>">
                        </div>

                        <div class="fg">
                            <label>Target School</label>
                            <select name="target_school">
                                <?php $sel_school = (string)($edit_item['target_school'] ?? 'All Schools'); ?>
                                <?php foreach ($school_opts as $so): ?>
                                    <option value="<?php echo htmlspecialchars($so); ?>" <?php echo $sel_school === $so ? 'selected' : ''; ?>><?php echo htmlspecialchars($so); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="fg">
                            <label><?php echo $is_editing && !empty($edit_item['file_path']) ? 'Replace File (Optional)' : 'Upload ' . ucfirst($mk_type) . ' File'; ?></label>
                            <input type="file" name="resource_file" id="mkFileInput" accept="<?php echo htmlspecialchars($meta['accept']); ?>">
                            <?php if ($is_editing && !empty($edit_item['file_path'])): ?>
                                <div style="font-size:0.74rem; color:#64748b; margin-top:4px;">Current file: <a href="../<?php echo htmlspecialchars(ltrim($edit_item['file_path'], '/')); ?>" target="_blank">View Current</a></div>
                            <?php endif; ?>
                        </div>

                        <div class="fg">
                            <label>Google Drive / Resource Link (Optional if file uploaded)</label>
                            <input type="url" name="drive_link" placeholder="https://drive.google.com/..." value="<?php echo htmlspecialchars((string)($edit_item['drive_link'] ?? '')); ?>">
                        </div>

                        <?php if ($mk_type === 'image'):
                            $preview_src = !empty($edit_item['file_path']) ? '../' . ltrim($edit_item['file_path'], '/') : '';
                        ?>
                            <div class="fg" style="margin-top:14px;">
                                <div style="display:flex; align-items:center; justify-content:space-between; gap:6px; margin-bottom:8px; flex-wrap:wrap;">
                                    <label style="margin-bottom:0;"><i class="fas fa-crosshairs" style="color:#7c3aed;"></i> Visual Dynamic Placement</label>
                                    <div style="display:flex; gap:5px; flex-wrap:wrap;">
                                        <button type="button" id="btnCenterActiveX" class="sa-btn sa-btn-outline sa-btn-sm" style="padding:4px 9px; font-size:0.72rem;" title="Center selected field horizontally">
                                            <i class="fas fa-align-center"></i> Center X
                                        </button>
                                        <button type="button" id="btnOpenBigEditor" class="sa-btn sa-btn-primary sa-btn-sm" style="padding:5px 12px; font-size:0.74rem;">
                                            <i class="fas fa-expand"></i> Open Large Visual Editor
                                        </button>
                                    </div>
                                </div>
                                <div id="mkEditorStatus" style="background:#f8fafc; border:1px dashed #cbd5e1; border-radius:12px; padding:11px 13px; margin-bottom:10px; font-size:0.78rem; color:#475569; font-weight:600; display:flex; align-items:center; gap:8px;">
                                    <i class="fas fa-image" style="color:#7c3aed;"></i>
                                    <span id="mkEditorStatusTxt"><?php echo $preview_src !== '' ? 'Poster loaded — click "Open Large Visual Editor" to adjust positions.' : 'Upload a poster image above — the Large Visual Editor will open automatically.'; ?></span>
                                </div>

                                <?php
                                $field_meta = [
                                    'name'    => ['label' => 'School Name', 'x' => 50, 'y' => 76, 'w' => 84, 'fs' => 22, 'align' => 'center'],
                                    'address' => ['label' => 'Address',     'x' => 50, 'y' => 84, 'w' => 84, 'fs' => 14, 'align' => 'center'],
                                    'email'   => ['label' => 'Email',       'x' => 28, 'y' => 92, 'w' => 44, 'fs' => 14, 'align' => 'left'],
                                    'mobile'  => ['label' => 'Mobile',      'x' => 76, 'y' => 92, 'w' => 36, 'fs' => 14, 'align' => 'right'],
                                ];
                                ?>

                                <!-- Full-Screen Split Visual Editor Modal (Inside <form> so all options submit directly) -->
                                <div id="mkBigEditorModal" class="mk-big-modal" onclick="if(event.target === this) closeBigEditor();">
                                    <div class="mk-big-box">
                                        <div class="mk-big-head" style="flex-wrap:wrap;">
                                            <div>
                                                <strong style="font-size:0.98rem; color:#0f172a;"><i class="fas fa-crosshairs" style="color:#7c3aed;"></i> Large Poster Visual Editor</strong>
                                                <span id="bigActiveFieldLabel" style="font-size:0.76rem; font-weight:800; color:#7c3aed; background:#f5f3ff; padding:3px 9px; border-radius:999px; margin-left:8px;">Selected: School Name</span>
                                            </div>
                                            <div style="display:flex; align-items:center; gap:5px; flex-wrap:wrap;">
                                                <button type="button" onclick="nudgeActiveField(-0.5, 0)" class="sa-btn sa-btn-outline sa-btn-sm" title="Move Left"><i class="fas fa-arrow-left"></i></button>
                                                <button type="button" onclick="nudgeActiveField(0, -0.5)" class="sa-btn sa-btn-outline sa-btn-sm" title="Move Up"><i class="fas fa-arrow-up"></i></button>
                                                <button type="button" onclick="nudgeActiveField(0, 0.5)" class="sa-btn sa-btn-outline sa-btn-sm" title="Move Down"><i class="fas fa-arrow-down"></i></button>
                                                <button type="button" onclick="nudgeActiveField(0.5, 0)" class="sa-btn sa-btn-outline sa-btn-sm" title="Move Right"><i class="fas fa-arrow-right"></i></button>
                                                <button type="button" onclick="centerActiveFieldX()" class="sa-btn sa-btn-outline sa-btn-sm"><i class="fas fa-align-center"></i> Center X</button>
                                                <button type="button" onclick="closeBigEditor()" class="sa-btn sa-btn-primary sa-btn-sm"><i class="fas fa-check"></i> Done</button>
                                            </div>
                                        </div>

                                        <div class="mk-big-split">
                                            <!-- Left: Complete Large Poster Canvas -->
                                            <div class="mk-big-body">
                                                <div class="mk-poster-stage-big" id="mkPosterStageBig">
                                                    <img id="mkPosterPreviewImgBig" src="<?php echo htmlspecialchars($preview_src); ?>" alt="">
                                                    <div class="mk-footer-bar" id="mkFooterBarBig"></div>
                                                    <div class="mk-drag-badge" data-field="name" id="big_badge_name"><span class="mk-badge-txt">ABSS Model School</span><span class="mk-resize-handle" data-resize="name" title="Drag to resize box width"></span></div>
                                                    <div class="mk-drag-badge" data-field="address" id="big_badge_address"><span class="mk-badge-txt">Main Road, Gaya, Bihar</span><span class="mk-resize-handle" data-resize="address" title="Drag to resize box width"></span></div>
                                                    <div class="mk-drag-badge" data-field="email" id="big_badge_email"><span class="mk-badge-txt">school@abss.in</span><span class="mk-resize-handle" data-resize="email" title="Drag to resize box width"></span></div>
                                                    <div class="mk-drag-badge" data-field="mobile" id="big_badge_mobile"><span class="mk-badge-txt">+91 9876543210</span><span class="mk-resize-handle" data-resize="mobile" title="Drag to resize box width"></span></div>
                                                </div>
                                            </div>

                                            <!-- Right: All Editing Options Sidebar -->
                                            <div class="mk-big-sidebar">
                                                <div style="font-size:0.78rem; font-weight:800; color:#0f172a; text-transform:uppercase; letter-spacing:0.4px; margin-bottom:8px;">
                                                    <i class="fas fa-sliders" style="color:#7c3aed;"></i> Field Controls
                                                </div>
                                                <div class="mk-coord-grid">
                                                    <?php foreach ($field_meta as $fk => $fm):
                                                        $f_col = (string)($active_cfg[$fk . '_color'] ?? ($active_cfg['text_color'] ?? '#ffffff'));
                                                        $f_aln = (string)($active_cfg[$fk . '_align'] ?? $fm['align']);
                                                        $f_fs  = (int)($active_cfg[$fk . '_fs'] ?? $fm['fs']);
                                                    ?>
                                                        <div class="mk-coord-box" data-box-field="<?php echo $fk; ?>" onclick="selectPosterField('<?php echo $fk; ?>')">
                                                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                                                <label style="display:flex;align-items:center;gap:5px;text-transform:none;margin:0;cursor:pointer;">
                                                                    <input type="checkbox" name="show_<?php echo $fk; ?>" id="chk_<?php echo $fk; ?>" value="1" <?php echo !empty($active_cfg['show_' . $fk]) ? 'checked' : ''; ?>> <?php echo $fm['label']; ?>
                                                                </label>
                                                                <input type="color" name="<?php echo $fk; ?>_color" id="in_<?php echo $fk; ?>_color" value="<?php echo htmlspecialchars($f_col); ?>" style="width:26px;height:20px;border:1px solid #cbd5e1;border-radius:4px;padding:0;cursor:pointer;" title="Field Text Color">
                                                            </div>
                                                            <div class="mk-mini-row">
                                                                <div>X%<input type="number" step="0.5" name="<?php echo $fk; ?>_x" id="in_<?php echo $fk; ?>_x" min="2" max="98" value="<?php echo (float)($active_cfg[$fk . '_x'] ?? $fm['x']); ?>"></div>
                                                                <div>Y%<input type="number" step="0.5" name="<?php echo $fk; ?>_y" id="in_<?php echo $fk; ?>_y" min="2" max="98" value="<?php echo (float)($active_cfg[$fk . '_y'] ?? $fm['y']); ?>"></div>
                                                                <div>W%<input type="number" step="1" name="<?php echo $fk; ?>_w" id="in_<?php echo $fk; ?>_w" min="10" max="98" value="<?php echo (int)($active_cfg[$fk . '_w'] ?? $fm['w']); ?>"></div>
                                                            </div>
                                                            <div style="display:grid; grid-template-columns:1fr 1fr; gap:5px; margin-top:4px;">
                                                                <div>Size<input type="number" name="<?php echo $fk; ?>_fs" id="in_<?php echo $fk; ?>_fs" min="8" max="60" value="<?php echo $f_fs; ?>"></div>
                                                                <div>Align
                                                                    <select name="<?php echo $fk; ?>_align" id="in_<?php echo $fk; ?>_align">
                                                                        <option value="left" <?php echo $f_aln === 'left' ? 'selected' : ''; ?>>Left</option>
                                                                        <option value="center" <?php echo $f_aln === 'center' ? 'selected' : ''; ?>>Center</option>
                                                                        <option value="right" <?php echo $f_aln === 'right' ? 'selected' : ''; ?>>Right</option>
                                                                    </select>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>

                                                <div style="font-size:0.78rem; font-weight:800; color:#0f172a; text-transform:uppercase; letter-spacing:0.4px; margin:12px 0 8px;">
                                                    <i class="fas fa-font" style="color:#7c3aed;"></i> Typography &amp; Style
                                                </div>
                                                <div style="display:grid; grid-template-columns:1fr; gap:8px; margin-bottom:8px;">
                                                    <div class="fg" style="margin-bottom:0;">
                                                        <label>Poster Font Family</label>
                                                        <?php
                                                        $font_opts = ['Plus Jakarta Sans', 'Poppins', 'Montserrat', 'Playfair Display', 'Merriweather', 'Bebas Neue', 'Oswald', 'Roboto Slab'];
                                                        $sel_font = (string)($active_cfg['font_family'] ?? 'Plus Jakarta Sans');
                                                        ?>
                                                        <select name="font_family" id="in_font_family">
                                                            <?php foreach ($font_opts as $fo): ?>
                                                                <option value="<?php echo htmlspecialchars($fo); ?>" <?php echo $sel_font === $fo ? 'selected' : ''; ?>><?php echo htmlspecialchars($fo); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                    <div class="fg" style="margin-bottom:0;">
                                                        <label>Font Weight &amp; Case</label>
                                                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px;">
                                                            <?php $sel_wt = (string)($active_cfg['font_weight'] ?? '800'); ?>
                                                            <select name="font_weight" id="in_font_weight">
                                                                <option value="500" <?php echo $sel_wt === '500' ? 'selected' : ''; ?>>Medium</option>
                                                                <option value="600" <?php echo $sel_wt === '600' ? 'selected' : ''; ?>>SemiBold</option>
                                                                <option value="700" <?php echo $sel_wt === '700' ? 'selected' : ''; ?>>Bold</option>
                                                                <option value="800" <?php echo $sel_wt === '800' ? 'selected' : ''; ?>>ExtraBold</option>
                                                                <option value="900" <?php echo $sel_wt === '900' ? 'selected' : ''; ?>>Black</option>
                                                            </select>
                                                            <?php $sel_tf = (string)($active_cfg['text_transform'] ?? 'none'); ?>
                                                            <select name="text_transform" id="in_text_transform">
                                                                <option value="none" <?php echo $sel_tf === 'none' ? 'selected' : ''; ?>>Normal</option>
                                                                <option value="uppercase" <?php echo $sel_tf === 'uppercase' ? 'selected' : ''; ?>>UPPER</option>
                                                                <option value="capitalize" <?php echo $sel_tf === 'capitalize' ? 'selected' : ''; ?>>Title</option>
                                                            </select>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; align-items:end; margin-bottom:8px;">
                                                    <div class="fg" style="margin-bottom:0;">
                                                        <label>Default Size</label>
                                                        <input type="number" name="font_size" id="in_font_size" min="10" max="48" value="<?php echo (int)$active_cfg['font_size']; ?>">
                                                    </div>
                                                    <div class="fg" style="margin-bottom:0;">
                                                        <label>Letter Space</label>
                                                        <input type="number" name="letter_spacing" id="in_letter_spacing" min="0" max="6" value="<?php echo (int)($active_cfg['letter_spacing'] ?? 0); ?>">
                                                    </div>
                                                    <div class="fg" style="margin-bottom:0;">
                                                        <label>Pill Radius</label>
                                                        <input type="number" name="border_radius" id="in_border_radius" min="0" max="24" value="<?php echo (int)($active_cfg['border_radius'] ?? 6); ?>">
                                                    </div>
                                                </div>

                                                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; align-items:end; margin-bottom:8px;">
                                                    <div class="fg" style="margin-bottom:0;">
                                                        <label>Default Color</label>
                                                        <input type="color" name="text_color" id="in_text_color" value="<?php echo htmlspecialchars($active_cfg['text_color']); ?>" style="width:100%; height:34px; border-radius:8px; border:1px solid #cbd5e1; padding:2px;">
                                                    </div>
                                                    <div class="fg" style="margin-bottom:0;">
                                                        <label style="display:flex;align-items:center;gap:4px;">
                                                            <input type="checkbox" name="use_bg" id="chk_use_bg" value="1" <?php echo !empty($active_cfg['use_bg']) ? 'checked' : ''; ?>> Pill Bg
                                                        </label>
                                                        <input type="color" name="bg_color" id="in_bg_color" value="<?php echo htmlspecialchars($active_cfg['bg_color']); ?>" style="width:100%; height:34px; border-radius:8px; border:1px solid #cbd5e1; padding:2px;">
                                                    </div>
                                                    <div class="fg" style="margin-bottom:0;">
                                                        <label>Bg Opacity%</label>
                                                        <input type="number" name="bg_opacity" id="in_bg_opacity" min="15" max="100" value="<?php echo (int)($active_cfg['bg_opacity'] ?? 88); ?>">
                                                    </div>
                                                </div>

                                                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:9px; margin-bottom:8px;">
                                                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                                        <label style="display:flex; align-items:center; gap:6px; margin:0; cursor:pointer; color:#0f172a;">
                                                            <input type="checkbox" name="footer_bar" id="chk_footer_bar" value="1" <?php echo !empty($active_cfg['footer_bar']) ? 'checked' : ''; ?>> Full-Width Footer Strip
                                                        </label>
                                                    </div>
                                                    <div style="display:grid; grid-template-columns:1fr 1fr 1fr 1fr; gap:6px; align-items:end;">
                                                        <div>
                                                            <label style="font-size:0.64rem;">Bar Color</label>
                                                            <input type="color" name="footer_bar_color" id="in_footer_bar_color" value="<?php echo htmlspecialchars((string)($active_cfg['footer_bar_color'] ?? '#0f172a')); ?>" style="width:100%; height:30px; border-radius:6px; border:1px solid #cbd5e1; padding:1px;">
                                                        </div>
                                                        <div>
                                                            <label style="font-size:0.64rem;">Accent Line</label>
                                                            <input type="color" name="footer_accent_color" id="in_footer_accent_color" value="<?php echo htmlspecialchars((string)($active_cfg['footer_accent_color'] ?? '#facc15')); ?>" style="width:100%; height:30px; border-radius:6px; border:1px solid #cbd5e1; padding:1px;">
                                                        </div>
                                                        <div>
                                                            <label style="font-size:0.64rem;">Height%</label>
                                                            <input type="number" name="footer_bar_height" id="in_footer_bar_height" min="10" max="42" value="<?php echo (int)($active_cfg['footer_bar_height'] ?? 24); ?>" style="padding:4px 5px; height:30px;">
                                                        </div>
                                                        <div>
                                                            <label style="font-size:0.64rem;">Opacity%</label>
                                                            <input type="number" name="footer_bar_opacity" id="in_footer_bar_opacity" min="25" max="100" value="<?php echo (int)($active_cfg['footer_bar_opacity'] ?? 94); ?>" style="padding:4px 5px; height:30px;">
                                                        </div>
                                                    </div>
                                                </div>

                                                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; align-items:end; margin-bottom:12px;">
                                                    <div class="fg" style="margin-bottom:0;">
                                                        <label>Outline (px)</label>
                                                        <input type="number" step="0.5" name="stroke_width" id="in_stroke_width" min="0" max="4" value="<?php echo (float)($active_cfg['stroke_width'] ?? 0); ?>">
                                                    </div>
                                                    <div class="fg" style="margin-bottom:0;">
                                                        <label>Outline Color</label>
                                                        <input type="color" name="stroke_color" id="in_stroke_color" value="<?php echo htmlspecialchars((string)($active_cfg['stroke_color'] ?? '#000000')); ?>" style="width:100%; height:34px; border-radius:8px; border:1px solid #cbd5e1; padding:2px;">
                                                    </div>
                                                    <div class="fg" style="margin-bottom:0;">
                                                        <label style="display:flex;align-items:center;gap:5px;text-transform:none;height:34px;">
                                                            <input type="checkbox" name="text_shadow" id="chk_text_shadow" value="1" <?php echo !empty($active_cfg['text_shadow']) ? 'checked' : ''; ?>> Shadow
                                                        </label>
                                                    </div>
                                                </div>

                                                <button type="button" onclick="closeBigEditor()" class="sa-btn sa-btn-primary" style="width:100%; justify-content:center;">
                                                    <i class="fas fa-check"></i> Done Editing Poster
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="fg">
                            <label>Description (Optional)</label>
                            <textarea name="description" rows="2" placeholder="Campaign notes or instructions"><?php echo htmlspecialchars((string)($edit_item['description'] ?? '')); ?></textarea>
                        </div>

                        <label style="display:flex; align-items:center; gap:8px; font-size:0.83rem; font-weight:700; margin-bottom:14px; cursor:pointer;">
                            <input type="checkbox" name="is_active" value="1" <?php echo (!$is_editing || !empty($edit_item['is_active'])) ? 'checked' : ''; ?>> Active (Visible to all schools)
                        </label>

                        <div style="display:flex; gap:8px;">
                            <button type="submit" name="save_marketing_resource" class="sa-btn sa-btn-primary" style="flex:1; justify-content:center;">
                                <i class="fas <?php echo $is_editing ? 'fa-save' : 'fa-share-nodes'; ?>"></i> <?php echo $is_editing ? 'Update Resource' : 'Share to Schools'; ?>
                            </button>
                            <?php if ($is_editing): ?>
                                <a href="<?php echo htmlspecialchars(basename($_SERVER['PHP_SELF'], '.php')); ?>" class="sa-btn sa-btn-outline" style="justify-content:center;">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="panel">
                    <h3 style="margin:0 0 15px; color:#0f172a;">Shared <?php echo ucfirst($mk_type); ?> Resources (<?php echo count($items); ?>)</h3>
                    <?php if (empty($items)): ?>
                        <div style="text-align:center; padding:36px; color:#94a3b8; font-weight:600;">No items uploaded yet.</div>
                    <?php else: foreach ($items as $it):
                        $file_url = !empty($it['file_path']) ? '../' . ltrim($it['file_path'], '/') : '';
                        $drv_url  = trim((string)($it['drive_link'] ?? ''));
                        $yt_id    = ($mk_type === 'video') ? mk_sa_youtube_id($drv_url) : null;
                    ?>
                        <div class="mk-item">
                            <?php if ($mk_type === 'image' && $file_url !== ''): ?>
                                <div class="mk-thumb">
                                    <img src="<?php echo htmlspecialchars($file_url); ?>" alt="<?php echo htmlspecialchars($it['title']); ?>" loading="lazy">
                                </div>
                            <?php elseif ($mk_type === 'video' && ($yt_id || $file_url !== '')): ?>
                                <div class="mk-yt-box">
                                    <?php if ($yt_id): ?>
                                        <iframe src="https://www.youtube.com/embed/<?php echo htmlspecialchars($yt_id); ?>" title="<?php echo htmlspecialchars($it['title']); ?>" allowfullscreen loading="lazy"></iframe>
                                    <?php else: ?>
                                        <video src="<?php echo htmlspecialchars($file_url); ?>" controls preload="metadata"></video>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <div style="flex:1; min-width:200px;">
                                <div style="display:flex; align-items:center; gap:7px; flex-wrap:wrap;">
                                    <strong style="color:#0f172a;"><?php echo htmlspecialchars($it['title']); ?></strong>
                                    <span class="mk-tag" style="background:#eef2ff; color:#4338ca;"><?php echo htmlspecialchars($it['target_school'] ?: 'All Schools'); ?></span>
                                    <span class="mk-tag" style="background:<?php echo !empty($it['is_active']) ? '#dcfce7;color:#15803d' : '#f1f5f9;color:#64748b'; ?>;">
                                        <?php echo !empty($it['is_active']) ? 'ACTIVE' : 'HIDDEN'; ?>
                                    </span>
                                </div>
                                <?php if (!empty($it['description'])): ?>
                                    <div style="font-size:0.8rem; color:#64748b; margin-top:4px;"><?php echo htmlspecialchars($it['description']); ?></div>
                                <?php endif; ?>
                                <?php if ($mk_type === 'audio' && $file_url !== ''): ?>
                                    <audio controls preload="metadata" style="width:100%; margin-top:10px; height:36px;">
                                        <source src="<?php echo htmlspecialchars($file_url); ?>">
                                    </audio>
                                <?php endif; ?>
                            </div>

                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                <?php if ($mk_type === 'image' && $file_url !== ''):
                                    $it_cfg = mk_default_poster_config();
                                    if (!empty($it['poster_config'])) {
                                        $it_dec = json_decode((string)$it['poster_config'], true);
                                        if (is_array($it_dec)) $it_cfg = array_merge($it_cfg, $it_dec);
                                    }
                                ?>
                                    <button type="button" class="sa-btn sa-btn-primary sa-btn-sm" onclick='openSaBranchPreview(<?php echo json_encode($file_url); ?>, <?php echo json_encode($it_cfg); ?>, <?php echo json_encode($it["title"]); ?>)'>
                                        <i class="fas fa-eye"></i> Preview
                                    </button>
                                <?php endif; ?>
                                <a href="?edit=<?php echo (int)$it['id']; ?>" class="sa-btn sa-btn-outline sa-btn-sm"><i class="fas fa-pen"></i> Edit</a>
                                <?php if ($drv_url !== ''): ?>
                                    <a href="<?php echo htmlspecialchars($drv_url); ?>" target="_blank" rel="noopener noreferrer" class="sa-btn sa-btn-outline sa-btn-sm"><i class="fab fa-google-drive"></i> Drive</a>
                                <?php elseif ($file_url !== ''): ?>
                                    <a href="<?php echo htmlspecialchars($file_url); ?>" target="_blank" class="sa-btn sa-btn-outline sa-btn-sm">Open</a>
                                <?php endif; ?>
                                <a href="?toggle=<?php echo (int)$it['id']; ?>&token=<?php echo urlencode(get_csrf_token()); ?>" class="sa-btn sa-btn-outline sa-btn-sm"><?php echo !empty($it['is_active']) ? 'Hide' : 'Show'; ?></a>
                                <a href="?delete=<?php echo (int)$it['id']; ?>&token=<?php echo urlencode(get_csrf_token()); ?>" onclick="return confirm('Delete this marketing resource?');" style="padding:5px 10px; border-radius:8px; background:#fee2e2; color:#dc2626; font-size:0.76rem; font-weight:800; text-decoration:none;">Delete</a>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </main>
    </div>

    <?php if ($mk_type === 'image'): ?>
    <script>
        function closeBigEditor() {
            var m = document.getElementById('mkBigEditorModal');
            if (m) m.classList.remove('open');
        }
        (function() {
            var stageBig = document.getElementById('mkPosterStageBig');
            var fileIn = document.getElementById('mkFileInput');
            var previewImgBig = document.getElementById('mkPosterPreviewImgBig');
            var statusTxt = document.getElementById('mkEditorStatusTxt');
            var btnBig = document.getElementById('btnOpenBigEditor');
            var bigModal = document.getElementById('mkBigEditorModal');
            if (!stageBig || !bigModal) return;

            function openFullVisualEditor() {
                if (!previewImgBig || !previewImgBig.getAttribute('src')) {
                    alert('Please select or upload a poster image first.');
                    return;
                }
                bigModal.classList.add('open');
                syncBadges();
                setTimeout(syncBadges, 60);
            }

            if (fileIn) {
                fileIn.addEventListener('change', function() {
                    if (this.files && this.files[0]) {
                        var fName = this.files[0].name;
                        var r = new FileReader();
                        r.onload = function(ev) {
                            previewImgBig.onload = function() {
                                syncBadges();
                            };
                            previewImgBig.src = ev.target.result;
                            if (statusTxt) statusTxt.textContent = 'Loaded "' + fName + '" — click "Open Large Visual Editor" anytime to re-adjust.';
                            openFullVisualEditor();
                        };
                        r.readAsDataURL(this.files[0]);
                    }
                });
            }
            if (previewImgBig) {
                previewImgBig.addEventListener('load', syncBadges);
            }
            if (btnBig) {
                btnBig.addEventListener('click', openFullVisualEditor);
            }

            var _measureCtx = document.createElement('canvas').getContext('2d');
            function formatPosterTxt(txt, tf) {
                if (tf === 'uppercase') return txt.toUpperCase();
                if (tf === 'capitalize') return txt.replace(/\b\w/g, function(c) { return c.toUpperCase(); });
                return txt;
            }
            function fitFontToBox(rawTxt, fontFam, fontWt, txtTf, lSpacePx, targetFs, boxW) {
                var txt = formatPosterTxt(rawTxt, txtTf);
                var fs = targetFs;
                var availW = Math.max(12, boxW - (fs * 1.2));
                _measureCtx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
                var w = _measureCtx.measureText(txt).width + Math.max(0, txt.length - 1) * lSpacePx;
                if (w > availW && w > 0) {
                    fs = Math.max(6, fs * (availW / w));
                    _measureCtx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
                    w = _measureCtx.measureText(txt).width + Math.max(0, txt.length - 1) * lSpacePx;
                    availW = Math.max(12, boxW - (fs * 1.2));
                    if (w > availW && w > 0) fs = Math.max(5.5, fs * (availW / w));
                }
                return fs;
            }

            var activeField = 'name';
            var fieldNames = { name: 'School Name', address: 'Address', email: 'Email', mobile: 'Mobile' };
            window.selectPosterField = function(f) {
                activeField = f;
                document.querySelectorAll('.mk-coord-box').forEach(function(el) {
                    el.classList.toggle('mk-box-active', el.getAttribute('data-box-field') === f);
                });
                document.querySelectorAll('.mk-drag-badge').forEach(function(b) {
                    b.classList.toggle('mk-selected', b.getAttribute('data-field') === f);
                });
                var lbl = document.getElementById('bigActiveFieldLabel');
                if (lbl) lbl.textContent = 'Selected: ' + (fieldNames[f] || f);
            };
            window.nudgeActiveField = function(dx, dy) {
                var xEl = document.getElementById('in_' + activeField + '_x');
                var yEl = document.getElementById('in_' + activeField + '_y');
                if (xEl) xEl.value = Math.max(2, Math.min(98, (parseFloat(xEl.value || '50') + dx))).toFixed(1);
                if (yEl) yEl.value = Math.max(2, Math.min(98, (parseFloat(yEl.value || '50') + dy))).toFixed(1);
                syncBadges();
            };
            window.centerActiveFieldX = function() {
                var xEl = document.getElementById('in_' + activeField + '_x');
                if (xEl) xEl.value = 50;
                syncBadges();
            };

            var btnCenterX = document.getElementById('btnCenterActiveX');
            if (btnCenterX) btnCenterX.addEventListener('click', window.centerActiveFieldX);

            function hexToRgba(hex, opPct) {
                var h = (hex || '#0f172a').replace('#', '');
                if (h.length !== 6) return 'rgba(15,23,42,0.92)';
                var r = parseInt(h.substr(0,2), 16), g = parseInt(h.substr(2,2), 16), b = parseInt(h.substr(4,2), 16);
                return 'rgba(' + r + ',' + g + ',' + b + ',' + (Math.max(15, Math.min(100, opPct)) / 100) + ')';
            }

            var fields = [
                { key: 'name', ratio: 1.0, sample: 'ABSS Model School' },
                { key: 'address', ratio: 0.78, sample: 'Main Road, Gaya, Bihar' },
                { key: 'email', ratio: 0.82, sample: 'school@abss.in' },
                { key: 'mobile', ratio: 0.82, sample: '+91 9876543210' }
            ];
            function renderFooterBar(barEl, stageW) {
                if (!barEl) return;
                var show = document.getElementById('chk_footer_bar').checked;
                if (!show) { barEl.style.display = 'none'; return; }
                var col = document.getElementById('in_footer_bar_color').value || '#0f172a';
                var acc = document.getElementById('in_footer_accent_color').value || '#facc15';
                var ht  = Math.max(10, Math.min(42, parseFloat(document.getElementById('in_footer_bar_height').value || '22')));
                var op  = parseInt(document.getElementById('in_footer_bar_opacity').value || '94', 10);
                var linePx = Math.max(2, Math.round(3.5 * (stageW / 420)));
                barEl.style.display = 'block';
                barEl.style.height = ht + '%';
                barEl.style.background = hexToRgba(col, op);
                barEl.style.borderTop = linePx + 'px solid ' + acc;
            }
            function renderStageBadges(targetStage, prefix, footerBarId) {
                if (!targetStage) return;
                var stageW = targetStage.clientWidth || 360;
                renderFooterBar(document.getElementById(footerBarId), stageW);
                var fontFam = document.getElementById('in_font_family').value || 'Plus Jakarta Sans';
                var fontWt  = document.getElementById('in_font_weight').value || '800';
                var txtTf   = document.getElementById('in_text_transform').value || 'none';
                var lSpace  = parseInt(document.getElementById('in_letter_spacing').value || '0', 10);
                var bRad    = parseInt(document.getElementById('in_border_radius').value || '6', 10);
                var bc      = document.getElementById('in_bg_color').value || '#0f172a';
                var bgOp    = parseInt(document.getElementById('in_bg_opacity').value || '88', 10);
                var useBg   = document.getElementById('chk_use_bg').checked;
                var useShad = document.getElementById('chk_text_shadow').checked;
                var stW     = parseFloat(document.getElementById('in_stroke_width').value || '0');
                var stCol   = document.getElementById('in_stroke_color').value || '#000000';
                var lSpaceScaled = lSpace * (stageW / 420);

                fields.forEach(function(item) {
                    var f = item.key;
                    var badge = document.getElementById(prefix + f);
                    var chk = document.getElementById('chk_' + f);
                    var xIn = document.getElementById('in_' + f + '_x');
                    var yIn = document.getElementById('in_' + f + '_y');
                    var wIn = document.getElementById('in_' + f + '_w');
                    var fsIn = document.getElementById('in_' + f + '_fs');
                    var colIn = document.getElementById('in_' + f + '_color');
                    var alnIn = document.getElementById('in_' + f + '_align');
                    if (!badge || !chk || !xIn || !yIn) return;
                    badge.style.display = chk.checked ? 'flex' : 'none';
                    if (!chk.checked) return;

                    var wPct = wIn ? Math.max(10, Math.min(98, parseFloat(wIn.value || '50'))) : 50;
                    var boxW = (wPct / 100) * stageW;
                    var fieldFs = fsIn ? parseInt(fsIn.value || '16', 10) : 16;
                    var targetFs = Math.max(6, fieldFs * (stageW / 420));
                    var fittedFs = fitFontToBox(item.sample, fontFam, fontWt, txtTf, lSpaceScaled, targetFs, boxW);

                    badge.style.left = Math.max(2, Math.min(98, parseFloat(xIn.value || '50'))) + '%';
                    badge.style.top  = Math.max(2, Math.min(98, parseFloat(yIn.value || '50'))) + '%';
                    badge.style.width = boxW + 'px';
                    badge.style.fontFamily = '"' + fontFam + '", sans-serif';
                    badge.style.fontWeight = fontWt;
                    badge.style.textTransform = txtTf;
                    badge.style.letterSpacing = lSpaceScaled + 'px';
                    badge.style.borderRadius = (bRad * (stageW / 420)) + 'px';
                    badge.style.color = colIn ? colIn.value : '#ffffff';
                    badge.style.textAlign = alnIn ? alnIn.value : 'center';
                    badge.style.background = useBg ? hexToRgba(bc, bgOp) : 'transparent';
                    badge.style.textShadow = useShad ? '0 2px 6px rgba(0,0,0,0.65)' : 'none';
                    badge.style.webkitTextStroke = stW > 0 ? ((stW * (stageW / 420)) + 'px ' + stCol) : '';
                    badge.style.fontSize = fittedFs + 'px';
                });
            }

            function syncBadges() {
                if (bigModal && bigModal.classList.contains('open')) {
                    renderStageBadges(stageBig, 'big_badge_', 'mkFooterBarBig');
                }
            }

            ['chk_name','chk_address','chk_email','chk_mobile',
             'in_name_x','in_name_y','in_name_w','in_name_fs','in_name_color','in_name_align',
             'in_address_x','in_address_y','in_address_w','in_address_fs','in_address_color','in_address_align',
             'in_email_x','in_email_y','in_email_w','in_email_fs','in_email_color','in_email_align',
             'in_mobile_x','in_mobile_y','in_mobile_w','in_mobile_fs','in_mobile_color','in_mobile_align',
             'in_font_size','in_font_family','in_font_weight','in_text_transform','in_letter_spacing','in_border_radius',
             'in_text_color','in_bg_color','in_bg_opacity','chk_use_bg','chk_text_shadow','in_stroke_width','in_stroke_color',
             'chk_footer_bar','in_footer_bar_color','in_footer_bar_opacity','in_footer_bar_height','in_footer_accent_color'].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.addEventListener('input', syncBadges);
                if (el) el.addEventListener('change', syncBadges);
            });
            window.addEventListener('resize', syncBadges);

            var dragging = null;
            var resizing = null;
            var activeStage = null;
            function bindDrag(container) {
                if (!container) return;
                container.querySelectorAll('.mk-resize-handle').forEach(function(h) {
                    h.addEventListener('mousedown', function(e) {
                        resizing = h.getAttribute('data-resize');
                        selectPosterField(resizing);
                        activeStage = container;
                        e.stopPropagation();
                        e.preventDefault();
                    });
                    h.addEventListener('touchstart', function(e) {
                        resizing = h.getAttribute('data-resize');
                        selectPosterField(resizing);
                        activeStage = container;
                        e.stopPropagation();
                    }, { passive: true });
                });
                container.querySelectorAll('.mk-drag-badge').forEach(function(b) {
                    b.addEventListener('mousedown', function(e) {
                        if (e.target && e.target.classList.contains('mk-resize-handle')) return;
                        dragging = b.getAttribute('data-field');
                        selectPosterField(dragging);
                        activeStage = container;
                        e.preventDefault();
                    });
                    b.addEventListener('touchstart', function(e) {
                        if (e.target && e.target.classList.contains('mk-resize-handle')) return;
                        dragging = b.getAttribute('data-field');
                        selectPosterField(dragging);
                        activeStage = container;
                    }, { passive: true });
                });
            }
            bindDrag(stageBig);

            function moveTo(clientX, clientY) {
                if ((!dragging && !resizing) || !activeStage) return;
                var rect = activeStage.getBoundingClientRect();
                if (resizing) {
                    var cx = parseFloat(document.getElementById('in_' + resizing + '_x').value || '50');
                    var rightPct = ((clientX - rect.left) / rect.width) * 100;
                    var newW = Math.round(Math.abs(rightPct - cx) * 2);
                    newW = Math.max(10, Math.min(98, newW));
                    document.getElementById('in_' + resizing + '_w').value = newW;
                    syncBadges();
                    return;
                }
                var px = Math.round(((clientX - rect.left) / rect.width) * 200) / 2;
                var py = Math.round(((clientY - rect.top) / rect.height) * 200) / 2;
                px = Math.max(2, Math.min(98, px));
                py = Math.max(2, Math.min(98, py));
                document.getElementById('in_' + dragging + '_x').value = px;
                document.getElementById('in_' + dragging + '_y').value = py;
                syncBadges();
            }

            window.addEventListener('mousemove', function(e) { if (dragging || resizing) moveTo(e.clientX, e.clientY); });
            window.addEventListener('mouseup', function() { dragging = null; resizing = null; activeStage = null; });
            window.addEventListener('touchmove', function(e) {
                if ((dragging || resizing) && e.touches[0]) moveTo(e.touches[0].clientX, e.touches[0].clientY);
            }, { passive: true });
            window.addEventListener('touchend', function() { dragging = null; resizing = null; activeStage = null; });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') { closeBigEditor(); closeSaBranchPreview(); }
            });

            if (document.fonts && document.fonts.ready) {
                document.fonts.ready.then(syncBadges);
            }
            selectPosterField('name');
            syncBadges();
        })();
    </script>

    <!-- Branch Personalized Poster Preview Modal -->
    <div id="mkBranchPreviewModal" class="mk-big-modal" onclick="if(event.target === this) closeSaBranchPreview();">
        <div class="mk-big-box" style="max-width: 980px; height: auto; max-height: 94vh;">
            <div class="mk-big-head" style="flex-wrap:wrap;">
                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                    <strong id="bpModalTitle" style="font-size:0.98rem; color:#0f172a;"><i class="fas fa-eye" style="color:#7c3aed;"></i> Preview with Branch</strong>
                    <select id="bpBranchSelect" onchange="renderSaBranchPreview()" style="padding:6px 10px; border:1.5px solid #cbd5e1; border-radius:8px; font-size:0.82rem; font-weight:700; color:#0f172a; background:#f8fafc; max-width:340px;">
                        <?php foreach ($preview_branches as $idx => $pb): ?>
                            <option value="<?php echo $idx; ?>"><?php echo htmlspecialchars($pb['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display:flex; align-items:center; gap:8px;">
                    <button type="button" onclick="downloadSaBranchPoster()" class="sa-btn sa-btn-primary sa-btn-sm"><i class="fas fa-download"></i> Download PNG</button>
                    <button type="button" onclick="closeSaBranchPreview()" class="sa-btn sa-btn-outline sa-btn-sm"><i class="fas fa-times"></i> Close</button>
                </div>
            </div>
            <div class="mk-big-body" style="max-height: calc(94vh - 68px); min-height: 360px;">
                <div id="bpPosterStage" style="position:relative; display:inline-block; max-width:100%; line-height:0;">
                    <img id="bpModalImg" src="" alt="Branch Preview" style="max-width:100%; max-height:78vh; display:block; border-radius:8px;">
                    <div id="bpFooterBar" style="position:absolute; left:0; right:0; bottom:0; pointer-events:none; z-index:1; box-sizing:border-box;"></div>
                    <span id="bpTagName" style="position:absolute; transform:translate(-50%,-50%); white-space:nowrap; pointer-events:none; z-index:2; line-height:1.2;"></span>
                    <span id="bpTagAddress" style="position:absolute; transform:translate(-50%,-50%); white-space:nowrap; pointer-events:none; z-index:2; line-height:1.2;"></span>
                    <span id="bpTagEmail" style="position:absolute; transform:translate(-50%,-50%); white-space:nowrap; pointer-events:none; z-index:2; line-height:1.2;"></span>
                    <span id="bpTagMobile" style="position:absolute; transform:translate(-50%,-50%); white-space:nowrap; pointer-events:none; z-index:2; line-height:1.2;"></span>
                </div>
            </div>
        </div>
    </div>

    <script>
        var SA_PREVIEW_BRANCHES = <?php echo json_encode($preview_branches); ?>;
        var _bpState = { src: '', cfg: null, title: '' };
        var _bpMeasureCtx = document.createElement('canvas').getContext('2d');

        function bpHexToRgba(hex, opPct) {
            var h = (hex || '#0f172a').replace('#', '');
            if (h.length !== 6) return 'rgba(15,23,42,0.92)';
            var r = parseInt(h.substr(0,2), 16), g = parseInt(h.substr(2,2), 16), b = parseInt(h.substr(4,2), 16);
            return 'rgba(' + r + ',' + g + ',' + b + ',' + (Math.max(15, Math.min(100, opPct !== undefined ? opPct : 92)) / 100) + ')';
        }
        function bpFmt(txt, tf) {
            if (tf === 'uppercase') return txt.toUpperCase();
            if (tf === 'capitalize') return txt.replace(/\b\w/g, function(c) { return c.toUpperCase(); });
            return txt;
        }
        function bpFitFs(rawTxt, fontFam, fontWt, txtTf, lSpacePx, targetFs, boxW) {
            var txt = bpFmt(rawTxt, txtTf);
            var fs = targetFs;
            var availW = Math.max(10, boxW - (fs * 1.2));
            _bpMeasureCtx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
            var w = _bpMeasureCtx.measureText(txt).width + Math.max(0, txt.length - 1) * lSpacePx;
            if (w > availW && w > 0) {
                fs = Math.max(5, fs * (availW / w));
                _bpMeasureCtx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
                w = _bpMeasureCtx.measureText(txt).width + Math.max(0, txt.length - 1) * lSpacePx;
                availW = Math.max(10, boxW - (fs * 1.2));
                if (w > availW && w > 0) fs = Math.max(4.5, fs * (availW / w));
            }
            return fs;
        }

        function openSaBranchPreview(src, cfg, title) {
            _bpState = { src: src, cfg: cfg || {}, title: title || 'Poster' };
            document.getElementById('bpModalTitle').innerHTML = '<i class="fas fa-eye" style="color:#7c3aed;"></i> ' + (title ? String(title).replace(/[<>&]/g, '') : 'Poster Preview');
            var img = document.getElementById('bpModalImg');
            img.onload = function() { renderSaBranchPreview(); };
            img.src = src;
            document.getElementById('mkBranchPreviewModal').classList.add('open');
            renderSaBranchPreview();
            setTimeout(renderSaBranchPreview, 60);
        }

        function closeSaBranchPreview() {
            var m = document.getElementById('mkBranchPreviewModal');
            if (m) m.classList.remove('open');
            var img = document.getElementById('bpModalImg');
            if (img) img.src = '';
        }

        function renderSaBranchPreview() {
            var modal = document.getElementById('mkBranchPreviewModal');
            if (!modal || !modal.classList.contains('open') || !_bpState.cfg) return;
            var stage = document.getElementById('bpPosterStage');
            var stageW = stage.clientWidth;
            if (!stageW) return;

            var selIdx = parseInt(document.getElementById('bpBranchSelect').value || '0', 10);
            var br = SA_PREVIEW_BRANCHES[selIdx] || SA_PREVIEW_BRANCHES[0] || {};
            var cfg = _bpState.cfg;

            var fBar = document.getElementById('bpFooterBar');
            if (cfg.footer_bar) {
                var ht = Math.max(10, Math.min(42, parseFloat(cfg.footer_bar_height || 22)));
                var linePx = Math.max(2, Math.round(3.5 * (stageW / 420)));
                fBar.style.display = 'block';
                fBar.style.height = ht + '%';
                fBar.style.background = bpHexToRgba(cfg.footer_bar_color || '#0f172a', cfg.footer_bar_opacity !== undefined ? cfg.footer_bar_opacity : 94);
                fBar.style.borderTop = linePx + 'px solid ' + (cfg.footer_accent_color || '#facc15');
            } else {
                fBar.style.display = 'none';
            }

            var dFs = cfg.font_size || 18;
            var fontFam = cfg.font_family || 'Plus Jakarta Sans';
            var fontWt  = cfg.font_weight || '800';
            var txtTf   = cfg.text_transform || 'none';
            var lSpacePx = (cfg.letter_spacing || 0) * (stageW / 420);
            var stW      = parseFloat(cfg.stroke_width || 0);
            var stCol    = cfg.stroke_color || '#000000';

            var map = [
                { id: 'bpTagName',    show: cfg.show_name,    text: br.name || '',    x: cfg.name_x,    y: cfg.name_y,    w: cfg.name_w || 84,    fs: cfg.name_fs || dFs,             col: cfg.name_color || cfg.text_color,    align: cfg.name_align || 'center' },
                { id: 'bpTagAddress', show: cfg.show_address, text: br.address || '', x: cfg.address_x, y: cfg.address_y, w: cfg.address_w || 84, fs: cfg.address_fs || (dFs * 0.78), col: cfg.address_color || cfg.text_color, align: cfg.address_align || 'center' },
                { id: 'bpTagEmail',   show: cfg.show_email,   text: br.email || '',   x: cfg.email_x,   y: cfg.email_y,   w: cfg.email_w || 44,   fs: cfg.email_fs || (dFs * 0.82),   col: cfg.email_color || cfg.text_color,   align: cfg.email_align || 'left' },
                { id: 'bpTagMobile',  show: cfg.show_mobile,  text: br.mobile || '',  x: cfg.mobile_x,  y: cfg.mobile_y,  w: cfg.mobile_w || 36,  fs: cfg.mobile_fs || (dFs * 0.82),  col: cfg.mobile_color || cfg.text_color,  align: cfg.mobile_align || 'right' }
            ];

            map.forEach(function(m) {
                var el = document.getElementById(m.id);
                if (!el) return;
                if (!m.show || !m.text) { el.style.display = 'none'; return; }
                var boxW = (Math.max(10, Math.min(98, m.w)) / 100) * stageW;
                var targetFs = Math.max(5, m.fs * (stageW / 420));
                var fittedFs = bpFitFs(m.text, fontFam, fontWt, txtTf, lSpacePx, targetFs, boxW);

                el.style.display = 'block';
                el.textContent = m.text;
                el.style.left = m.x + '%';
                el.style.top  = m.y + '%';
                el.style.width = boxW + 'px';
                el.style.maxWidth = boxW + 'px';
                el.style.overflow = 'hidden';
                el.style.textAlign = m.align;
                el.style.boxSizing = 'border-box';
                el.style.fontFamily = '"' + fontFam + '", sans-serif';
                el.style.fontWeight = fontWt;
                el.style.textTransform = txtTf;
                el.style.letterSpacing = lSpacePx + 'px';
                el.style.color = m.col || '#ffffff';
                el.style.background = cfg.use_bg ? bpHexToRgba(cfg.bg_color, cfg.bg_opacity) : 'transparent';
                el.style.textShadow = cfg.text_shadow ? '0 2px 6px rgba(0,0,0,0.65)' : 'none';
                el.style.webkitTextStroke = stW > 0 ? ((stW * (stageW / 420)) + 'px ' + stCol) : '';
                el.style.padding = '0.25em 0.55em';
                el.style.borderRadius = ((cfg.border_radius !== undefined ? cfg.border_radius : 6) * (stageW / 420)) + 'px';
                el.style.fontSize = fittedFs + 'px';
            });
        }

        async function downloadSaBranchPoster() {
            if (!_bpState.src || !_bpState.cfg) return;
            if (document.fonts && document.fonts.ready) {
                try { await document.fonts.ready; } catch (e) {}
            }
            var selIdx = parseInt(document.getElementById('bpBranchSelect').value || '0', 10);
            var br = SA_PREVIEW_BRANCHES[selIdx] || SA_PREVIEW_BRANCHES[0] || {};
            var cfg = _bpState.cfg;

            var img = new Image();
            img.crossOrigin = 'anonymous';
            img.onerror = function() { alert('Unable to load poster image for download.'); };
            img.onload = function() {
                var canvas = document.createElement('canvas');
                canvas.width = img.naturalWidth || 1080;
                canvas.height = img.naturalHeight || 1350;
                var ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

                if (cfg.footer_bar) {
                    var htPct = Math.max(10, Math.min(42, parseFloat(cfg.footer_bar_height || 22)));
                    var barH = (htPct / 100) * canvas.height;
                    var barY = canvas.height - barH;
                    ctx.fillStyle = bpHexToRgba(cfg.footer_bar_color || '#0f172a', cfg.footer_bar_opacity !== undefined ? cfg.footer_bar_opacity : 94);
                    ctx.fillRect(0, barY, canvas.width, barH);
                    var lineH = Math.max(3, Math.round(3.5 * (canvas.width / 420)));
                    ctx.fillStyle = cfg.footer_accent_color || '#facc15';
                    ctx.fillRect(0, barY, canvas.width, lineH);
                }

                var dFs = cfg.font_size || 18;
                var fontFam = cfg.font_family || 'Plus Jakarta Sans';
                var fontWt  = cfg.font_weight || '800';
                var txtTf   = cfg.text_transform || 'none';
                var rScale  = (cfg.border_radius !== undefined ? cfg.border_radius : 6) * (canvas.width / 420);

                function drawOne(show, rawText, xPct, yPct, wPct, fieldFs, fieldCol, fieldAlign) {
                    if (!show || !rawText) return;
                    var fs = Math.max(10, fieldFs * (canvas.width / 420));
                    var text = bpFmt(rawText, txtTf);
                    var maxBoxW = (Math.max(10, Math.min(98, wPct || 50)) / 100) * canvas.width;
                    ctx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
                    var mw = ctx.measureText(text).width;
                    var padX = fs * 0.55;
                    if ((mw + padX * 2) > maxBoxW && mw > 0) {
                        fs = Math.max(10, Math.floor(fs * Math.max(0.28, maxBoxW / (mw + padX * 2))));
                        ctx.font = fontWt + ' ' + fs + 'px "' + fontFam + '", sans-serif';
                        padX = fs * 0.55;
                    }
                    var cx = (xPct / 100) * canvas.width;
                    var cy = (yPct / 100) * canvas.height;
                    var padY = fs * 0.38;
                    if (cfg.use_bg) {
                        var bw = maxBoxW, bh = fs + padY * 2;
                        ctx.fillStyle = bpHexToRgba(cfg.bg_color, cfg.bg_opacity);
                        ctx.beginPath();
                        if (ctx.roundRect) ctx.roundRect(cx - bw / 2, cy - bh / 2, bw, bh, Math.round(rScale));
                        else ctx.rect(cx - bw / 2, cy - bh / 2, bw, bh);
                        ctx.fill();
                    }
                    if (cfg.text_shadow) {
                        ctx.shadowColor = 'rgba(0,0,0,0.65)';
                        ctx.shadowBlur = Math.max(4, fs * 0.25);
                        ctx.shadowOffsetY = Math.max(1, fs * 0.08);
                    } else {
                        ctx.shadowColor = 'transparent'; ctx.shadowBlur = 0; ctx.shadowOffsetY = 0;
                    }
                    var aln = fieldAlign || 'center';
                    ctx.textAlign = aln; ctx.textBaseline = 'middle';
                    var drawX = cx;
                    if (aln === 'left') drawX = cx - (maxBoxW / 2) + padX;
                    if (aln === 'right') drawX = cx + (maxBoxW / 2) - padX;
                    var stW = parseFloat(cfg.stroke_width || 0) * (canvas.width / 420);
                    if (stW > 0) {
                        ctx.lineWidth = stW * 2; ctx.strokeStyle = cfg.stroke_color || '#000000'; ctx.lineJoin = 'round';
                        ctx.strokeText(text, drawX, cy, maxBoxW - padX * 1.5);
                    }
                    ctx.fillStyle = fieldCol || cfg.text_color || '#ffffff';
                    ctx.fillText(text, drawX, cy, maxBoxW - padX * 1.5);
                }

                drawOne(cfg.show_name, br.name, cfg.name_x, cfg.name_y, cfg.name_w || 84, cfg.name_fs || dFs, cfg.name_color, cfg.name_align);
                drawOne(cfg.show_address, br.address, cfg.address_x || 50, cfg.address_y || 84, cfg.address_w || 84, cfg.address_fs || (dFs * 0.78), cfg.address_color, cfg.address_align);
                drawOne(cfg.show_email, br.email, cfg.email_x, cfg.email_y, cfg.email_w || 44, cfg.email_fs || (dFs * 0.82), cfg.email_color, cfg.email_align);
                drawOne(cfg.show_mobile, br.mobile, cfg.mobile_x, cfg.mobile_y, cfg.mobile_w || 36, cfg.mobile_fs || (dFs * 0.82), cfg.mobile_color, cfg.mobile_align);

                var slug = ((_bpState.title || 'poster') + '-' + (br.name || 'branch')).toLowerCase().replace(/[^a-z0-9]+/g, '-');
                var a = document.createElement('a');
                a.download = slug + '.png';
                a.href = canvas.toDataURL('image/png');
                a.click();
            };
            img.src = _bpState.src;
        }
        window.addEventListener('resize', renderSaBranchPreview);
    </script>
    <?php endif; ?>
</body>
</html>
