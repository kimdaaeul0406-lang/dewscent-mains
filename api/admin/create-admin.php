<?php
// 출력 버퍼링 시작 (모든 출력을 잡아서 JSON만 반환)
ob_start();

// 에러 리포팅
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// 오류 발생 시 JSON 형식으로 응답하기 위한 최상위 에러 핸들러
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== NULL && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        ob_clean(); // 모든 출력 제거
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode([
            'ok' => false, 
            'message' => '서버 오류가 발생했습니다: ' . $error['message'],
            'error_type' => $error['type'],
            'error_file' => $error['file'],
            'error_line' => $error['line']
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
});

error_log('[Create Admin API] ========== 요청 시작 ==========');
error_log('[Create Admin API] Request URI: ' . $_SERVER['REQUEST_URI']);
error_log('[Create Admin API] Request Method: ' . $_SERVER['REQUEST_METHOD']);

// config.php를 먼저 require하여 세션 설정이 적용되도록
require_once __DIR__ . '/../../includes/config.php';

// 세션이 시작되지 않았으면 시작
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_log('[Create Admin API] Session ID: ' . session_id());
error_log('[Create Admin API] Session Status: ' . (session_status() === PHP_SESSION_ACTIVE ? 'ACTIVE' : 'INACTIVE'));

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/db_setup.php';

header('Content-Type: application/json; charset=utf-8');

// 테이블 자동 생성
try {
    ensure_tables_exist();
    error_log('[Create Admin API] Tables ensured');
} catch (Exception $e) {
    error_log('[Create Admin API] Table creation error: ' . $e->getMessage());
}

// 레벨 3(슈퍼 관리자)만 접근 가능
require_once __DIR__ . '/../../admin/guard.php';

if (!ensure_admin_level_api(3)) {
    exit;
}

error_log('[Create Admin API] Access granted - continuing');

$method = $_SERVER['REQUEST_METHOD'];

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'POST 메서드만 지원합니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$jsonInput = @file_get_contents('php://input');
if ($jsonInput === false) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => '요청 데이터를 읽을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

error_log('[Create Admin API] Raw input: ' . substr($jsonInput, 0, 200));

$data = json_decode($jsonInput, true);

// JSON 디코딩 오류 확인
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'JSON 형식 오류: ' . json_last_error_msg()], JSON_UNESCAPED_UNICODE);
    exit;
}

$name = trim($data['name'] ?? '');
$email = trim($data['email'] ?? '');
$password = trim($data['password'] ?? '');
$level = isset($data['level']) ? (int)$data['level'] : 1;

error_log('[Create Admin API] Parsed data: name=' . $name . ', email=' . $email . ', level=' . $level);

// 유효성 검사
if (!$name || !$email || !$password) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => '이름, 이메일, 비밀번호를 모두 입력해주세요.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($level < 1 || $level > 3) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => '레벨은 1~3 사이여야 합니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (strlen($password) < 6) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => '비밀번호는 6자 이상이어야 합니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // 이메일 중복 체크
    $exists = db()->fetchOne(
        "SELECT id FROM users WHERE email = ? LIMIT 1",
        [$email]
    );
    
    if ($exists) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => '이미 사용 중인 이메일입니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // 비밀번호 해시
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    
    // DB 연결 확인
    try {
        $conn = db()->getConnection();
        error_log('[Create Admin API] DB connection OK');
    } catch (Exception $e) {
        throw new Exception('DB 연결 실패: ' . $e->getMessage());
    }
    
    // 관리자 생성 (username, role 컬럼 동적 체크)
    try {
        $columns = db()->fetchAll("SHOW COLUMNS FROM users");
        $columnNames = array_column($columns, 'Field');
        error_log('[Create Admin API] Available columns: ' . implode(', ', $columnNames));
        
        $hasUsername = in_array('username', $columnNames);
        $hasRole = in_array('role', $columnNames);
        
        $insertColumns = ['email', 'password', 'name', 'is_admin'];
        $insertValues = [];
        $placeholders = [];
        
        $insertValues[] = $email;
        $placeholders[] = '?';
        
        $insertValues[] = $hashedPassword;
        $placeholders[] = '?';
        
        $insertValues[] = $name;
        $placeholders[] = '?';
        
        $insertValues[] = $level;
        $placeholders[] = '?';
        
        if ($hasUsername) {
            $insertColumns[] = 'username';
            $insertValues[] = $email; // username은 이메일과 동일하게 설정
            $placeholders[] = '?';
        }
        
        if ($hasRole) {
            $insertColumns[] = 'role';
            $insertValues[] = 'admin'; // role은 admin으로 설정
            $placeholders[] = '?';
        }
        
        // created_at은 NOW() 함수 사용
        $insertColumns[] = 'created_at';
        $placeholders[] = 'NOW()';
        
        $sql = "INSERT INTO users (" . implode(', ', $insertColumns) . ") VALUES (" . implode(', ', $placeholders) . ")";
        
        error_log('[Create Admin API] SQL: ' . $sql);
        error_log('[Create Admin API] Values: ' . json_encode(array_map(function($v) { 
            return is_string($v) && strlen($v) > 50 ? substr($v, 0, 50) . '...' : $v; 
        }, $insertValues)));
        
        // 트랜잭션 시작
        $conn->beginTransaction();
        
        try {
            $stmt = $conn->prepare($sql);
            $result = $stmt->execute($insertValues);
            
            if (!$result) {
                $errorInfo = $stmt->errorInfo();
                throw new Exception('INSERT 실행 실패: ' . ($errorInfo[2] ?? '알 수 없는 오류'));
            }
            
            $userId = (int)$conn->lastInsertId();
            error_log('[Create Admin API] lastInsertId: ' . $userId);
            
            if ($userId <= 0) {
                throw new Exception('lastInsertId가 0 이하입니다. INSERT가 실패했을 수 있습니다.');
            }
            
            // 트랜잭션 커밋
            $conn->commit();
            error_log('[Create Admin API] Transaction committed successfully');
            
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('[Create Admin API] Transaction rolled back: ' . $e->getMessage());
            throw $e;
        }
        
    } catch (PDOException $e) {
        error_log('[Create Admin API] PDO Exception: Code=' . $e->getCode() . ', Message=' . $e->getMessage());
        throw new Exception('DB 작업 실패: ' . $e->getMessage() . ' (Code: ' . $e->getCode() . ')');
    }
    
    // 출력 버퍼 정리 후 JSON 반환
    ob_clean();
    
    echo json_encode([
        'ok' => true,
        'message' => '관리자가 생성되었습니다.',
        'user' => [
            'id' => $userId,
            'name' => $name,
            'email' => $email,
            'level' => $level
        ]
    ], JSON_UNESCAPED_UNICODE);
    
    ob_end_flush();
    exit;
    
} catch (PDOException $e) {
    ob_clean(); // 모든 출력 제거
    
    http_response_code(500);
    $errorMsg = '관리자 생성 중 오류가 발생했습니다.';
    error_log('[Create Admin API] PDO Error: [' . $e->getCode() . '] ' . $e->getMessage());
    error_log('[Create Admin API] Stack trace: ' . $e->getTraceAsString());
    
    if (defined('APP_DEBUG') && APP_DEBUG) {
        $errorMsg .= ' [PDO Error: ' . $e->getCode() . '] ' . $e->getMessage();
    }
    
    echo json_encode([
        'ok' => false, 
        'message' => $errorMsg,
        'error_code' => $e->getCode(),
        'error_message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    
    ob_end_flush();
    exit;
} catch (Exception $e) {
    ob_clean(); // 모든 출력 제거
    
    http_response_code(500);
    $errorMsg = '관리자 생성 중 오류가 발생했습니다.';
    error_log('[Create Admin API] Error: ' . $e->getMessage());
    error_log('[Create Admin API] Stack trace: ' . $e->getTraceAsString());
    
    if (defined('APP_DEBUG') && APP_DEBUG) {
        $errorMsg .= ' ' . $e->getMessage();
    }
    
    echo json_encode([
        'ok' => false, 
        'message' => $errorMsg,
        'error_message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    
    ob_end_flush();
    exit;
}

