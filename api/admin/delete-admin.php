<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../admin/guard.php';

header('Content-Type: application/json; charset=utf-8');

// 레벨 3(슈퍼 관리자)만 접근 가능
if (!ensure_admin_level_api(3)) {
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'POST 메서드만 지원합니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$adminId = isset($data['id']) ? (int)$data['id'] : 0;

// 유효성 검사
if (!$adminId) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => '관리자 ID가 필요합니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 자신은 삭제 불가
$currentUserId = $_SESSION['user_id'] ?? 0;
if ($adminId === $currentUserId) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => '자신의 계정은 삭제할 수 없습니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // 관리자 존재 확인
    $admin = db()->fetchOne(
        "SELECT id, is_admin FROM users WHERE id = ? AND is_admin >= 1",
        [$adminId]
    );
    
    if (!$admin) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => '관리자를 찾을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // 레벨 3(슈퍼 관리자)는 삭제 불가 (최소 1명 유지)
    $adminLevel = (int)($admin['is_admin'] ?? 0);
    if ($adminLevel >= 3) {
        // 다른 슈퍼 관리자가 있는지 확인
        $otherSuperAdmins = db()->fetchAll(
            "SELECT id FROM users WHERE is_admin >= 3 AND id != ?",
            [$adminId]
        );
        
        if (empty($otherSuperAdmins)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => '최소 1명의 슈퍼 관리자는 유지되어야 합니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
    
    // 관리자를 일반 사용자로 변경 (삭제하지 않음)
    db()->execute(
        "UPDATE users SET is_admin = 0 WHERE id = ?",
        [$adminId]
    );
    
    echo json_encode([
        'ok' => true,
        'message' => '관리자가 일반 사용자로 변경되었습니다.'
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    http_response_code(500);
    $errorMsg = '관리자 삭제 중 오류가 발생했습니다.';
    error_log('[Delete Admin API] Error: ' . $e->getMessage());
    if (defined('APP_DEBUG') && APP_DEBUG) {
        $errorMsg .= ' ' . $e->getMessage();
    }
    echo json_encode(['ok' => false, 'message' => $errorMsg], JSON_UNESCAPED_UNICODE);
}

