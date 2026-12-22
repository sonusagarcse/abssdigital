<?php
// pyq/index.php - Public Previous Year Question Papers (PYQ) Library & Paid Store
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/seo_helper.php';

$conn = getDB();
$settings = getAllSettings();

$selected_exam = trim($_GET['exam'] ?? 'all');
$selected_year = (int)($_GET['year'] ?? 0);
$selected_type = trim($_GET['type'] ?? 'all');
$search_q = trim($_GET['q'] ?? '');

// Fetch distinct exams & years for filters
$exams_list = [];
$e_res = $conn->query("SELECT DISTINCT exam_name FROM pyqs WHERE status = 'active' ORDER BY exam_name ASC");
if ($e_res) {
    while ($r = $e_res->fetch_assoc()) $exams_list[] = $r['exam_name'];
}

$years_list = [];
$y_res = $conn->query("SELECT DISTINCT exam_year FROM pyqs WHERE status = 'active' ORDER BY exam_year DESC");
if ($y_res) {
    while ($r = $y_res->fetch_assoc()) $years_list[] = (int)$r['exam_year'];
}

// Build filtered query
$where = "status = 'active'";
$types = "";
$params = [];

if ($selected_exam !== 'all' && !empty($selected_exam)) {
    $where .= " AND exam_name = ?";
    $types .= "s";
    $params[] = $selected_exam;
}
if ($selected_year > 0) {
    $where .= " AND exam_year = ?";
    $types .= "i";
    $params[] = $selected_year;
}
if ($selected_type === 'free') {
    $where .= " AND is_paid = 0";
} elseif ($selected_type === 'paid') {
    $where .= " AND is_paid = 1";
}
if (!empty($search_q)) {
    $where .= " AND (title LIKE ? OR exam_name LIKE ? OR subject LIKE ?)";
    $like = "%$search_q%";
    $types .= "sss";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$stmt = $conn->prepare("SELECT * FROM pyqs WHERE $where ORDER BY exam_year DESC, created_at DESC");
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$pyqs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$unlocked_ids = $_SESSION['unlocked_pyqs'] ?? [];
$unlocked_tokens = $_SESSION['unlocked_pyq_tokens'] ?? [];

$base_url = get_base_url();
$page_title = "Previous Year Question Papers (PYQ) | Netarhat, Sainik, Navodaya & Simultala | ABSS";
$page_desc = "Download previous year question papers (PYQ) with exam & year filters for Netarhat Vidyalaya, Sainik School, Navodaya Vidyalaya, and Simultala entrance exams.";
$page_keywords = "Netarhat PYQ PDF, Sainik School previous year question paper, Navodaya JNVST PYQ download, Simultala question paper, ABSS Imamganj";
$page_seo_config = ['canonical' => $base_url . '/pyq'];

include __DIR__ . '/../includes/header.php';
?>

<!-- PYQ Hero Section -->
<section style="background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 50%, #1e40af 100%); padding: 68px 0 54px; color: #ffffff; position: relative; overflow: hidden;">
    <div style="position: absolute; top: -100px; right: -100px; width: 380px; height: 380px; background: rgba(56, 189, 248, 0.15); filter: blur(90px); border-radius: 50%; pointer-events: none;"></div>
    <div class="container" style="position: relative; z-index: 2; text-align: center; max-width: 840px;">
        <span style="display: inline-flex; align-items: center; gap: 8px; background: rgba(56, 189, 248, 0.15); border: 1px solid rgba(56, 189, 248, 0.35); color: #38bdf8; padding: 6px 18px; border-radius: 50px; font-size: 0.82rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 16px;">
            <i class="fas fa-file-pdf"></i> Official PYQ Question Bank
        </span>
        <h1 style="font-size: clamp(2rem, 3.5vw, 2.9rem); font-weight: 900; margin: 0 0 14px 0; line-height: 1.15;">
            Previous Year <span style="background: linear-gradient(135deg, #38bdf8, #818cf8); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Question Papers</span>
        </h1>
        <p style="color: #cbd5e1; font-size: 1.02rem; margin: 0 auto 26px; font-weight: 500; line-height: 1.6;">
            Practice real entrance exam papers for Netarhat, Sainik School, Navodaya &amp; Simultala sorted by Exam &amp; Year.
        </p>

        <!-- Filter Bar -->
        <form action="pyq" method="GET" class="pyq-filter-bar">
            <input type="text" name="q" value="<?= htmlspecialchars($search_q) ?>" placeholder="Search question paper..." class="pf-input">
            <select name="exam" class="pf-select">
                <option value="all">All Exams</option>
                <?php foreach ($exams_list as $ex): ?>
                    <option value="<?= htmlspecialchars($ex) ?>" <?= $selected_exam === $ex ? 'selected' : '' ?>><?= htmlspecialchars($ex) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="year" class="pf-select">
                <option value="0">All Years</option>
                <?php foreach ($years_list as $yr): ?>
                    <option value="<?= $yr ?>" <?= $selected_year === $yr ? 'selected' : '' ?>><?= $yr ?></option>
                <?php endforeach; ?>
            </select>
            <select name="type" class="pf-select">
                <option value="all" <?= $selected_type === 'all' ? 'selected' : '' ?>>Free &amp; Paid</option>
                <option value="free" <?= $selected_type === 'free' ? 'selected' : '' ?>>Free Only</option>
                <option value="paid" <?= $selected_type === 'paid' ? 'selected' : '' ?>>Premium Paid</option>
            </select>
            <button type="submit" class="pf-btn"><i class="fas fa-filter"></i> Filter</button>
        </form>
    </div>
</section>

<!-- PYQ Cards Grid -->
<section style="padding: 55px 0 80px; background: #f8fafc;">
    <div class="container">
        <?php if (isset($_GET['locked'])): ?>
            <div style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:14px 20px; border-radius:14px; margin-bottom:24px; font-weight:700; text-align:center;">
                <i class="fas fa-lock"></i> This is a premium PYQ paper. Please complete payment to unlock and download it.
            </div>
        <?php endif; ?>

        <?php if (!empty($pyqs)): ?>
            <div class="pyq-public-grid">
                <?php foreach ($pyqs as $p): 
                    $pid = (int)$p['id'];
                    $is_paid = (int)$p['is_paid'] === 1;
                    $is_unlocked = !$is_paid || in_array($pid, $unlocked_ids);
                    $tok = $unlocked_tokens[$pid] ?? '';
                ?>
                <div class="pyq-public-card">
                    <div class="pyq-card-top">
                        <span class="pyq-exam-badge"><?= htmlspecialchars($p['exam_name']) ?></span>
                        <span class="pyq-year-badge"><?= (int)$p['exam_year'] ?></span>
                    </div>

                    <h2 class="pyq-card-title"><?= htmlspecialchars($p['title']) ?></h2>

                    <div class="pyq-meta-tags">
                        <span><i class="fas fa-graduation-cap"></i> <?= htmlspecialchars($p['class_level']) ?></span>
                        <span><i class="fas fa-book"></i> <?= htmlspecialchars($p['subject']) ?></span>
                        <?php if (!empty($p['file_size'])): ?>
                            <span><i class="fas fa-file-pdf"></i> <?= htmlspecialchars($p['file_size']) ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($p['description'])): ?>
                        <p class="pyq-card-desc"><?= htmlspecialchars($p['description']) ?></p>
                    <?php endif; ?>

                    <div class="pyq-card-footer">
                        <div>
                            <?php if ($is_paid): ?>
                                <?php if ($is_unlocked): ?>
                                    <span class="price-unlocked"><i class="fas fa-unlock"></i> Unlocked</span>
                                <?php else: ?>
                                    <span class="price-tag">₹<?= number_format((float)$p['price'], 0) ?></span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="price-free">FREE</span>
                            <?php endif; ?>
                            <small style="display:block; color:#64748b; font-weight:600; font-size:0.74rem;"><?= number_format((int)$p['downloads']) ?> downloads</small>
                        </div>

                        <?php if ($is_unlocked): ?>
                            <a href="pyq/download?id=<?= $pid ?><?= !empty($tok) ? '&token=' . urlencode($tok) : '' ?>" class="btn-pyq-download">
                                <i class="fas fa-download"></i> Download PDF
                            </a>
                        <?php else: ?>
                            <button type="button" onclick="openPyqPayModal(<?= $pid ?>, '<?= htmlspecialchars(addslashes($p['title'])) ?>', <?= (float)$p['price'] ?>)" class="btn-pyq-buy">
                                <i class="fas fa-lock-open"></i> Buy &amp; Download
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div style="background:#fff; border-radius:24px; padding:60px 24px; text-align:center; border:1px solid #e2e8f0; max-width:580px; margin:0 auto;">
                <i class="fas fa-folder-open" style="font-size:3rem; color:#cbd5e1; margin-bottom:14px;"></i>
                <h3 style="margin:0 0 8px 0; color:#0f172a; font-weight:800;">No Question Papers Found</h3>
                <p style="margin:0 0 20px 0; color:#64748b;">No PYQs matched your selected exam or year filter.</p>
                <a href="pyq" style="display:inline-block; background:#2563eb; color:#fff; padding:10px 22px; border-radius:50px; text-decoration:none; font-weight:800;">View All PYQs</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Payment Modal for Paid PYQs -->
<div id="pyqPayModal" class="pyq-modal-overlay" style="display:none;">
    <div class="pyq-modal-box">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
            <h3 style="margin:0; font-size:1.2rem; font-weight:900; color:#0f172a;"><i class="fas fa-shield-alt" style="color:#2563eb;"></i> Unlock &amp; Download PYQ</h3>
            <button type="button" onclick="closePyqPayModal()" style="background:none; border:none; font-size:1.25rem; color:#64748b; cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>
        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:14px; padding:14px; margin-bottom:18px;">
            <div id="modalPyqTitle" style="font-weight:800; color:#0f172a; font-size:0.95rem; margin-bottom:4px;"></div>
            <div style="font-size:0.85rem; color:#64748b; font-weight:700;">Amount Payable: <strong id="modalPyqPrice" style="color:#16a34a; font-size:1.05rem;"></strong></div>
        </div>

        <form id="pyqPayForm" onsubmit="return startPyqPayment(event);">
            <input type="hidden" id="payPyqId">
            <div style="margin-bottom:12px;">
                <label style="display:block; font-size:0.8rem; font-weight:800; color:#334155; margin-bottom:5px;">Student / Buyer Name *</label>
                <input type="text" id="payBuyerName" required placeholder="Enter full name" style="width:100%; padding:11px 14px; border:1.5px solid #cbd5e1; border-radius:12px; font-family:inherit; box-sizing:border-box;">
            </div>
            <div style="margin-bottom:12px;">
                <label style="display:block; font-size:0.8rem; font-weight:800; color:#334155; margin-bottom:5px;">Mobile Number *</label>
                <input type="tel" id="payBuyerPhone" required pattern="[0-9+\-\s]{10,15}" placeholder="10-digit mobile number" style="width:100%; padding:11px 14px; border:1.5px solid #cbd5e1; border-radius:12px; font-family:inherit; box-sizing:border-box;">
            </div>
            <div style="margin-bottom:18px;">
                <label style="display:block; font-size:0.8rem; font-weight:800; color:#334155; margin-bottom:5px;">Email (Optional)</label>
                <input type="email" id="payBuyerEmail" placeholder="For download receipt" style="width:100%; padding:11px 14px; border:1.5px solid #cbd5e1; border-radius:12px; font-family:inherit; box-sizing:border-box;">
            </div>
            <div id="pyqPayError" style="display:none; background:#fef2f2; color:#991b1b; padding:10px 12px; border-radius:10px; font-size:0.84rem; font-weight:700; margin-bottom:14px;"></div>
            <button type="submit" id="btnPyqPayNow" style="width:100%; background:linear-gradient(135deg,#f59e0b,#ea580c); color:#fff; border:none; padding:13px; border-radius:12px; font-weight:900; font-size:0.98rem; cursor:pointer;">
                <i class="fas fa-lock"></i> Proceed to Pay &amp; Download
            </button>
        </form>
    </div>
</div>

<style>
    .pyq-filter-bar {
        display: grid;
        grid-template-columns: 1.5fr 1fr 0.8fr 0.9fr auto;
        gap: 10px;
        background: rgba(255,255,255,0.1);
        padding: 10px;
        border-radius: 18px;
        border: 1px solid rgba(255,255,255,0.2);
        backdrop-filter: blur(12px);
    }
    .pf-input, .pf-select {
        padding: 10px 14px;
        border-radius: 12px;
        border: none;
        font-family: inherit;
        font-size: 0.88rem;
        font-weight: 600;
        outline: none;
    }
    .pf-btn {
        background: linear-gradient(135deg, #38bdf8, #2563eb);
        color: #fff;
        border: none;
        padding: 10px 20px;
        border-radius: 12px;
        font-weight: 800;
        cursor: pointer;
        white-space: nowrap;
    }
    .pyq-public-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(310px, 1fr));
        gap: 24px;
    }
    .pyq-public-card {
        background: #ffffff;
        border-radius: 22px;
        padding: 24px;
        border: 1px solid #e2e8f0;
        display: flex;
        flex-direction: column;
        box-shadow: 0 6px 20px rgba(15,23,42,0.03);
        transition: transform 0.2s, box-shadow 0.2s;
    }
    .pyq-public-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 14px 30px rgba(15,23,42,0.07);
    }
    .pyq-card-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        margin-bottom: 12px;
    }
    .pyq-exam-badge {
        background: #eff6ff;
        color: #2563eb;
        padding: 4px 12px;
        border-radius: 50px;
        font-size: 0.74rem;
        font-weight: 800;
        text-transform: uppercase;
    }
    .pyq-year-badge {
        background: #0f172a;
        color: #38bdf8;
        padding: 4px 12px;
        border-radius: 50px;
        font-size: 0.78rem;
        font-weight: 900;
    }
    .pyq-card-title {
        font-size: 1.12rem;
        font-weight: 800;
        color: #0f172a;
        margin: 0 0 12px 0;
        line-height: 1.35;
    }
    .pyq-meta-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        font-size: 0.78rem;
        color: #64748b;
        font-weight: 700;
        margin-bottom: 12px;
    }
    .pyq-card-desc {
        font-size: 0.86rem;
        color: #475569;
        line-height: 1.55;
        margin: 0 0 18px 0;
        flex: 1;
    }
    .pyq-card-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-top: 16px;
        margin-top: auto;
        border-top: 1px solid #f1f5f9;
        gap: 12px;
    }
    .price-free { color: #16a34a; font-weight: 900; font-size: 1.05rem; }
    .price-unlocked { color: #0284c7; font-weight: 900; font-size: 0.95rem; }
    .price-tag { color: #0f172a; font-weight: 900; font-size: 1.2rem; }
    .btn-pyq-download {
        background: linear-gradient(135deg, #16a34a, #15803d);
        color: #fff;
        padding: 10px 18px;
        border-radius: 12px;
        text-decoration: none;
        font-weight: 800;
        font-size: 0.85rem;
        display: inline-flex;
        align-items: center;
        gap: 7px;
    }
    .btn-pyq-buy {
        background: linear-gradient(135deg, #f59e0b, #ea580c);
        color: #fff;
        padding: 10px 18px;
        border-radius: 12px;
        border: none;
        cursor: pointer;
        font-weight: 800;
        font-size: 0.85rem;
        display: inline-flex;
        align-items: center;
        gap: 7px;
    }
    .pyq-modal-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.72);
        backdrop-filter: blur(5px);
        z-index: 99999;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .pyq-modal-box {
        background: #fff;
        border-radius: 24px;
        padding: 28px;
        width: 100%;
        max-width: 430px;
        box-shadow: 0 25px 60px rgba(0,0,0,0.3);
    }
    @media (max-width: 900px) {
        .pyq-filter-bar { grid-template-columns: 1fr 1fr; }
        .pf-input { grid-column: span 2; }
        .pf-btn { grid-column: span 2; }
    }
    @media (max-width: 480px) {
        .pyq-public-grid { grid-template-columns: 1fr; }
    }
</style>

<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
<script>
const ACTIVE_PYQ_GATEWAY = <?= json_encode($settings['active_payment_gateway'] ?? 'razorpay') ?>;
function openPyqPayModal(id, title, price) {
    document.getElementById('payPyqId').value = id;
    document.getElementById('modalPyqTitle').textContent = title;
    document.getElementById('modalPyqPrice').textContent = '₹' + Math.round(price);
    document.getElementById('pyqPayError').style.display = 'none';
    document.getElementById('pyqPayModal').style.display = 'flex';
}
function closePyqPayModal() {
    document.getElementById('pyqPayModal').style.display = 'none';
}
function startPyqPayment(e) {
    e.preventDefault();
    var btn = document.getElementById('btnPyqPayNow');
    var errBox = document.getElementById('pyqPayError');
    errBox.style.display = 'none';
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Initializing Payment...';

    var fd = new FormData();
    fd.append('pyq_id', document.getElementById('payPyqId').value);
    fd.append('buyer_name', document.getElementById('payBuyerName').value.trim());
    fd.append('buyer_phone', document.getElementById('payBuyerPhone').value.trim());
    fd.append('buyer_email', document.getElementById('payBuyerEmail').value.trim());

    if (ACTIVE_PYQ_GATEWAY === 'cashfree') {
        fetch('pyq/cashfree_order.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (!data.success) throw new Error(data.message || 'Could not initiate Cashfree order.');
                const cashfree = Cashfree({ mode: data.mode || 'sandbox' });
                const isLocal = window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1';
                cashfree.checkout({
                    paymentSessionId: data.payment_session_id,
                    redirectTarget: isLocal ? '_modal' : '_self'
                }).then(function(result) {
                    if (result && result.error) {
                        errBox.textContent = result.error.message || 'Payment cancelled or failed.';
                        errBox.style.display = 'block';
                    } else if (result && (result.paymentDetails || result.redirect)) {
                        window.location.href = 'pyq/cashfree_verify.php?order_id=' + encodeURIComponent(data.order_id) + '&token=' + encodeURIComponent(data.download_token);
                    }
                });
            })
            .catch(err => {
                errBox.textContent = err.message;
                errBox.style.display = 'block';
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-lock"></i> Proceed to Pay &amp; Download';
            });
        return false;
    }

    fetch('pyq/razorpay_order.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                throw new Error(data.message || 'Could not initiate Razorpay order.');
            }
            var options = {
                key: data.key_id,
                amount: data.amount_paise,
                currency: 'INR',
                name: 'ABSS Question Bank',
                description: data.pyq_title,
                order_id: data.order_id,
                prefill: {
                    name: document.getElementById('payBuyerName').value.trim(),
                    email: document.getElementById('payBuyerEmail').value.trim(),
                    contact: document.getElementById('payBuyerPhone').value.trim()
                },
                handler: function (response) {
                    var vfd = new FormData();
                    vfd.append('pyq_id', data.pyq_id);
                    vfd.append('download_token', data.download_token);
                    vfd.append('razorpay_order_id', response.razorpay_order_id);
                    vfd.append('razorpay_payment_id', response.razorpay_payment_id);
                    vfd.append('razorpay_signature', response.razorpay_signature);

                    fetch('pyq/verify_payment.php', { method: 'POST', body: vfd })
                        .then(r => r.json())
                        .then(vRes => {
                            if (vRes.success) {
                                closePyqPayModal();
                                window.location.href = vRes.download_url;
                                setTimeout(function() { window.location.reload(); }, 1500);
                            } else {
                                errBox.textContent = vRes.message || 'Payment verification failed.';
                                errBox.style.display = 'block';
                            }
                        });
                },
                modal: {
                    ondismiss: function () {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-lock"></i> Proceed to Pay &amp; Download';
                    }
                }
            };
            var rzp = new Razorpay(options);
            rzp.open();
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-lock"></i> Proceed to Pay &amp; Download';
        })
        .catch(err => {
            errBox.textContent = err.message;
            errBox.style.display = 'block';
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-lock"></i> Proceed to Pay &amp; Download';
        });
    return false;
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
