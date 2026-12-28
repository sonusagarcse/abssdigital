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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;600;700;800&family=Noto+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 0;
            background: #e2e8f0;
            font-family: 'Noto Sans', 'Noto Sans Devanagari', 'Segoe UI', Arial, sans-serif;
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
        .btn-print:disabled { opacity: 0.7; cursor: wait; }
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
        #pagesContainer {
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 18px 0 36px;
            gap: 18px;
        }
        .a4-page {
            width: 210mm;
            height: 297mm;
            background: #ffffff;
            padding: 10mm 12mm 9mm 12mm;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.16);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            position: relative;
            flex-shrink: 0;
        }
        .paper-header {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 7px;
            margin-bottom: 8px;
            flex-shrink: 0;
        }
        .mini-header {
            border-bottom: 1.5px solid #334155;
            padding-bottom: 4px;
            margin-bottom: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 8.2pt;
            font-weight: 700;
            color: #334155;
            flex-shrink: 0;
        }
        .school-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            text-align: center;
        }
        .school-logo {
            width: 42px;
            height: 42px;
            object-fit: contain;
            border-radius: 6px;
        }
        .school-title {
            font-size: 15pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin: 0;
            line-height: 1.2;
        }
        .school-sub {
            font-size: 8.2pt;
            color: #475569;
            margin-top: 2px;
        }
        .exam-meta-bar {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 6px 10px;
            margin-top: 7px;
            padding: 4px 9px;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            font-size: 8.4pt;
            font-weight: 700;
        }
        .student-strip {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 10px;
            margin-top: 6px;
            font-size: 8.2pt;
            font-weight: 600;
        }
        .student-field {
            border-bottom: 1px dotted #64748b;
            padding-bottom: 2px;
        }
        .page-cols {
            flex: 1;
            min-height: 0;
            display: flex;
            align-items: stretch;
            width: 100%;
            overflow: hidden;
            font-size: 8.9pt;
            line-height: 1.42;
        }
        .col-left {
            flex: 1 1 0;
            min-width: 0;
            padding-right: 4.5mm;
            border-right: 1px solid #cbd5e1;
            overflow: hidden;
        }
        .col-right {
            flex: 1 1 0;
            min-width: 0;
            padding-left: 4.5mm;
            padding-right: 1.5mm;
            overflow: hidden;
        }
        .page-footer {
            flex-shrink: 0;
            border-top: 1px solid #e2e8f0;
            margin-top: 6px;
            padding-top: 3px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 7.6pt;
            color: #64748b;
            font-weight: 600;
        }
        .sec-heading {
            background: #0f172a;
            color: #ffffff;
            padding: 3.5px 8px;
            border-radius: 4px;
            font-size: 8.6pt;
            font-weight: 800;
            text-transform: uppercase;
            margin: 2px 0 6px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 6px;
        }
        .q-block {
            margin-bottom: 8px;
            padding: 0 2px 6px 0;
            border-bottom: 1px dashed #e2e8f0;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .q-text {
            font-weight: 700;
            margin-bottom: 3px;
            padding-right: 2px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .q-opts {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: 2px 8px;
            font-size: 8.4pt;
            padding: 0 2px 0 11px;
        }
        .q-opts > div {
            min-width: 0;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .ans-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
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
        #questionPool, #paperHeaderTpl, #answerKeyTpl {
            display: none;
        }
        @media print {
            body { background: #ffffff; }
            .no-print-bar { display: none !important; }
            #pagesContainer { padding: 0; gap: 0; }
            .a4-page {
                box-shadow: none;
                page-break-after: always;
                break-after: page;
            }
            .a4-page:last-child {
                page-break-after: auto;
                break-after: auto;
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
        <div style="display:flex; align-items:center; gap:8px;">
            <button type="button" class="btn-back" onclick="window.print()" style="border:none; cursor:pointer;">
                <i class="fas fa-print"></i> Print
            </button>
            <button type="button" id="btnDownloadPdf" class="btn-print" onclick="downloadOfflineExamPdf()">
                <i class="fas fa-download"></i> Download PDF
            </button>
        </div>
    </div>

    <!-- Header Template -->
    <div id="paperHeaderTpl">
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
    </div>

    <?php if ($total_questions === 0): ?>
        <div id="pagesContainer">
            <div class="a4-page">
                <div id="emptyHeaderMount"></div>
                <div style="text-align:center; padding:40px; color:#64748b; border:1px dashed #cbd5e1; border-radius:10px; margin-top:20px;">
                    No matching questions found in Question Bank for the selected Group and Subject counts. Please go back and adjust your selection.
                </div>
            </div>
        </div>
        <script>
            document.getElementById('emptyHeaderMount').innerHTML = document.getElementById('paperHeaderTpl').innerHTML;
        </script>
    <?php else: ?>
        <!-- Hidden Question Pool paginated into exact discrete A4 2-column pages -->
        <div id="questionPool">
            <?php
            $q_num = 1;
            $ans_list = [];
            foreach ($sections as $sec):
            ?>
                <div class="sec-heading" data-type="heading">
                    <span><?php echo htmlspecialchars($sec['subject']); ?></span>
                    <span><?php echo count($sec['questions']); ?> Qs</span>
                </div>
                <?php foreach ($sec['questions'] as $q):
                    $ans_list[] = ['num' => $q_num, 'ans' => $q['correct_option'], 'sub' => $sec['subject']];
                ?>
                    <div class="q-block" data-type="question">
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
            <div id="answerKeyTpl">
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

        <div id="pagesContainer"></div>

        <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
        <script>
            var SCHOOL_NAME_TXT = <?php echo json_encode($school_name); ?>;
            var EXAM_TITLE_TXT  = <?php echo json_encode($exam_title); ?>;
            var PDF_FILE_NAME   = <?php echo json_encode(preg_replace('/[^a-z0-9]+/i', '-', strtolower($exam_title)) . '.pdf'); ?>;

            function createA4Page(pageNo, isFirstPage) {
                var page = document.createElement('div');
                page.className = 'a4-page';

                if (isFirstPage) {
                    var hdrWrap = document.createElement('div');
                    hdrWrap.innerHTML = document.getElementById('paperHeaderTpl').innerHTML;
                    page.appendChild(hdrWrap.firstElementChild);
                } else {
                    var mini = document.createElement('div');
                    mini.className = 'mini-header';
                    var left = document.createElement('span');
                    left.textContent = SCHOOL_NAME_TXT + ' — ' + EXAM_TITLE_TXT;
                    var right = document.createElement('span');
                    right.textContent = 'Page ' + pageNo;
                    mini.appendChild(left);
                    mini.appendChild(right);
                    page.appendChild(mini);
                }

                var cols = document.createElement('div');
                cols.className = 'page-cols';
                var colL = document.createElement('div');
                colL.className = 'col-left';
                var colR = document.createElement('div');
                colR.className = 'col-right';
                cols.appendChild(colL);
                cols.appendChild(colR);
                page.appendChild(cols);

                var footer = document.createElement('div');
                footer.className = 'page-footer';
                var fl = document.createElement('span');
                fl.textContent = SCHOOL_NAME_TXT;
                var fr = document.createElement('span');
                fr.className = 'pg-num-label';
                fr.textContent = 'Page ' + pageNo;
                footer.appendChild(fl);
                footer.appendChild(fr);
                page.appendChild(footer);

                return { page: page, cols: cols, colL: colL, colR: colR, footer: footer };
            }

            function paginatePaper() {
                var container = document.getElementById('pagesContainer');
                var pool = document.getElementById('questionPool');
                if (!container || !pool) return;

                container.innerHTML = '';
                var items = Array.prototype.slice.call(pool.children).map(function(el) {
                    return el.cloneNode(true);
                });

                var pageNo = 1;
                var current = createA4Page(pageNo, true);
                container.appendChild(current.page);

                var activeCol = current.colL;
                var isLeft = true;

                function getMaxColHeight(colWrap) {
                    return colWrap.getBoundingClientRect().height - 4;
                }

                function getColUsedHeight(col) {
                    if (!col.lastElementChild) return 0;
                    var colRect = col.getBoundingClientRect();
                    var lastRect = col.lastElementChild.getBoundingClientRect();
                    var mb = parseFloat(window.getComputedStyle(col.lastElementChild).marginBottom) || 0;
                    return (lastRect.bottom - colRect.top) + mb;
                }

                function advanceColumn() {
                    if (isLeft) {
                        activeCol = current.colR;
                        isLeft = false;
                    } else {
                        pageNo++;
                        current = createA4Page(pageNo, false);
                        container.appendChild(current.page);
                        activeCol = current.colL;
                        isLeft = true;
                    }
                }

                for (var i = 0; i < items.length; i++) {
                    var el = items[i];
                    var isHeading = el.getAttribute('data-type') === 'heading';
                    var maxH = getMaxColHeight(current.cols);

                    if (isHeading && i + 1 < items.length) {
                        var nextEl = items[i + 1].cloneNode(true);
                        activeCol.appendChild(el);
                        activeCol.appendChild(nextEl);
                        var overflowWithFirst = getColUsedHeight(activeCol) > maxH;
                        activeCol.removeChild(nextEl);
                        if (overflowWithFirst && activeCol.children.length > 1) {
                            activeCol.removeChild(el);
                            advanceColumn();
                            activeCol.appendChild(el);
                        }
                        continue;
                    }

                    activeCol.appendChild(el);
                    if (getColUsedHeight(activeCol) > maxH && activeCol.children.length > 1) {
                        activeCol.removeChild(el);
                        advanceColumn();
                        activeCol.appendChild(el);
                    }
                }

                // Append Answer Key on clean dedicated page(s)
                var ansTpl = document.getElementById('answerKeyTpl');
                if (ansTpl) {
                    pageNo++;
                    var ansPage = document.createElement('div');
                    ansPage.className = 'a4-page';
                    var ansBody = document.createElement('div');
                    ansBody.style.flex = '1';
                    ansBody.style.overflow = 'hidden';
                    ansBody.innerHTML = ansTpl.innerHTML;
                    ansPage.appendChild(ansBody);

                    var ansFooter = document.createElement('div');
                    ansFooter.className = 'page-footer';
                    var afl = document.createElement('span');
                    afl.textContent = SCHOOL_NAME_TXT + ' — Answer Key';
                    var afr = document.createElement('span');
                    afr.className = 'pg-num-label';
                    afr.textContent = 'Page ' + pageNo;
                    ansFooter.appendChild(afl);
                    ansFooter.appendChild(afr);
                    ansPage.appendChild(ansFooter);
                    container.appendChild(ansPage);
                }

                // Update "Page X of Y"
                var allPages = container.querySelectorAll('.a4-page');
                var totalPages = allPages.length;
                allPages.forEach(function(p, idx) {
                    var lbl = p.querySelector('.pg-num-label');
                    if (lbl) lbl.textContent = 'Page ' + (idx + 1) + ' of ' + totalPages;
                    var miniRight = p.querySelector('.mini-header span:last-child');
                    if (miniRight) miniRight.textContent = 'Page ' + (idx + 1) + ' of ' + totalPages;
                });
            }

            async function downloadOfflineExamPdf() {
                var btn = document.getElementById('btnDownloadPdf');
                var pages = document.querySelectorAll('#pagesContainer .a4-page');
                if (!pages.length || typeof window.html2canvas === 'undefined' || !window.jspdf || !window.jspdf.jsPDF) {
                    window.print();
                    return;
                }

                var origHtml = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating PDF...';

                try {
                    if (document.fonts && document.fonts.ready) {
                        await document.fonts.ready;
                    }
                    var jsPDF = window.jspdf.jsPDF;
                    var pdf = new jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait', compress: true });

                    for (var i = 0; i < pages.length; i++) {
                        var pageEl = pages[i];
                        var origShadow = pageEl.style.boxShadow;
                        pageEl.style.boxShadow = 'none';

                        var canvas = await window.html2canvas(pageEl, {
                            scale: 2,
                            useCORS: true,
                            backgroundColor: '#ffffff',
                            scrollX: 0,
                            scrollY: 0,
                            x: 0,
                            y: 0,
                            width: pageEl.offsetWidth,
                            height: pageEl.offsetHeight,
                            windowWidth: Math.max(document.documentElement.clientWidth, pageEl.offsetWidth + 40)
                        });

                        pageEl.style.boxShadow = origShadow;
                        var imgData = canvas.toDataURL('image/jpeg', 0.96);
                        if (i > 0) pdf.addPage('a4', 'portrait');
                        pdf.addImage(imgData, 'JPEG', 0, 0, 210, 297, undefined, 'FAST');
                    }

                    pdf.save(PDF_FILE_NAME);
                } catch (err) {
                    window.print();
                } finally {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
            }

            if (document.fonts && document.fonts.ready) {
                document.fonts.ready.then(paginatePaper);
            } else {
                window.addEventListener('load', paginatePaper);
            }
            window.addEventListener('DOMContentLoaded', paginatePaper);
        </script>
    <?php endif; ?>
</body>
</html>
