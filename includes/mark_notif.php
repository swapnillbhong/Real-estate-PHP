<?php
// includes/mark_notif.php
// AJAX endpoint — mark one or all notifications as read for the current user.
// Accepts POST: mark_id (int) | mark_all=1
// Returns JSON: {"success": bool, "message": string}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$uid = (int)$_SESSION['user_id'];

// ── Mark ALL as read ─────────────────────────────────────────────────────────
if (!empty($_POST['mark_all'])) {
    $pdo->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")
        ->execute([$uid]);
    echo json_encode(['success' => true, 'message' => 'All notifications marked as read']);
    exit;
}

// ── Mark ONE as read ─────────────────────────────────────────────────────────
if (isset($_POST['mark_id'])) {
    $id = (int)$_POST['mark_id'];
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid notification ID']);
        exit;
    }
    $stmt = $pdo->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?");
    $stmt->execute([$id, $uid]);

    if ($stmt->rowCount() === 0) {
        // Either doesn't exist or belongs to another user
        echo json_encode(['success' => false, 'message' => 'Notification not found']);
        exit;
    }

    // Return new unread count so caller can update badge
    $unread = getUnreadCount($pdo, $uid);
    echo json_encode(['success' => true, 'unread_count' => $unread]);
    exit;
}

// ── Unrecognised request ─────────────────────────────────────────────────────
http_response_code(400);
echo json_encode(['success' => false, 'message' => 'No action specified']);
