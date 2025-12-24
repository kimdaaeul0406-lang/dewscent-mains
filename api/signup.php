<?php
// 에러 리포팅 (디버깅용)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// 최상위 에러 핸들러 등록 (fatal error 캐치용)
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'message' => '서버 오류가 발생했습니다. (Fatal Error)',
            'error' => defined('APP_DEBUG') && APP_DEBUG ? $error['message'] : null
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
});

error_log('[Signup API] ========== 회원가입 요청 시작 ==========');
error_log('[Signup API] Request URI: ' . ($_SERVER['REQUEST_URI'] ?? 'N/A'));
error_log('[Signup API] Request Method: ' . ($_SERVER['REQUEST_METHOD'] ?? 'N/A'));

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/db_setup.php';

error_log('[Signup API] APP_DEBUG: ' . (defined('APP_DEBUG') && APP_DEBUG ? 'true' : 'false'));

// 세션이 시작되지 않았으면 시작
if (session_status() === PHP_SESSION_NONE) {
    session_start();
    error_log('[Signup API] 세션 시작됨');
}

error_log('[Signup API] Session ID: ' . session_id());

// 테이블 자동 생성
try {
    ensure_tables_exist();
    error_log('[Signup API] 테이블 확인 완료');
} catch (Exception $e) {
    error_log('[Signup API] 테이블 생성 오류: ' . $e->getMessage());
}

header('Content-Type: application/json; charset=utf-8');

$username = trim($_POST['username'] ?? '');
$email    = trim($_POST['email'] ?? '');
$password = trim($_POST['password'] ?? '');

error_log('[Signup API] 입력 데이터: username=' . $username . ', email=' . $email . ', password_length=' . strlen($password));

// AJAX 요청인지 확인 (X-Requested-With 헤더 또는 Accept 헤더 확인)
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
          strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

function sendJsonResponse(bool $ok, string $message, array $data = []): void {
  $response = [
    'ok' => $ok,
    'message' => $message
  ];
  // $data 배열의 키-값을 response에 병합
  foreach ($data as $key => $value) {
    $response[$key] = $value;
  }
  echo json_encode($response, JSON_UNESCAPED_UNICODE);
  exit;
}

function redirect_to_index(string $error = null): void {
  if ($error) {
    $_SESSION['signup_error'] = $error;
  }
  $baseUrl = rtrim(SITE_URL, '/');
  header("Location: {$baseUrl}/index.php");
  exit;
}

if (!$username || !$email || !$password) {
  if ($isAjax) {
    sendJsonResponse(false, '필수 값을 모두 입력해주세요.');
  } else {
    redirect_to_index('필수 값을 모두 입력해주세요.');
  }
}

// 이메일 중복 체크
$exists = db()->fetchOne(
  "SELECT id FROM users WHERE email = ? LIMIT 1",
  [$email]
);
if ($exists) {
  if ($isAjax) {
    sendJsonResponse(false, '이미 가입된 이메일입니다.\n로그인 후 이용해주세요.');
  } else {
    redirect_to_index('이미 가입된 이메일입니다.\n로그인 후 이용해주세요.');
  }
}

// 비밀번호 해시 생성 (기존 평문 데이터와 호환을 위해 로그인 시에는 평문도 허용)
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

try {
  error_log('[Signup API] DB 연결 확인 시작');
  
  // 데이터베이스 연결 확인
  $conn = db()->getConnection();
  if (!$conn) {
    throw new Exception('데이터베이스 연결에 실패했습니다.');
  }
  error_log('[Signup API] DB 연결 성공');
  
  // 데이터베이스 트랜잭션 시작
  $conn->beginTransaction();
  error_log('[Signup API] 트랜잭션 시작');

  // 회원 저장 (insert 함수가 lastInsertId를 반환)
  // 컬럼 순서: id, email, password, name, phone, address, is_admin, created_at, updated_at
  error_log('[Signup API] INSERT 시작: email=' . $email . ', name=' . $username);
  
  // users 테이블의 컬럼 확인
  $columns = db()->fetchAll("SHOW COLUMNS FROM users");
  $columnNames = array_column($columns, 'Field');
  error_log('[Signup API] users 테이블 컬럼: ' . implode(', ', $columnNames));
  
  // INSERT 쿼리 동적 생성
  $insertColumns = ['email', 'password', 'name'];
  $insertValues = [$email, $hashedPassword, $username];
  
  // username 컬럼이 있으면 포함
  if (in_array('username', $columnNames)) {
    error_log('[Signup API] username 컬럼이 존재함 - username 포함');
    $insertColumns[] = 'username';
    $insertValues[] = $username;
  }
  
  // role 컬럼이 있으면 포함 (기본값: 'user')
  if (in_array('role', $columnNames)) {
    error_log('[Signup API] role 컬럼이 존재함 - role 포함');
    $insertColumns[] = 'role';
    $insertValues[] = 'user';
  }
  
  // created_at 추가 (SQL 함수이므로 placeholder 없이 직접 사용)
  $insertColumns[] = 'created_at';
  
  // INSERT 쿼리 생성
  $columnsStr = implode(', ', $insertColumns);
  $placeholders = str_repeat('?, ', count($insertValues)) . 'NOW()';
  
  $sql = "INSERT INTO users ({$columnsStr}) VALUES ({$placeholders})";
  error_log('[Signup API] INSERT SQL: ' . $sql);
  error_log('[Signup API] INSERT 값: ' . json_encode($insertValues));
  
  $userId = db()->insert($sql, $insertValues);

  error_log('[Signup API] INSERT 완료: userId=' . ($userId ?? 'NULL'));

  // lastInsertId 확인
  if (!$userId || $userId <= 0) {
    $errorInfo = db()->getErrorInfo();
    error_log('[Signup API] lastInsertId 실패: userId=' . ($userId ?? 'NULL') . ', errorInfo=' . json_encode($errorInfo));
    throw new Exception('회원가입 후 사용자 ID를 가져올 수 없습니다. (userId: ' . ($userId ?? 'NULL') . ')');
  }

  // 트랜잭션 커밋
  $conn->commit();
  error_log('[Signup API] 트랜잭션 커밋 완료: userId=' . $userId);

  // DB에 실제로 저장되었는지 확인
  $savedUser = db()->fetchOne(
    "SELECT id, email, name FROM users WHERE id = ? LIMIT 1",
    [$userId]
  );
  
  if (!$savedUser) {
    error_log('[Signup API] ❌ DB 저장 확인 실패: userId=' . $userId . '로 조회된 사용자가 없습니다.');
    throw new Exception('회원가입이 완료되었지만 데이터베이스에 저장되지 않았습니다.');
  }
  
  error_log('[Signup API] ✅ DB 저장 확인 완료: userId=' . $savedUser['id'] . ', email=' . $savedUser['email'] . ', name=' . $savedUser['name']);

  // 자동 로그인 & 플래시 메시지
  error_log('[Signup API] 세션 설정 시작');
  session_regenerate_id(true); // 세션 고정 공격 방지
  $_SESSION['user_id'] = $userId;
  $_SESSION['username'] = $username;
  $_SESSION['email'] = $email;
  $_SESSION['role'] = 'user';
  $_SESSION['signup_success'] = true;
  error_log('[Signup API] 세션 설정 완료: user_id=' . $userId);

  if ($isAjax) {
    error_log('[Signup API] AJAX 응답 전송: 성공');
    sendJsonResponse(true, '회원가입이 완료되었습니다!', [
      'user' => [
        'id' => $userId,
        'name' => $username,
        'email' => $email,
        'role' => 'user'
      ]
    ]);
  } else {
    error_log('[Signup API] 리다이렉트');
    redirect_to_index();
  }
} catch (PDOException $e) {
  // PDO 예외 처리
  if (isset($conn)) {
    try {
      $conn->rollBack();
      error_log('[Signup API] 트랜잭션 롤백 완료');
    } catch (Exception $rollbackError) {
      error_log('[Signup API] 트랜잭션 롤백 오류: ' . $rollbackError->getMessage());
    }
  }
  
  // PDO 에러 정보
  $errorInfo = $e->errorInfo ?? ['', '', ''];
  $errorCode = $errorInfo[0] ?? '';
  $errorCode2 = $errorInfo[1] ?? '';
  $errorMsg = $errorInfo[2] ?? $e->getMessage();
  
  // 상세한 에러 로그
  error_log('[Signup API] ❌ PDO 예외 발생');
  error_log('[Signup API] PDO 에러 코드: ' . $errorCode . ' / ' . $errorCode2);
  error_log('[Signup API] PDO 에러 메시지: ' . $errorMsg);
  error_log('[Signup API] 예외 메시지: ' . $e->getMessage());
  error_log('[Signup API] 예외 스택: ' . $e->getTraceAsString());
  error_log('[Signup API] 입력 데이터: username=' . $username . ', email=' . $email);
  
  // 에러 메시지 생성
  $errorMessage = '회원가입 중 오류가 발생했습니다. 다시 시도해주세요.';
  
  // 임시로 항상 상세 에러 표시 (디버깅용)
  $errorMessage .= ' [PDO Error: ' . $errorCode . '] ' . $errorMsg;
  
  if ($isAjax) {
    sendJsonResponse(false, $errorMessage, [
      'debug' => [
        'pdo_code' => $errorCode,
        'pdo_code2' => $errorCode2,
        'pdo_message' => $errorMsg,
        'exception' => $e->getMessage()
      ]
    ]);
  } else {
    redirect_to_index($errorMessage);
  }
} catch (Exception $e) {
  // 일반 예외 처리
  if (isset($conn)) {
    try {
      $conn->rollBack();
      error_log('[Signup API] 트랜잭션 롤백 완료');
    } catch (Exception $rollbackError) {
      error_log('[Signup API] 트랜잭션 롤백 오류: ' . $rollbackError->getMessage());
    }
  }
  
  // 상세한 에러 로그
  error_log('[Signup API] ❌ 일반 예외 발생');
  error_log('[Signup API] 예외 타입: ' . get_class($e));
  error_log('[Signup API] 예외 메시지: ' . $e->getMessage());
  error_log('[Signup API] 예외 스택: ' . $e->getTraceAsString());
  error_log('[Signup API] 입력 데이터: username=' . $username . ', email=' . $email);
  
  // 에러 메시지 생성
  $errorMessage = '회원가입 중 오류가 발생했습니다. 다시 시도해주세요.';
  
  // 임시로 항상 상세 에러 표시 (디버깅용)
  $errorMessage .= ' (' . get_class($e) . ': ' . $e->getMessage() . ')';
  
  if ($isAjax) {
    sendJsonResponse(false, $errorMessage, [
      'debug' => [
        'exception_type' => get_class($e),
        'exception_message' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
      ]
    ]);
  } else {
    redirect_to_index($errorMessage);
  }
}