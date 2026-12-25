<?php
// admin/study_pyqs.php — Branch Viewer for All Published PYQs with Filters
require_once __DIR__ . '/includes/auth.php';

$filter_exam    = trim((string)($_GET['exam_name'] ?? ''));
$filter_year    = trim((string)($_GET['exam_year'] ?? ''));
$filter_subject = trim((string)($_GET['subject'] ?? ''));
$filter_q       = trim((string)($_GET['q'] ?? ''));

$exams = [];
$years = [];
$subjects = [];

$chk = $conn->query("SHOW TABLES LIKE 'pyqs'");
$has_pyqs = ($chk && $chk->num_rows > 0);

if ($has_pyqs) {
    $r1 = $conn->query("SELECT DISTINCT exam_name FROM pyqs WHERE status = 'active' AND exam_name IS NOT NULL AND exam_name != '' ORDER BY exam_name ASC");
    if ($r1) while ($row = $r1->fetch_assoc()) $exams[] = $row['exam_name'];

    $r2 = $conn->query("SELECT DISTINCT exam_year FROM pyqs WHERE status = 'active' AND exam_year IS NOT NULL AND exam_year > 0 ORDER BY exam_year DESC");
    if ($r2) while ($row = $r2->fetch_assoc()) $years[] = $row['exam_year'];

    $r3 = $conn->query("SELECT DISTINCT subject FROM pyqs WHERE status = 'active' AND subject IS NOT NULL AND subject != '' ORDER BY subject ASC");
    if ($r3) while ($row = $r3->fetch_assoc()) $subjects[] = $row['subject'];
}

$pyqs = [];
if ($has_pyqs) {
    $sql = "SELECT * FROM pyqs WHERE status = 'active'";
    $types = "";
    $params = [];

    if ($filter_exam !== '') {
        $sql .= " AND exam_name = ?";
        $types .= "s";
        $params[] = $filter_exam;
    }
    if ($filter_year !== '') {
        $sql .= " AND exam_year = ?";
        $types .= "s";
        $params[] = $filter_year;
    }
    if ($filter_subject !== '') {
        $sql .= " AND subject = ?";
        $types .= "s";
        $params[] = $filter_subject;
    }
    if ($filter_q !== '') {
        $like = '%' . $filter_q . '%';
        $sql .= " AND (title LIKE ? OR description LIKE ? OR exam_name LIKE ? OR subject LIKE ?)";
        $types .= "ssss";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    $sql .= " ORDER BY exam_year DESC, created_at DESC, id DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $pyqs[] = $row;
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Study Material — PYQ Bank | ABSS Portal</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .pyq-wrap { max-width: 1260px; margin: 0 auto; }
        .pyq-header {
            display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: 14px; margin-bottom: 22px;
        }
        .pyq-title-box { display: flex; align-items: center; gap: 14px; }
        .pyq-icon-badge {
            width: 48px; height: 48px; border-radius: 14px;
            background: #ecfeff; color: #0891b2;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.35rem; flex-shrink: 0;
        }
        .pyq-filter-card {
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px;
            padding: 16px 18px; margin-bottom: 22px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
        }
        .pyq-filter-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));
            gap: 12px; align-items: end;
        }
        .pyq-label {
            display: block; font-size: 0.75rem; font-weight: 800;
            color: #475569; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px;
        }
        .pyq-input {
            width: 100%; height: 40px; border: 1px solid #cbd5e1; border-radius: 10px;
            padding: 0 12px; font-size: 0.88rem; font-weight: 600; color: #0f172a;
            background: #f8fafc;
        }
        .pyq-input:focus { outline: none; border-color: #0891b2; background: #ffffff; }
        .pyq-btn {
            height: 40px; padding: 0 18px; border: none; border-radius: 10px;
            background: #0f172a; color: #ffffff; font-weight: 700; font-size: 0.88rem;
            cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 7px;
            text-decoration: none;
        }
        .pyq-btn-reset {
            height: 40px; padding: 0 14px; border: 1px solid #cbd5e1; border-radius: 10px;
            background: #ffffff; color: #475569; font-weight: 700; font-size: 0.85rem;
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            text-decoration: none;
        }
        .pyq-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 18px;
        }
        .pyq-card {
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px;
            padding: 18px; display: flex; flex-direction: column; justify-content: space-between;
            gap: 14px; box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }
        .pyq-badges { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
        .pyq-pill {
            font-size: 0.72rem; font-weight: 800; padding: 3px 9px; border-radius: 999px;
            background: #f1f5f9; color: #334155;
        }
        .pyq-pill.exam { background: #e0f2fe; color: #0369a1; }
        .pyq-pill.year { background: #fef3c7; color: #b45309; }
        .pyq-pill.subj { background: #dcfce7; color: #15803d; }
        .pyq-actions {
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
            padding-top: 10px; border-top: 1px solid #f1f5f9; flex-wrap: wrap;
        }
        .pyq-action-btn {
            display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px;
            border-radius: 10px; font-size: 0.82rem; font-weight: 700; text-decoration: none;
            background: #0891b2; color: #ffffff;
        }
        .pyq-action-btn.outline {
            background: #f8fafc; color: #0f172a; border: 1px solid #cbd5e1;
        }
        .pyq-empty {
            background: #ffffff; border: 1px dashed #cbd5e1; border-radius: 16px;
            padding: 46px 20px; text-align: center; color: #64748b;
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="pyq-wrap">
            <div class="pyq-header">
                <div class="pyq-title-box">
                    <div class="pyq-icon-badge"><i class="fas fa-file-lines"></i></div>
                    <div>
                        <h1 style="font-size: 1.5rem; font-weight: 900; color: #0f172a; margin: 0;">
                            Study Material — Previous Year Questions (PYQ)
                        </h1>
                        <p style="margin: 3px 0 0 0; color: #64748b; font-size: 0.88rem; font-weight: 500;">
                            Browse all published PYQ papers shared by Admin, filtered by Exam, Year, or Subject.
                        </p>
                    </div>
                </div>
                <span style="font-size: 0.82rem; font-weight: 800; color: #475569; background: #ffffff; border: 1px solid #e2e8f0; padding: 7px 13px; border-radius: 999px;">
                    <?php echo count($pyqs); ?> Paper<?php echo count($pyqs) === 1 ? '' : 's'; ?>
                </span>
            </div>

            <form method="GET" class="pyq-filter-card">
                <div class="pyq-filter-grid">
                    <div>
                        <label class="pyq-label">Exam Name</label>
                        <select name="exam_name" class="pyq-input">
                            <option value="">All Exams</option>
                            <?php foreach ($exams as $ex): ?>
                                <option value="<?php echo htmlspecialchars($ex); ?>" <?php echo $filter_exam === $ex ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($ex); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="pyq-label">Year</label>
                        <select name="exam_year" class="pyq-input">
                            <option value="">All Years</option>
                            <?php foreach ($years as $yr): ?>
                                <option value="<?php echo htmlspecialchars($yr); ?>" <?php echo $filter_year === $yr ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($yr); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="pyq-label">Subject</label>
                        <select name="subject" class="pyq-input">
                            <option value="">All Subjects</option>
                            <?php foreach ($subjects as $sb): ?>
                                <option value="<?php echo htmlspecialchars($sb); ?>" <?php echo $filter_subject === $sb ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($sb); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="pyq-label">Search</label>
                        <input type="text" name="q" class="pyq-input" placeholder="Search title..." value="<?php echo htmlspecialchars($filter_q); ?>">
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button type="submit" class="pyq-btn" style="flex: 1;">
                            <i class="fas fa-filter"></i> Filter
                        </button>
                        <?php if ($filter_exam !== '' || $filter_year !== '' || $filter_subject !== '' || $filter_q !== ''): ?>
                            <a href="study_pyqs" class="pyq-btn-reset">Reset</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>

            <?php if (empty($pyqs)): ?>
                <div class="pyq-empty">
                    <i class="fas fa-file-lines" style="font-size: 2.4rem; color: #cbd5e1; margin-bottom: 12px;"></i>
                    <div style="font-size: 1.05rem; font-weight: 800; color: #334155; margin-bottom: 4px;">Coming Soon</div>
                    <div style="font-size: 0.88rem;">Try adjusting your filters or wait for Admin to publish PYQ papers.</div>
                </div>
            <?php else: ?>
                <div class="pyq-grid">
                    <?php foreach ($pyqs as $p):
                        $file_url = !empty($p['file_path']) ? '../' . ltrim($p['file_path'], '/') : '';
                    ?>
                        <div class="pyq-card">
                            <div>
                                <div class="pyq-badges">
                                    <?php if (!empty($p['exam_name'])): ?>
                                        <span class="pyq-pill exam"><?php echo htmlspecialchars($p['exam_name']); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($p['exam_year'])): ?>
                                        <span class="pyq-pill year"><?php echo htmlspecialchars($p['exam_year']); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($p['subject'])): ?>
                                        <span class="pyq-pill subj"><?php echo htmlspecialchars($p['subject']); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($p['class_level'])): ?>
                                        <span class="pyq-pill"><?php echo htmlspecialchars($p['class_level']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <h3 style="font-size: 1.02rem; font-weight: 800; color: #0f172a; margin: 0 0 6px 0; line-height: 1.35;">
                                    <?php echo htmlspecialchars($p['title']); ?>
                                </h3>
                                <?php if (!empty($p['description'])): ?>
                                    <p style="font-size: 0.85rem; color: #64748b; margin: 0; line-height: 1.5;">
                                        <?php echo nl2br(htmlspecialchars($p['description'])); ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <div class="pyq-actions">
                                <span style="font-size: 0.76rem; color: #94a3b8; font-weight: 600;">
                                    <?php echo !empty($p['file_size']) ? htmlspecialchars($p['file_size']) : date('d M Y', strtotime($p['created_at'])); ?>
                                </span>
                                <div style="display: flex; gap: 8px;">
                                    <?php if ($file_url !== ''): ?>
                                        <a href="<?php echo htmlspecialchars($file_url); ?>" target="_blank" class="pyq-action-btn">
                                            <i class="fas fa-eye"></i> View PDF
                                        </a>
                                        <a href="<?php echo htmlspecialchars($file_url); ?>" download class="pyq-action-btn outline">
                                            <i class="fas fa-download"></i> Download
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
