<?php
// teacher/documents.php - Faculty Required Documents Upload (Combined Edu+Aadhaar PDF, Resume PDF, Passbook PDF)
require_once 'includes/auth.php';

$teacher_id = (int)$_SESSION['teacher_id'];
$msg = '';
$err = '';

$doc_map = [
    'edu' => ['col' => 'educational_details_pdf', 'prefix' => 'edu', 'label' => 'Combined Educational & Aadhaar PDF', 'has_ts' => true],
    'resume' => ['col' => 'resume_pdf', 'prefix' => 'resume', 'label' => 'Resume / CV PDF', 'has_ts' => false],
    'passbook' => ['col' => 'passbook_pdf', 'prefix' => 'passbook', 'label' => 'Bank Passbook PDF', 'has_ts' => false]
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_doc_type'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $doc_type = $_POST['upload_doc_type'];
        if (!isset($doc_map[$doc_type])) {
            $err = "Invalid document type.";
        } elseif (!isset($_FILES['pdf_file']) || $_FILES['pdf_file']['error'] !== UPLOAD_ERR_OK) {
            $err = "Please select a valid PDF file to upload.";
        } else {
            $meta = $doc_map[$doc_type];
            $file = $_FILES['pdf_file'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $max_bytes = 10 * 1024 * 1024; // 10MB

            $fh = @fopen($file['tmp_name'], 'rb');
            $header = $fh ? fread($fh, 5) : '';
            if ($fh) fclose($fh);

            if ($ext !== 'pdf' || strpos($header, '%PDF-') !== 0) {
                $err = "Only valid PDF (.pdf) files are allowed for " . $meta['label'] . ".";
            } elseif ($file['size'] > $max_bytes) {
                $err = "PDF file size must be under 10MB.";
            } else {
                $upload_dir = __DIR__ . '/../uploads/teachers/docs/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                $new_filename = $meta['prefix'] . '_' . $teacher_id . '_' . time() . '.pdf';
                if (move_uploaded_file($file['tmp_name'], $upload_dir . $new_filename)) {
                    $col = $meta['col'];
                    $old_q = $conn->prepare("SELECT $col FROM teachers WHERE id = ? LIMIT 1");
                    $old_q->bind_param("i", $teacher_id);
                    $old_q->execute();
                    $old_row = $old_q->get_result()->fetch_assoc();
                    $old_q->close();
                    if (!empty($old_row[$col]) && file_exists(__DIR__ . '/../' . $old_row[$col])) {
                        @unlink(__DIR__ . '/../' . $old_row[$col]);
                    }

                    $db_path = 'uploads/teachers/docs/' . $new_filename;
                    $sql = $meta['has_ts']
                        ? "UPDATE teachers SET $col = ?, educational_pdf_uploaded_at = NOW() WHERE id = ?"
                        : "UPDATE teachers SET $col = ? WHERE id = ?";
                    $upd = $conn->prepare($sql);
                    $upd->bind_param("si", $db_path, $teacher_id);
                    if ($upd->execute()) {
                        $msg = $meta['label'] . " uploaded successfully!";
                        log_activity('teacher_doc_uploaded', "Teacher #$teacher_id uploaded $doc_type PDF.");
                    } else {
                        $err = "Database error while saving document.";
                    }
                    $upd->close();
                } else {
                    $err = "Failed to save uploaded PDF on server.";
                }
            }
        }
    }
}

$t_stmt = $conn->prepare("SELECT name, educational_details_pdf, educational_pdf_uploaded_at, resume_pdf, passbook_pdf, docs_review_status, docs_review_remark FROM teachers WHERE id = ? LIMIT 1");
$t_stmt->bind_param("i", $teacher_id);
$t_stmt->execute();
$teacher = $t_stmt->get_result()->fetch_assoc();
$t_stmt->close();

$edu_ok = !empty($teacher['educational_details_pdf']) && file_exists(__DIR__ . '/../' . $teacher['educational_details_pdf']);
$resume_ok = !empty($teacher['resume_pdf']) && file_exists(__DIR__ . '/../' . $teacher['resume_pdf']);
$passbook_ok = !empty($teacher['passbook_pdf']) && file_exists(__DIR__ . '/../' . $teacher['passbook_pdf']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Documents (PDF) | ABSS Teacher Portal</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .doc-sections-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 24px;
            max-width: 920px;
        }
        .doc-upload-card {
            background: #ffffff;
            border-radius: 22px;
            padding: 26px;
            border: 1.5px solid #e2e8f0;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.03);
        }
        .doc-upload-card.completed {
            border-color: #bbf7d0;
            background: linear-gradient(180deg, #ffffff 0%, #f0fdf4 100%);
        }
        .doc-step-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 50px;
            font-size: 0.74rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .checklist-box {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 14px;
            padding: 14px 18px;
            margin: 14px 0 18px;
        }
        .checklist-items {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 8px;
            margin-top: 8px;
            font-size: 0.86rem;
            font-weight: 700;
            color: #78350f;
        }
        .doc-form-row {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
        }
        .doc-file-input {
            flex: 1;
            min-width: 220px;
            padding: 10px 12px;
            border: 1.5px dashed #cbd5e1;
            border-radius: 12px;
            background: #f8fafc;
            font-size: 0.86rem;
        }
        .btn-doc-upload {
            background: linear-gradient(135deg, var(--teacher-purple), var(--teacher-dark));
            color: #ffffff;
            border: none;
            padding: 12px 22px;
            border-radius: 12px;
            font-weight: 800;
            font-size: 0.9rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
        }
        .btn-doc-view {
            background: #16a34a;
            color: #ffffff;
            padding: 9px 16px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 800;
            font-size: 0.84rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 26px; flex-wrap: wrap; gap: 14px;">
            <div>
                <h1 style="margin: 0 0 4px 0;">Faculty Documents (PDF)</h1>
                <p style="margin: 0; color: #64748b;">Upload your verified educational certificates, resume, and bank passbook in PDF format.</p>
            </div>
            <a href="dashboard" style="background: #f1f5f9; color: #334155; padding: 10px 18px; border-radius: 12px; text-decoration: none; font-weight: 800; font-size: 0.86rem;">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </header>

        <?php if ($msg): ?>
            <div style="background:#f0fdf4; border:1px solid #86efac; color:#166534; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700; max-width:920px;">
                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?>
            </div>
        <?php endif; ?>
        <?php if ($err): ?>
            <div style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700; max-width:920px;">
                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($err) ?>
            </div>
        <?php endif; ?>

        <?php
        $rev_status = $teacher['docs_review_status'] ?? 'pending';
        $rev_remark = trim($teacher['docs_review_remark'] ?? '');
        if ($rev_status === 'verified'): ?>
            <div style="background:#f0fdf4; border:1.5px solid #86efac; color:#166534; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700; max-width:920px;">
                <i class="fas fa-shield-alt"></i> <strong>Admin Review Status: Verified &amp; Approved</strong><?= !empty($rev_remark) ? ' — ' . htmlspecialchars($rev_remark) : '' ?>
            </div>
        <?php elseif ($rev_status === 'rejected'): ?>
            <div style="background:#fef2f2; border:1.5px solid #fca5a5; color:#991b1b; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700; max-width:920px;">
                <i class="fas fa-exclamation-circle"></i> <strong>Admin Review Status: Re-upload Required</strong><?= !empty($rev_remark) ? ' — ' . htmlspecialchars($rev_remark) : '' ?>
            </div>
        <?php endif; ?>

        <div class="doc-sections-grid">

            <!-- SECTION 1: COMBINED EDUCATIONAL & AADHAAR PDF -->
            <div class="doc-upload-card <?= $edu_ok ? 'completed' : '' ?>">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <div>
                        <span class="doc-step-pill" style="background: #ede9fe; color: #5b21b6;">Section 1 • Mandatory</span>
                        <h2 style="margin: 8px 0 4px 0; font-size: 1.2rem; color: #0f172a;">Educational Details &amp; Aadhaar Card (1 Combined PDF)</h2>
                    </div>
                    <?php if ($edu_ok): ?>
                        <a href="../<?= htmlspecialchars($teacher['educational_details_pdf']) ?>" target="_blank" class="btn-doc-view"><i class="fas fa-eye"></i> View Uploaded PDF</a>
                    <?php else: ?>
                        <span style="background:#fef3c7; color:#b45309; padding:5px 12px; border-radius:50px; font-size:0.78rem; font-weight:800;">Pending Upload</span>
                    <?php endif; ?>
                </div>

                <div class="checklist-box">
                    <div style="font-weight: 800; color: #92400e; font-size: 0.88rem;">
                        <i class="fas fa-info-circle"></i> Important Instruction: Please merge all 4 documents below into <strong>1 single combined PDF</strong> (max 10MB) before uploading:
                    </div>
                    <div class="checklist-items">
                        <span><i class="fas fa-check-circle" style="color:#d97706;"></i> 1. Matric (10th) Marksheet</span>
                        <span><i class="fas fa-check-circle" style="color:#d97706;"></i> 2. Inter (12th) Marksheet</span>
                        <span><i class="fas fa-check-circle" style="color:#d97706;"></i> 3. Graduation Marksheet</span>
                        <span><i class="fas fa-check-circle" style="color:#d97706;"></i> 4. Aadhaar Card (Front &amp; Back)</span>
                    </div>
                </div>

                <form method="POST" enctype="multipart/form-data" class="doc-form-row">
                    <input type="hidden" name="csrf_token" value="<?= generate_csrf_token(); ?>">
                    <input type="hidden" name="upload_doc_type" value="edu">
                    <input type="file" name="pdf_file" accept=".pdf,application/pdf" required class="doc-file-input">
                    <button type="submit" class="btn-doc-upload">
                        <i class="fas fa-cloud-upload-alt"></i> <?= $edu_ok ? 'Replace Combined PDF' : 'Upload Combined PDF' ?>
                    </button>
                </form>
            </div>

            <!-- SECTION 2: RESUME / CV PDF -->
            <div class="doc-upload-card <?= $resume_ok ? 'completed' : '' ?>">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <span class="doc-step-pill" style="background: #eff6ff; color: #1d4ed8;">Section 2 • Resume</span>
                        <h2 style="margin: 8px 0 4px 0; font-size: 1.2rem; color: #0f172a;">Upload Your Resume / CV (PDF)</h2>
                        <p style="margin: 0; font-size: 0.88rem; color: #64748b; font-weight: 500;">Upload your updated teaching resume or curriculum vitae in PDF format (max 10MB).</p>
                    </div>
                    <?php if ($resume_ok): ?>
                        <a href="../<?= htmlspecialchars($teacher['resume_pdf']) ?>" target="_blank" class="btn-doc-view"><i class="fas fa-eye"></i> View Resume PDF</a>
                    <?php else: ?>
                        <span style="background:#fef3c7; color:#b45309; padding:5px 12px; border-radius:50px; font-size:0.78rem; font-weight:800;">Pending Upload</span>
                    <?php endif; ?>
                </div>

                <form method="POST" enctype="multipart/form-data" class="doc-form-row">
                    <input type="hidden" name="csrf_token" value="<?= generate_csrf_token(); ?>">
                    <input type="hidden" name="upload_doc_type" value="resume">
                    <input type="file" name="pdf_file" accept=".pdf,application/pdf" required class="doc-file-input">
                    <button type="submit" class="btn-doc-upload">
                        <i class="fas fa-cloud-upload-alt"></i> <?= $resume_ok ? 'Replace Resume PDF' : 'Upload Resume PDF' ?>
                    </button>
                </form>
            </div>

            <!-- SECTION 3: SEPARATE BANK PASSBOOK PDF -->
            <div class="doc-upload-card <?= $passbook_ok ? 'completed' : '' ?>">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <span class="doc-step-pill" style="background: #dcfce7; color: #15803d;">Section 3 • Bank Details</span>
                        <h2 style="margin: 8px 0 4px 0; font-size: 1.2rem; color: #0f172a;">Upload Separate Bank Passbook (PDF)</h2>
                        <p style="margin: 0; font-size: 0.88rem; color: #64748b; font-weight: 500;">Upload a separate, clearly visible PDF of your Bank Passbook front page (Account No. &amp; IFSC) for salary processing.</p>
                    </div>
                    <?php if ($passbook_ok): ?>
                        <a href="../<?= htmlspecialchars($teacher['passbook_pdf']) ?>" target="_blank" class="btn-doc-view"><i class="fas fa-eye"></i> View Passbook PDF</a>
                    <?php else: ?>
                        <span style="background:#fef3c7; color:#b45309; padding:5px 12px; border-radius:50px; font-size:0.78rem; font-weight:800;">Pending Upload</span>
                    <?php endif; ?>
                </div>

                <form method="POST" enctype="multipart/form-data" class="doc-form-row">
                    <input type="hidden" name="csrf_token" value="<?= generate_csrf_token(); ?>">
                    <input type="hidden" name="upload_doc_type" value="passbook">
                    <input type="file" name="pdf_file" accept=".pdf,application/pdf" required class="doc-file-input">
                    <button type="submit" class="btn-doc-upload">
                        <i class="fas fa-cloud-upload-alt"></i> <?= $passbook_ok ? 'Replace Passbook PDF' : 'Upload Passbook PDF' ?>
                    </button>
                </form>
            </div>

        </div>
    </main>
</body>
</html>
