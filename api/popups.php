<?php
// 오류 발생 시 JSON 형식으로 응답하기 위한 최상위 에러 핸들러
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== NULL && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => '서버 오류가 발생했습니다: ' . $error['message']], JSON_UNESCAPED_UNICODE);
        exit;
    }
});

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/db_setup.php';

header('Content-Type: application/json; charset=utf-8');

try {
    ensure_tables_exist();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => '테이블 초기화 오류: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        try {
            $popups = db()->fetchAll(
                "SELECT id, title, content, link, image_url as imageUrl, `order`, active, 
                        start_date as startDate, end_date as endDate
                 FROM popups 
                 ORDER BY `order` ASC"
            );
            echo json_encode($popups, JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            http_response_code(500);
            error_log('팝업 조회 오류: ' . $e->getMessage() . ' | Trace: ' . $e->getTraceAsString());
            echo json_encode(['ok' => false, 'message' => '팝업 조회 중 오류가 발생했습니다.'], JSON_UNESCAPED_UNICODE);
        }
        break;
        
    case 'POST':
    case 'PUT':
        // 입력 크기 체크 (post_max_size 확인)
        $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
        $postMaxSize = ini_get('post_max_size');
        $postMaxBytes = (int)$postMaxSize;
        if (strpos($postMaxSize, 'M') !== false) {
            $postMaxBytes *= 1024 * 1024;
        } elseif (strpos($postMaxSize, 'K') !== false) {
            $postMaxBytes *= 1024;
        }
        
        if ($contentLength > $postMaxBytes) {
            http_response_code(413);
            echo json_encode(['ok' => false, 'message' => '요청 데이터가 너무 큽니다. 이미지 크기를 줄여주세요.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $jsonInput = @file_get_contents('php://input');
        if ($jsonInput === false) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => '요청 데이터를 읽을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $data = json_decode($jsonInput, true);
        
        // JSON 디코딩 오류 확인
        if (json_last_error() !== JSON_ERROR_NONE) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'JSON 형식 오류: ' . json_last_error_msg()], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // 필수 필드 확인
        if (empty($data['title'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => '제목은 필수 항목입니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // PUT 요청 시 ID 확인
        if ($method === 'PUT' && empty($data['id'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => '팝업 ID가 필요합니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // base64 이미지 크기 검증 (최대 5MB, base64는 약 33% 더 큼)
        if (!empty($data['imageUrl']) && strpos($data['imageUrl'], 'data:image') === 0) {
            $base64Length = strlen($data['imageUrl']);
            // base64는 원본의 약 4/3 크기이므로, 5MB 이미지는 약 6.67MB의 base64 문자열
            if ($base64Length > 7 * 1024 * 1024) { // 7MB 제한
                http_response_code(400);
                echo json_encode(['ok' => false, 'message' => '이미지 크기가 너무 큽니다. 최대 5MB까지 업로드 가능합니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        
        try {
            if ($method === 'POST') {
                db()->insert(
                    "INSERT INTO popups (title, content, link, image_url, `order`, active, start_date, end_date) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $data['title'] ?? '',
                        $data['content'] ?? null,
                        $data['link'] ?? null,
                        $data['imageUrl'] ?? null,
                        $data['order'] ?? 0,
                        $data['active'] ?? 1,
                        $data['startDate'] ?? null,
                        $data['endDate'] ?? null
                    ]
                );
            } else {
                db()->execute(
                    "UPDATE popups SET title = ?, content = ?, link = ?, image_url = ?, `order` = ?, active = ?, start_date = ?, end_date = ? WHERE id = ?",
                    [
                        $data['title'] ?? '',
                        $data['content'] ?? null,
                        $data['link'] ?? null,
                        $data['imageUrl'] ?? null,
                        $data['order'] ?? 0,
                        $data['active'] ?? 1,
                        $data['startDate'] ?? null,
                        $data['endDate'] ?? null,
                        $data['id']
                    ]
                );
            }
            echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            http_response_code(500);
            // 상세 오류 메시지 표시 (디버깅용)
            $errorMessage = '팝업 저장 중 오류가 발생했습니다: ' . $e->getMessage();
            error_log('팝업 저장 오류: ' . $e->getMessage() . ' | Trace: ' . $e->getTraceAsString());
            echo json_encode(['ok' => false, 'message' => $errorMessage], JSON_UNESCAPED_UNICODE);
        }
        break;
        
    case 'DELETE':
        $id = $_GET['id'] ?? 0;
        try {
            if (empty($id)) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'message' => '팝업 ID가 필요합니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            db()->execute("DELETE FROM popups WHERE id = ?", [$id]);
            echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            http_response_code(500);
            error_log('팝업 삭제 오류: ' . $e->getMessage() . ' | Trace: ' . $e->getTraceAsString());
            echo json_encode(['ok' => false, 'message' => '팝업 삭제 중 오류가 발생했습니다.'], JSON_UNESCAPED_UNICODE);
        }
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['ok' => false, 'message' => '지원하지 않는 메서드입니다.'], JSON_UNESCAPED_UNICODE);
}
