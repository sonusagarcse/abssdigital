<?php
// pyq/download.php - Secure PYQ File Streamer (Enforces Paid Access Verification)
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/db.php';

$conn = getDB();
$id = (int)($_GET['id'] ?? 0);
$token = trim($_GET['token'] ?? '');
$is_admin_preview = isset($_SESSION['admin_id']) && (int)$_SESSION['admin_id'] > 0 && isset($_GET['admin_preview']);

if ($id <= 0) {
    header("Location: index");
    exit();
}

$sql = $is_admin_preview
    ? "SELECT * FROM pyqs WHERE id = ? LIMIT 1"
    : "SELECT * FROM pyqs WHERE id = ? AND status = 'active' LIMIT 1";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();
$pyq = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pyq) {
    http_response_code(404);
    die("Question paper not found.");
}

// Paid Access Check
if ((int)$pyq['is_paid'] === 1 && !$is_admin_preview) {
    $allowed = in_array($id, $_SESSION['unlocked_pyqs'] ?? []);
    if (!$allowed && !empty($token)) {
        $chk = $conn->prepare("SELECT id FROM pyq_orders WHERE pyq_id = ? AND download_token = ? AND status = 'paid' LIMIT 1");
        $chk->bind_param("is", $id, $token);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $allowed = true;
            $_SESSION['unlocked_pyqs'][] = $id;
            $_SESSION['unlocked_pyq_tokens'][$id] = $token;
        }
        $chk->close();
    }
    if (!$allowed) {
        header("Location: ../pyq?locked=1");
        exit();
    }
}

$abs_path = realpath(__DIR__ . '/../' . $pyq['file_path']);
$uploads_root = realpath(__DIR__ . '/../uploads/pyqs');
if (!$abs_path || !$uploads_root || strpos($abs_path, $uploads_root) !== 0 || !file_exists($abs_path)) {
    http_response_code(404);
    die("File missing on server.");
}

// Increment download count
if (!$is_admin_preview) {
    $d_stmt = $conn->prepare("UPDATE pyqs SET downloads = downloads + 1 WHERE id = ?");
    $d_stmt->bind_param("i", $id);
    $d_stmt->execute();
    $d_stmt->close();
}

$ext = strtolower(pathinfo($abs_path, PATHINFO_EXTENSION));
$mime_map = [
    'pdf' => 'application/pdf',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp'
];
$mime = $mime_map[$ext] ?? 'application/octet-stream';
$safe_name = trim(preg_replace('/[^a-zA-Z0-9_-]+/', '_', $pyq['exam_name'] . '_' . $pyq['exam_year'] . '_' . $pyq['title']), '_') . '.' . $ext;

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $safe_name . '"');
header('Content-Length: ' . filesize($abs_path));
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($abs_path);
exit();
