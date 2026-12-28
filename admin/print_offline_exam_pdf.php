<?php
// admin/print_offline_exam_pdf.php — Printable A4 2-Column Question Paper Generator from Global Question Bank
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/exam_helper.php';

try {
    ensure_exam_tables($conn);
} catch (Throwable $e) {
    error_log('print_offline_exam_pdf ensure_exam_tables error: ' . $e->getMessage());
}

$tid = function_exists('current_tenant_id') ? current_tenant_id() : (int)($_SESSION['tenant_id'] ?? 1);

// Fetch Branch / School Details
$school_name = 'ABSS Institution';
$school_sub  = '';
$school_logo = '';
if ($tid > 0) {
    try {
        $tq = $conn->prepare("SELECT school_name, branch_name, address, phone, logo_path FROM saas_tenants WHERE id = ? LIMIT 1");
        if ($tq) {
            $tq->bind_param("i", $tid);
            $tq->execute();
            $tres = $tq->get_result();
            if ($tres && ($tr = $tres->fetch_assoc())) {
                if (!empty($tr['school_name'])) $school_name = trim((string)$tr['school_name']);
                $parts = [];
                if (!empty($tr['branch_name'])) $parts[] = trim((string)$tr['branch_name']);
                if (!empty($tr['address']))     $parts[] = trim((string)$tr['address']);
                if (!empty($tr['phone']))       $parts[] = 'Ph: ' . trim((string)$tr['phone']);
                $school_sub = implode(' • ', $parts);
                if (!empty($tr['logo_path'])) {
                    $school_logo = '../' . ltrim((string)$tr['logo_path'], '/');
                }
            }
            $tq->close();
        }
    } catch (Throwable $e) {
        error_log('print_offline_exam_pdf tenant query error: ' . $e->getMessage());
    }
}

$exam_title   = trim((string)($_POST['exam_title'] ?? 'Offline Assessment Test'));
if ($exam_title === '') $exam_title = 'Offline Assessment Test';
$target_group = in_array($_POST['target_group'] ?? '', exam_valid_groups(), true) ? $_POST['target_group'] : 'All Groups';
$duration_min = max(10, (int)($_POST['duration_minutes'] ?? 60));
$exam_date    = trim((string)($_POST['exam_date'] ?? date('Y-m-d')));
$include_ans  = !empty($_POST['include_answer_key']);

$selected_subjects = (array)($_POST['selected_subjects'] ?? []);
$subject_counts    = (array)($_POST['subject_counts'] ?? []);

$sections = [];
$total_questions = 0;
$total_marks = 0.0;
$used_question_hashes = [];

foreach ($selected_subjects as $sub_name) {
    $sub_name = trim((string)$sub_name);
    if ($sub_name === '') continue;
    $cnt = (int)($subject_counts[$sub_name] ?? 0);
    if ($cnt <= 0) continue;
    $cnt = min($cnt, 200);

    try {
        if ($target_group !== 'All Groups') {
            $q = $conn->prepare("
                SELECT id, subject, question_text, option_a, option_b, option_c, option_d, correct_option, marks
                FROM question_bank
                WHERE LOWER(subject) = LOWER(?) AND (target_group = ? OR target_group = 'All Groups')
                ORDER BY RAND()
            ");
            if ($q) {
                $q->bind_param("ss", $sub_name, $target_group);
            }
        } else {
            $q = $conn->prepare("
                SELECT id, subject, question_text, option_a, option_b, option_c, option_d, correct_option, marks
                FROM question_bank
                WHERE LOWER(subject) = LOWER(?)
                ORDER BY RAND()
            ");
            if ($q) {
                $q->bind_param("s", $sub_name);
            }
        }

        if ($q) {
            $q->execute();
            $qres = $q->get_result();
            $candidates = [];
            if ($qres) {
                while ($row = $qres->fetch_assoc()) {
                    $candidates[] = $row;
                }
            }
            $q->close();

            $picked = [];
            foreach ($candidates as $r) {
                $clean_txt = trim((string)preg_replace('/\s+/', ' ', (string)$r['question_text']));
                $norm = function_exists('mb_strtolower') ? mb_strtolower($clean_txt, 'UTF-8') : strtolower($clean_txt);
                $hash = sha1($norm);
                if (isset($used_question_hashes[$hash])) {
                    continue;
                }
                $used_question_hashes[$hash] = true;
                $picked[] = $r;
                if (count($picked) >= $cnt) {
                    break;
                }
            }

            if (!empty($picked)) {
                $sections[] = [
                    'subject'   => $sub_name,
                    'questions' => $picked,
                ];
                foreach ($picked as $r) {
                    $total_questions++;
                    $total_marks += (float)$r['marks'];
                }
            }
        }
    } catch (Throwable $e) {
        error_log('print_offline_exam_pdf question query error: ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($exam_title); ?> — <?php echo htmlspecialchars($school_name); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 11mm;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 0;
            background: #e2e8f0;
            font-family: 'Segoe UI', Arial, sans-serif;
            color: #0f172a;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .no-print-bar {
            position: sticky;
            top: 0;
            z-index: 99;
            background: #0f172a;
            color: #ffffff;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.2);
        }
        .btn-print {
            background: #4f46e5;
            color: #ffffff;
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.85rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            text-decoration: none;
        }
        .btn-back {
            background: #334155;
            color: #ffffff;
            padding: 8px 14px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.84rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .a4-sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 16px auto;
            background: #ffffff;
            padding: 10mm 11mm;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.14);
        }
        .paper-header {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .school-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            text-align: center;
        }
        .school-logo {
            width: 44px;
            height: 44px;
            object-fit: contain;
            border-radius: 6px;
        }
        .school-title {
            font-size: 16pt;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin: 0;
            line-height: 1.15;
        }
        .school-sub {
            font-size: 8.5pt;
            color: #475569;
            margin-top: 2px;
        }
        .exam-meta-bar {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 8px;
            padding: 5px 10px;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 8.8pt;
            font-weight: 700;
        }
        .student-strip {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 10px;
            margin-top: 7px;
            font-size: 8.5pt;
            font-weight: 600;
        }
        .student-field {
            border-bottom: 1px dotted #64748b;
            padding-bottom: 2px;
        }
        .two-col-body {
            column-count: 2;
            column-gap: 18px;
            column-rule: 1px solid #cbd5e1;
            font-size: 9.2pt;
            line-height: 1.38;
        }
        .sec-heading {
            break-after: avoid;
            background: #0f172a;
            color: #ffffff;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 9.2pt;
            font-weight: 800;
            text-transform: uppercase;
            margin: 8px 0 7px;
            display: flex;
            justify-content: space-between;
        }
        .q-block {
            break-inside: avoid;
            margin-bottom: 9px;
            padding-bottom: 6px;
            border-bottom: 1px dashed #e2e8f0;
        }
        .q-text {
            font-weight: 700;
            margin-bottom: 4px;
        }
        .q-opts {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2px 8px;
            font-size: 8.8pt;
            padding-left: 12px;
        }
        .ans-page {
            page-break-before: always;
            margin-top: 16px;
        }
        .ans-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 6px;
            margin-top: 10px;
            font-size: 8.8pt;
        }
        .ans-cell {
            border: 1px solid #cbd5e1;
            padding: 5px 8px;
            border-radius: 4px;
            font-weight: 700;
            text-align: center;
        }
        .a4-sheet.pdf-exporting {
            width: 188mm !important;
            min-height: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
            box-shadow: none !important;
        }
        @media print {
            body { background: #ffffff; }
            .no-print-bar { display: none !important; }
            .a4-sheet {
                width: auto;
                min-height: 0;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="no-print-bar">
        <div style="display:flex; align-items:center; gap:10px;">
            <a href="offline_exams" class="btn-back"><i class="fas fa-arrow-left"></i> Back</a>
            <span style="font-weight:700; font-size:0.9rem;">
                A4 2-Column Preview &bull; <?php echo $total_questions; ?> Questions &bull; <?php echo rtrim(rtrim(number_format($total_marks, 2), '0'), '.'); ?> Marks
            </span>
        </div>
        <button type="button" id="btnDownloadPdf" class="btn-print" onclick="downloadOfflineExamPdf()">
            <i class="fas fa-download"></i> Download PDF
        </button>
    </div>

    <div class="a4-sheet" id="a4Sheet">
        <div class="paper-header">
            <div class="school-row">
                <?php if ($school_logo !== ''): ?>
                    <img src="<?php echo htmlspecialchars($school_logo); ?>" alt="Logo" class="school-logo" onerror="this.style.display='none'">
                <?php endif; ?>
                <div>
                    <h1 class="school-title"><?php echo htmlspecialchars($school_name); ?></h1>
                    <?php if ($school_sub !== ''): ?>
                        <div class="school-sub"><?php echo htmlspecialchars($school_sub); ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="exam-meta-bar">
                <span><?php echo htmlspecialchars($exam_title); ?> (<?php echo htmlspecialchars($target_group); ?>)</span>
                <span>Date: <?php echo htmlspecialchars($exam_date ? date('d M Y', strtotime($exam_date)) : date('d M Y')); ?></span>
                <span>Time: <?php echo $duration_min; ?> Min</span>
                <span>Questions: <?php echo $total_questions; ?> | Marks: <?php echo rtrim(rtrim(number_format($total_marks, 2), '0'), '.'); ?></span>
            </div>

            <div class="student-strip">
                <div class="student-field">Student Name:</div>
                <div class="student-field">Reg / Roll No:</div>
                <div class="student-field">Batch / Group:</div>
            </div>
        </div>

        <?php if ($total_questions === 0): ?>
            <div style="text-align:center; padding:40px; color:#64748b; border:1px dashed #cbd5e1; border-radius:10px;">
                No matching questions found in Question Bank for the selected Group and Subject counts. Please go back and adjust your selection.
            </div>
        <?php else: ?>
            <div class="two-col-body">
                <?php
                $q_num = 1;
                $ans_list = [];
                foreach ($sections as $sec):
                ?>
                    <div class="sec-heading">
                        <span><?php echo htmlspecialchars($sec['subject']); ?></span>
                        <span><?php echo count($sec['questions']); ?> Qs</span>
                    </div>
                    <?php foreach ($sec['questions'] as $q):
                        $ans_list[] = ['num' => $q_num, 'ans' => $q['correct_option'], 'sub' => $sec['subject']];
                    ?>
                        <div class="q-block">
                            <div class="q-text"><?php echo $q_num; ?>. <?php echo nl2br(htmlspecialchars($q['question_text'])); ?></div>
                            <div class="q-opts">
                                <div>(A) <?php echo htmlspecialchars($q['option_a']); ?></div>
                                <div>(B) <?php echo htmlspecialchars($q['option_b']); ?></div>
                                <div>(C) <?php echo htmlspecialchars($q['option_c']); ?></div>
                                <div>(D) <?php echo htmlspecialchars($q['option_d']); ?></div>
                            </div>
                        </div>
                    <?php
                        $q_num++;
                    endforeach;
                endforeach;
                ?>
            </div>

            <?php if ($include_ans && !empty($ans_list)): ?>
                <div class="ans-page">
                    <div class="paper-header">
                        <div class="school-row">
                            <div>
                                <h2 class="school-title" style="font-size:13pt;"><?php echo htmlspecialchars($school_name); ?> — Answer Key</h2>
                                <div class="school-sub"><?php echo htmlspecialchars($exam_title); ?> (<?php echo htmlspecialchars($target_group); ?>)</div>
                            </div>
                        </div>
                    </div>
                    <div class="ans-grid">
                        <?php foreach ($ans_list as $a): ?>
                            <div class="ans-cell">Q<?php echo $a['num']; ?>: <span style="color:#4f46e5;"><?php echo htmlspecialchars($a['ans']); ?></span></div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        function downloadOfflineExamPdf() {
            var btn = document.getElementById('btnDownloadPdf');
            var sheet = document.getElementById('a4Sheet');
            if (!sheet || typeof html2pdf === 'undefined') {
                window.print();
                return;
            }
            var origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating PDF...';
            sheet.classList.add('pdf-exporting');

            var fileName = <?php echo json_encode(preg_replace('/[^a-z0-9]+/i', '-', strtolower($exam_title)) . '.pdf'); ?>;
            var opt = {
                margin: [10, 11, 10, 11],
                filename: fileName,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff', scrollY: 0 },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
                pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
            };

            html2pdf().set(opt).from(sheet).save().then(function() {
                sheet.classList.remove('pdf-exporting');
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }).catch(function() {
                sheet.classList.remove('pdf-exporting');
                btn.disabled = false;
                btn.innerHTML = origHtml;
            });
        }
    </script>
</body>
</html>
