<?php
// admin/offline_exams.php — Branch Panel Library of Offline Exam PDFs uploaded by Super Admin
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/exam_helper.php';

ensure_exam_tables($conn);

$base_app_url = defined('APP_URL') ? rtrim(APP_URL, '/') : '/abss';
$filter_group = trim($_GET['group'] ?? 'All');
$search = trim($_GET['q'] ?? '');

$where = ["status = 'active'"];
$params = [];
$types = '';

if ($filter_group !== '' && $filter_group !== 'All' && in_array($filter_group, exam_valid_groups(), true)) {
    $where[] = "(target_group = ? OR target_group = 'All Groups')";
    $params[] = $filter_group;
    $types .= 's';
}
if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = "(title LIKE ? OR subject LIKE ? OR description LIKE ?)";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sss';
}

$sql = "SELECT * FROM offline_exam_papers WHERE " . implode(' AND ', $where) . " ORDER BY COALESCE(exam_date, DATE(created_at)) DESC, id DESC";
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$papers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$total_active = (int)($conn->query("SELECT COUNT(*) AS c FROM offline_exam_papers WHERE status = 'active'")->fetch_assoc()['c'] ?? 0);
$groups = ['All', 'All Groups', 'Group A', 'Group B', 'Group C', 'Group D'];

// Question Bank counts per Group & Subject (Global Pool) for Offline PDF Generator
$qb_matrix = [];
$qb_subjects = [];
$qbr = $conn->query("SELECT target_group, subject, COUNT(*) AS cnt FROM question_bank GROUP BY target_group, subject ORDER BY subject ASC");
if ($qbr) {
    while ($row = $qbr->fetch_assoc()) {
        $g = $row['target_group'];
        $s = $row['subject'];
        $qb_matrix[$g][$s] = (int)$row['cnt'];
        if (!in_array($s, $qb_subjects, true)) $qb_subjects[] = $s;
    }
}
sort($qb_subjects);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Offline Exam PDFs | ABSS Branch Panel</title>
    <?php include __DIR__ . '/includes/head_css.php'; ?>
    <style>
        .oe-hero {
            background: linear-gradient(135deg, #1e1b4b 0%, #312e81 55%, #4f46e5 100%);
            color: #ffffff;
            border-radius: 18px;
            padding: 24px 28px;
            margin-bottom: 22px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            box-shadow: 0 12px 30px rgba(49, 46, 129, 0.22);
        }
        .oe-hero h1 { color: #ffffff !important; margin: 0; font-size: 1.55rem; font-weight: 800; }
        .oe-hero p { color: rgba(255, 255, 255, 0.9) !important; margin: 6px 0 0; font-size: 0.88rem; }
        .oe-filter-bar {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 14px 18px;
            margin-bottom: 20px;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
            justify-content: space-between;
        }
        .oe-pill {
            display: inline-flex;
            align-items: center;
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 700;
            text-decoration: none;
            color: #475569;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            transition: all 0.16s ease;
        }
        .oe-pill:hover { background: #e2e8f0; color: #0f172a; }
        .oe-pill.active { background: #4f46e5; color: #fff; border-color: #4f46e5; }
        .oe-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(310px, 1fr));
            gap: 18px;
        }
        .oe-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
            transition: transform 0.16s ease, box-shadow 0.16s ease;
        }
        .oe-card:hover { transform: translateY(-2px); box-shadow: 0 12px 26px rgba(15, 23, 42, 0.09); }
        .oe-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
        }
        .oe-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 8px 13px;
            border-radius: 10px;
            font-size: 0.8rem;
            font-weight: 700;
            text-decoration: none;
            border: 1px solid transparent;
            cursor: pointer;
        }
        .oe-btn-primary { background: #4f46e5; color: #fff; }
        .oe-btn-primary:hover { background: #4338ca; color: #fff; }
        .oe-btn-outline { background: #f8fafc; color: #334155; border-color: #cbd5e1; }
        .oe-btn-outline:hover { background: #e2e8f0; color: #0f172a; }
        .oe-btn-success { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .oe-btn-success:hover { background: #d1fae5; color: #065f46; }
        .oe-empty {
            background: #fff;
            border: 1.5px dashed #cbd5e1;
            border-radius: 16px;
            padding: 48px 24px;
            text-align: center;
            color: #64748b;
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="main-content">
    <div class="oe-hero">
        <div>
            <div style="font-size:0.75rem; font-weight:700; text-transform:uppercase; letter-spacing:0.08em; opacity:0.8; margin-bottom:4px;">
                <i class="fas fa-file-pdf"></i> Exam &amp; Results &bull; Super Admin Question Bank
            </div>
            <h1 style="margin:0; font-size:1.55rem; font-weight:800;">Offline Exam Question Papers</h1>
            <p style="margin:6px 0 0; font-size:0.88rem; opacity:0.88;">Printable PDF question papers &amp; answer keys uploaded centrally by Super Admin for your branch offline tests.</p>
        </div>
        <div style="background:rgba(255,255,255,0.14); border:1px solid rgba(255,255,255,0.22); border-radius:14px; padding:12px 20px; text-align:center;">
            <div style="font-size:1.6rem; font-weight:800; line-height:1;"><?php echo $total_active; ?></div>
            <div style="font-size:0.72rem; font-weight:600; opacity:0.85; margin-top:4px;">Active PDFs</div>
        </div>
    </div>

    <!-- Custom Offline Exam Paper Generator (A4 2-Column PDF from Question Bank) -->
    <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:20px 22px; margin-bottom:22px; box-shadow:0 4px 16px rgba(15,23,42,0.04);">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
            <div>
                <h2 style="margin:0; font-size:1.12rem; font-weight:800; color:#0f172a;">
                    <i class="fas fa-wand-magic-sparkles" style="color:#4f46e5;"></i> Generate Offline Exam PDF (A4 &bull; 2 Columns)
                </h2>
                <p style="margin:3px 0 0; font-size:0.82rem; color:#64748b;">
                    Select Group, Subjects, and Subject-wise question counts from the Global Question Bank to print a 2-column A4 PDF with your School Name.
                </p>
            </div>
        </div>

        <?php if (empty($qb_subjects)): ?>
            <div style="padding:16px; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:12px; color:#64748b; font-size:0.85rem;">
                No questions in Question Bank yet. <a href="question_bank" style="color:#4f46e5; font-weight:700;">Add Questions</a> first.
            </div>
        <?php else: ?>
            <form method="POST" action="print_offline_exam_pdf" target="_blank" data-no-lock="1">
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px; margin-bottom:14px;">
                    <div>
                        <label style="display:block; font-size:0.75rem; font-weight:800; color:#334155; margin-bottom:4px;">Exam Title *</label>
                        <input type="text" name="exam_title" required value="Monthly Assessment Test" style="width:100%; padding:8px 11px; border:1px solid #cbd5e1; border-radius:10px; font-size:0.85rem;">
                    </div>
                    <div>
                        <label style="display:block; font-size:0.75rem; font-weight:800; color:#334155; margin-bottom:4px;">1. Select Group *</label>
                        <select name="target_group" id="oeGenGroup" onchange="refreshSubjectCounts()" style="width:100%; padding:8px 11px; border:1px solid #cbd5e1; border-radius:10px; font-size:0.85rem;">
                            <?php foreach (exam_valid_groups() as $vg): ?>
                                <option value="<?php echo htmlspecialchars($vg); ?>"><?php echo htmlspecialchars($vg); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label style="display:block; font-size:0.75rem; font-weight:800; color:#334155; margin-bottom:4px;">Duration (Min)</label>
                        <input type="number" name="duration_minutes" min="10" value="60" style="width:100%; padding:8px 11px; border:1px solid #cbd5e1; border-radius:10px; font-size:0.85rem;">
                    </div>
                    <div>
                        <label style="display:block; font-size:0.75rem; font-weight:800; color:#334155; margin-bottom:4px;">Exam Date</label>
                        <input type="date" name="exam_date" value="<?php echo date('Y-m-d'); ?>" style="width:100%; padding:8px 11px; border:1px solid #cbd5e1; border-radius:10px; font-size:0.85rem;">
                    </div>
                </div>

                <label style="display:block; font-size:0.75rem; font-weight:800; color:#334155; margin-bottom:8px;">
                    2. Select Subjects &amp; No. of Questions (Subject-wise)
                </label>
                <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(240px, 1fr)); gap:10px; margin-bottom:14px;">
                    <?php foreach ($qb_subjects as $sub): ?>
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding:9px 12px; border:1px solid #e2e8f0; border-radius:12px; background:#f8fafc;">
                            <label style="display:flex; align-items:center; gap:7px; font-size:0.82rem; font-weight:700; color:#0f172a; cursor:pointer; flex:1; min-width:0;">
                                <input type="checkbox" name="selected_subjects[]" value="<?php echo htmlspecialchars($sub); ?>" class="oe-sub-chk">
                                <span style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><?php echo htmlspecialchars($sub); ?></span>
                            </label>
                            <div style="display:flex; align-items:center; gap:6px;">
                                <span class="oe-avail-badge" data-subject="<?php echo htmlspecialchars($sub); ?>" style="font-size:0.7rem; font-weight:700; color:#4f46e5; background:#eef2ff; padding:2px 7px; border-radius:999px;">0 avail</span>
                                <input type="number" name="subject_counts[<?php echo htmlspecialchars($sub); ?>]" class="oe-sub-count" data-subject="<?php echo htmlspecialchars($sub); ?>" min="0" max="200" value="0" style="width:58px; padding:4px 6px; border:1px solid #cbd5e1; border-radius:8px; font-size:0.82rem; font-weight:700; text-align:center;">
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                    <label style="display:flex; align-items:center; gap:7px; font-size:0.83rem; font-weight:700; color:#334155; cursor:pointer;">
                        <input type="checkbox" name="include_answer_key" value="1" checked> Include Answer Key Page at End
                    </label>
                    <button type="submit" class="oe-btn oe-btn-primary" style="padding:10px 20px; font-size:0.88rem;">
                        <i class="fas fa-file-pdf"></i> Generate A4 2-Column PDF
                    </button>
                </div>
            </form>
            <script>
                var OE_QB_MATRIX = <?php echo json_encode($qb_matrix); ?>;
                function refreshSubjectCounts() {
                    var grp = document.getElementById('oeGenGroup').value;
                    document.querySelectorAll('.oe-avail-badge').forEach(function(el) {
                        var sub = el.getAttribute('data-subject');
                        var total = 0;
                        if (grp === 'All Groups') {
                            Object.keys(OE_QB_MATRIX).forEach(function(gKey) {
                                total += (OE_QB_MATRIX[gKey] && OE_QB_MATRIX[gKey][sub]) ? OE_QB_MATRIX[gKey][sub] : 0;
                            });
                        } else {
                            total += (OE_QB_MATRIX[grp] && OE_QB_MATRIX[grp][sub]) ? OE_QB_MATRIX[grp][sub] : 0;
                            total += (OE_QB_MATRIX['All Groups'] && OE_QB_MATRIX['All Groups'][sub]) ? OE_QB_MATRIX['All Groups'][sub] : 0;
                        }
                        el.textContent = total + ' avail';
                        var inp = document.querySelector('.oe-sub-count[data-subject="' + CSS.escape(sub) + '"]');
                        if (inp) {
                            inp.max = total > 0 ? total : 0;
                            inp.value = total;
                        }
                    });
                }
                document.addEventListener('DOMContentLoaded', refreshSubjectCounts);
            </script>
        <?php endif; ?>
    </div>

    <div class="oe-filter-bar">
        <div style="display:flex; flex-wrap:wrap; gap:8px;">
            <?php foreach ($groups as $grp): ?>
                <a href="?group=<?php echo urlencode($grp); ?><?php echo $search !== '' ? '&q=' . urlencode($search) : ''; ?>"
                   class="oe-pill <?php echo $filter_group === $grp ? 'active' : ''; ?>">
                    <?php echo htmlspecialchars($grp); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <form method="GET" style="display:flex; gap:8px; align-items:center;">
            <input type="hidden" name="group" value="<?php echo htmlspecialchars($filter_group); ?>">
            <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search paper or subject..."
                   style="padding:8px 13px; border:1px solid #cbd5e1; border-radius:10px; font-size:0.83rem; min-width:210px;">
            <button type="submit" class="oe-btn oe-btn-primary"><i class="fas fa-search"></i> Search</button>
        </form>
    </div>

    <?php if (empty($papers)): ?>
        <div class="oe-empty">
            <i class="fas fa-folder-open" style="font-size:2.4rem; color:#94a3b8; margin-bottom:12px; display:block;"></i>
            <h3 style="margin:0 0 6px; color:#1e293b;">No Offline Exam PDFs Available Yet</h3>
            <p style="margin:0; font-size:0.88rem;">Question papers uploaded by Super Admin will automatically appear here for your branch to view &amp; print.</p>
        </div>
    <?php else: ?>
        <div class="oe-grid">
            <?php foreach ($papers as $p):
                $pdf_url = $base_app_url . '/' . ltrim($p['file_path'], '/');
                $ans_url = !empty($p['answer_key_path']) ? ($base_app_url . '/' . ltrim($p['answer_key_path'], '/')) : '';
            ?>
                <div class="oe-card">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
                        <div style="width:42px; height:42px; border-radius:12px; background:#fef2f2; color:#dc2626; display:flex; align-items:center; justify-content:center; font-size:1.25rem; flex-shrink:0;">
                            <i class="fas fa-file-pdf"></i>
                        </div>
                        <div style="flex:1; min-width:0;">
                            <div style="font-size:1rem; font-weight:800; color:#0f172a; line-height:1.3;"><?php echo htmlspecialchars($p['title']); ?></div>
                            <div style="font-size:0.78rem; color:#64748b; margin-top:3px;">
                                <i class="fas fa-book"></i> <?php echo htmlspecialchars($p['subject'] ?: 'Full Paper'); ?>
                            </div>
                        </div>
                    </div>

                    <div style="display:flex; flex-wrap:wrap; gap:6px;">
                        <span class="oe-badge" style="background:#eef2ff; color:#4338ca;"><i class="fas fa-layer-group"></i> <?php echo htmlspecialchars($p['target_group']); ?></span>
                        <span class="oe-badge" style="background:#f1f5f9; color:#334155;"><i class="fas fa-clock"></i> <?php echo (int)$p['duration_minutes']; ?> min</span>
                        <span class="oe-badge" style="background:#fef3c7; color:#92400e;"><i class="fas fa-star"></i> <?php echo rtrim(rtrim(number_format((float)$p['total_marks'], 2), '0'), '.'); ?> marks</span>
                        <?php if (!empty($p['exam_date'])): ?>
                            <span class="oe-badge" style="background:#ecfeff; color:#0e7490;"><i class="fas fa-calendar"></i> <?php echo date('d M Y', strtotime($p['exam_date'])); ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($p['description'])): ?>
                        <p style="margin:0; font-size:0.82rem; color:#475569; line-height:1.45;"><?php echo nl2br(htmlspecialchars($p['description'])); ?></p>
                    <?php endif; ?>

                    <div style="margin-top:auto; padding-top:10px; border-top:1px solid #f1f5f9; display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                        <a href="<?php echo htmlspecialchars($pdf_url); ?>" target="_blank" class="oe-btn oe-btn-outline" style="flex:1;">
                            <i class="fas fa-eye"></i> Preview
                        </a>
                        <a href="<?php echo htmlspecialchars($pdf_url); ?>" download class="oe-btn oe-btn-primary" style="flex:1;">
                            <i class="fas fa-download"></i> Download PDF
                        </a>
                        <?php if ($ans_url !== ''): ?>
                            <a href="<?php echo htmlspecialchars($ans_url); ?>" target="_blank" class="oe-btn oe-btn-success" style="width:100%;">
                                <i class="fas fa-key"></i> View / Download Answer Key
                            </a>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($p['file_size'])): ?>
                        <div style="font-size:0.72rem; color:#94a3b8; text-align:right;">File size: <?php echo htmlspecialchars($p['file_size']); ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
