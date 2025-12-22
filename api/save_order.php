<?php
// 🔒 JSON 응답 강제 설정 (최상단, 모든 출력 전)
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// CORS 설정 (필요한 경우)
$allowed_origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
if (strpos($allowed_origin, 'dothome.co.kr') !== false || strpos($allowed_origin, 'localhost') !== false || $allowed_origin === '') {
    header('Access-Control-Allow-Origin: ' . ($allowed_origin ?: '*'));
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Credentials: true');

// OPTIONS 요청 처리 (CORS preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// 출력 버퍼링 시작 (HTML 오류 방지)
ob_start();

// 전역 예외 핸들러 설정 (치명적 오류도 JSON으로 반환)
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        ob_clean();
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'message' => '서버 오류가 발생했습니다.',
            'error' => defined('APP_DEBUG') && APP_DEBUG ? $error['message'] : 'Internal Server Error'
        ], JSON_UNESCAPED_UNICODE);
        ob_end_flush();
        exit;
    }
});

// 🔍 디버그 로그: 요청이 PHP까지 도달하는지 확인 (닷홈 환경 대응)
$raw = file_get_contents("php://input");
$debugLog = date('Y-m-d H:i:s') . " - " . $raw . PHP_EOL;
@file_put_contents(__DIR__ . '/debug.log', $debugLog, FILE_APPEND);

@file_put_contents(__DIR__."/orders_debug.log",
  "\n==== ".date("Y-m-d H:i:s")." ====\n".
  "METHOD=".($_SERVER['REQUEST_METHOD']??'')."\n".
  "CONTENT_TYPE=".($_SERVER['CONTENT_TYPE']??'')."\n".
  "RAW_LEN=".strlen($raw)."\n".
  "RAW_HEAD=".substr($raw,0,300)."\n",
  FILE_APPEND
);

// api/inquiries.php처럼 단순한 구조로 변경
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/db_setup.php';

// 테이블 자동 생성
try {
    ensure_tables_exist();
    error_log('[Orders API] Tables ensured');
} catch (Exception $e) {
    error_log('[Orders API] Table creation error: ' . $e->getMessage());
}

// 공통 함수: 관리자 여부 확인
function is_admin_user() {
    return (!empty($_SESSION['role']) && $_SESSION['role'] === 'admin') || 
           !empty($_SESSION['admin_logged_in']);
}

// 공통 함수: 주문 상태 매핑 (영어 → 한국어)
function map_order_status($status)
{
    $statusMap = [
        'paid' => '결제완료',
        'preparing' => '배송준비중',
        'shipping' => '배송중',
        'delivered' => '배송완료',
        'cancelled' => '취소',
        'cancel_requested' => '취소요청',
        'pending' => '결제대기'
    ];
    return $statusMap[$status] ?? '결제대기';
}

// 공통 함수: 주문 상태 역매핑 (한국어 → 영어)
function reverse_map_order_status($koreanStatus)
{
    $reverseMap = [
        '결제완료' => 'paid',
        '배송준비중' => 'preparing',
        '배송중' => 'shipping',
        '배송완료' => 'delivered',
        '취소' => 'cancelled',
        '취소요청' => 'cancel_requested',
        '결제대기' => 'pending'
    ];
    return $reverseMap[$koreanStatus] ?? 'pending';
}

// 관리자 여부 확인 (공통 함수 사용)
$isAdmin = is_admin_user();

// 주문 취소 시 재고 복구 함수
function restoreOrderStock($orderId) {
    try {
        // 주문 상품 목록 가져오기
        $orderItems = db()->fetchAll(
            "SELECT product_id, quantity, variant_id FROM order_items WHERE order_id = ?",
            [$orderId]
        );
        
        if (empty($orderItems)) {
            if (defined('APP_DEBUG') && APP_DEBUG) {
            error_log("[Orders API] 재고 복구: 주문 상품이 없음 (orderId={$orderId})");
        }
            return;
        }
        
        foreach ($orderItems as $item) {
            $productId = (int)($item['product_id'] ?? 0);
            $quantity = (int)($item['quantity'] ?? 0);
            $variantId = isset($item['variant_id']) ? (int)$item['variant_id'] : null;
            
            if ($quantity <= 0) continue;
            
            if ($variantId) {
                // variant 재고 복구
                db()->execute(
                    "UPDATE product_variants SET stock = stock + ? WHERE id = ?",
                    [$quantity, $variantId]
                );
                if (defined('APP_DEBUG') && APP_DEBUG) {
                    error_log("[Orders API] 재고 복구: variantId={$variantId}, quantity={$quantity}");
                }
            } else if ($productId > 0) {
                // 상품 재고 복구 (variants가 없는 경우)
                db()->execute(
                    "UPDATE products SET stock = stock + ? WHERE id = ?",
                    [$quantity, $productId]
                );
                if (defined('APP_DEBUG') && APP_DEBUG) {
                    error_log("[Orders API] 재고 복구: productId={$productId}, quantity={$quantity}");
                }
            }
        }
        
        if (defined('APP_DEBUG') && APP_DEBUG) {
            error_log("[Orders API] 재고 복구 완료: orderId={$orderId}, items=" . count($orderItems));
        }
    } catch (Exception $e) {
        error_log("[Orders API] 재고 복구 실패: " . $e->getMessage() . " | " . $e->getTraceAsString());
        throw $e;
    }
}

$method = $_SERVER['REQUEST_METHOD'];

// 🔒 WAF 우회: Base64 인코딩된 데이터 디코딩 및 파싱
$action = '';
$requestData = null;

if ($method === 'POST') {
    $rawInput = file_get_contents('php://input');
    
    // 디버그: POST Body가 비어있는지 확인
    if (empty($rawInput)) {
        $emptyLog = date('Y-m-d H:i:s') . " - [ERROR] POST Body가 비어있습니다. REQUEST_METHOD=" . ($_SERVER['REQUEST_METHOD'] ?? 'N/A') . ", CONTENT_TYPE=" . ($_SERVER['CONTENT_TYPE'] ?? 'N/A') . PHP_EOL;
        @file_put_contents(__DIR__ . '/debug.log', $emptyLog, FILE_APPEND);
        error_log('[Orders API] ❌ POST Body가 비어있습니다.');
    } else {
        // JSON 파싱
        $postJson = json_decode($rawInput, true);
        
        // Base64 인코딩된 데이터가 있는지 확인 (하위 호환성)
        if ($postJson && isset($postJson['data']) && !isset($postJson['action'])) {
            // Base64 디코딩
            try {
                $base64Data = $postJson['data'];
                $decodedJson = base64_decode($base64Data, true);
                
                if ($decodedJson === false) {
                    // Base64 디코딩 실패 시 원본 데이터 로그
                    $errorLog = date('Y-m-d H:i:s') . " - [ERROR] Base64 디코딩 실패. data length=" . strlen($base64Data) . ", first 100 chars=" . substr($base64Data, 0, 100) . PHP_EOL;
                    @file_put_contents(__DIR__ . '/debug.log', $errorLog, FILE_APPEND);
                    throw new Exception('Base64 디코딩 실패');
                }
                
                // JavaScript의 btoa(unescape(encodeURIComponent())) 형식 처리
                // 이미 UTF-8이므로 추가 변환 불필요
                $requestData = json_decode($decodedJson, true);
                
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $errorLog = date('Y-m-d H:i:s') . " - [ERROR] JSON 파싱 실패: " . json_last_error_msg() . ", decoded length=" . strlen($decodedJson) . ", first 200 chars=" . substr($decodedJson, 0, 200) . PHP_EOL;
                    @file_put_contents(__DIR__ . '/debug.log', $errorLog, FILE_APPEND);
                    throw new Exception('JSON 파싱 실패: ' . json_last_error_msg());
                }
                
                if ($requestData && isset($requestData['action'])) {
                    $action = trim($requestData['action']);
                }
                
                $decodeLog = date('Y-m-d H:i:s') . " - [SUCCESS] Base64 디코딩 성공. action=" . ($action ?? 'N/A') . ", keys=" . ($requestData ? implode(',', array_keys($requestData)) : 'N/A') . PHP_EOL;
                @file_put_contents(__DIR__ . '/debug.log', $decodeLog, FILE_APPEND);
            } catch (Exception $decodeError) {
                $errorLog = date('Y-m-d H:i:s') . " - [ERROR] Base64 디코딩 실패: " . $decodeError->getMessage() . ", postJson keys=" . ($postJson ? implode(',', array_keys($postJson)) : 'N/A') . PHP_EOL;
                @file_put_contents(__DIR__ . '/debug.log', $errorLog, FILE_APPEND);
                error_log('[Orders API] ❌ Base64 디코딩 실패: ' . $decodeError->getMessage());
                
                // 디코딩 실패 시에도 계속 진행 (하위 호환성)
                $requestData = $postJson;
                if ($requestData && isset($requestData['action'])) {
                    $action = trim($requestData['action']);
                }
            }
        } else {
            // 일반 JSON 형식 (action이 직접 포함된 경우)
            $requestData = $postJson;
            if ($requestData && isset($requestData['action'])) {
                $action = trim($requestData['action']);
            }
            
            $fallbackLog = date('Y-m-d H:i:s') . " - [INFO] 일반 JSON 사용. action=" . ($action ?? 'N/A') . ", keys=" . ($requestData ? implode(',', array_keys($requestData)) : 'N/A') . PHP_EOL;
            @file_put_contents(__DIR__ . '/debug.log', $fallbackLog, FILE_APPEND);
        }
    }
}

// 하위 호환성: POST Body에 action이 없으면 GET에서 가져오기 (기존 코드 호환)
if (empty($action) && isset($_GET['action'])) {
    $action = trim($_GET['action']);
    $fallbackLog = date('Y-m-d H:i:s') . " - [INFO] GET 파라미터에서 action 읽기 (하위 호환성). action=" . $action . PHP_EOL;
    @file_put_contents(__DIR__ . '/debug.log', $fallbackLog, FILE_APPEND);
}

// 무통장 입금 주문을 payment_orders에 저장 (WAF 우회를 위해)
if ($action === 'saveToPaymentOrders' && $method === 'POST') {
    error_log('[Orders API] saveToPaymentOrders: 요청 시작');
    
    // 🔒 WAF 우회: POST Body에서 데이터 읽기 (이미 위에서 Base64 디코딩됨)
    if ($requestData && isset($requestData['orderId'])) {
        // requestData에서 action을 제외한 나머지 데이터 사용
        $data = $requestData;
        unset($data['action']); // action은 이미 사용했으므로 제거
        
        // 🔍 DB 저장 전 변환된 데이터를 debug_final.txt에 저장
        $finalDebugLog = date('Y-m-d H:i:s') . " - [saveToPaymentOrders] 변환된 데이터 (DB 저장 전)\n";
        $finalDebugLog .= "orderId: " . ($data['orderId'] ?? 'N/A') . "\n";
        $finalDebugLog .= "orderName: " . ($data['orderName'] ?? 'N/A') . "\n";
        $finalDebugLog .= "amount: " . ($data['amount'] ?? 'N/A') . "\n";
        $finalDebugLog .= "customerName: " . ($data['customerName'] ?? 'N/A') . "\n";
        $finalDebugLog .= "customerEmail: " . ($data['customerEmail'] ?? 'N/A') . "\n";
        $finalDebugLog .= "orderData (JSON): " . json_encode($data['orderData'] ?? [], JSON_UNESCAPED_UNICODE) . "\n";
        $finalDebugLog .= "전체 데이터 (JSON): " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
        $finalDebugLog .= "========================================\n";
        @file_put_contents(__DIR__ . '/debug_final.txt', $finalDebugLog, FILE_APPEND);
        
        $dataLog = date('Y-m-d H:i:s') . " - [saveToPaymentOrders] 데이터 수신 완료. orderId=" . ($data['orderId'] ?? 'N/A') . ", orderName=" . ($data['orderName'] ?? 'N/A') . PHP_EOL;
        @file_put_contents(__DIR__ . '/debug.log', $dataLog, FILE_APPEND);
    } else {
        // 하위 호환성: 기존 방식 (Base64 디코딩 실패 시)
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        
        $fallbackLog = date('Y-m-d H:i:s') . " - [saveToPaymentOrders] 하위 호환성 모드 사용. rawInput length=" . strlen($raw) . PHP_EOL;
        @file_put_contents(__DIR__ . '/debug.log', $fallbackLog, FILE_APPEND);
    }
    
    // 데이터 검증
    if (!$data || !isset($data['orderId'])) {
        $errorLog = date('Y-m-d H:i:s') . " - [ERROR] saveToPaymentOrders 데이터 검증 실패. data=" . json_encode($data) . PHP_EOL;
        @file_put_contents(__DIR__ . '/debug.log', $errorLog, FILE_APPEND);
        error_log('[Orders API] saveToPaymentOrders: ❌ 데이터 검증 실패');
    }
    
    if (!$data) {
        error_log('[Orders API] saveToPaymentOrders: JSON 파싱 실패. raw=' . substr($raw, 0, 500));
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => '요청 데이터가 올바르지 않습니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    try {
        $orderId = trim($data['orderId'] ?? '');
        $orderName = trim($data['orderName'] ?? '');
        $amount = (int)($data['amount'] ?? 0);
        $customerName = trim($data['customerName'] ?? '');
        $customerEmail = trim($data['customerEmail'] ?? '');
        $orderData = $data['orderData'] ?? null;
        
        error_log('[Orders API] saveToPaymentOrders: 파라미터 확인. orderId=' . $orderId . ', orderName=' . $orderName . ', amount=' . $amount . ', customerName=' . $customerName . ', customerEmail=' . $customerEmail);
        
        if (empty($orderId) || empty($orderName) || $amount <= 0 || empty($customerName) || empty($customerEmail)) {
            error_log('[Orders API] saveToPaymentOrders: 필수 정보 누락. orderId=' . ($orderId ? '있음' : '없음') . ', orderName=' . ($orderName ? '있음' : '없음') . ', amount=' . $amount . ', customerName=' . ($customerName ? '있음' : '없음') . ', customerEmail=' . ($customerEmail ? '있음' : '없음'));
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => '필수 정보가 누락되었습니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // payment_orders에 저장
        $orderDataJson = $orderData ? json_encode($orderData, JSON_UNESCAPED_UNICODE) : null;
        error_log('[Orders API] saveToPaymentOrders: orderData JSON 길이=' . strlen($orderDataJson ?? ''));
        
        $existing = db()->fetchOne(
            "SELECT order_id FROM payment_orders WHERE order_id = ?",
            [$orderId]
        );
        
        if ($existing) {
            // 기존 데이터 업데이트
            db()->execute(
                "UPDATE payment_orders SET 
                    order_name = ?,
                    amount = ?,
                    customer_name = ?,
                    customer_email = ?,
                    status = 'READY',
                    payment_key = NULL,
                    order_data = ?,
                    updated_at = NOW()
                 WHERE order_id = ?",
                [
                    $orderName,
                    $amount,
                    $customerName,
                    $customerEmail,
                    $orderDataJson,
                    $orderId
                ]
            );
            error_log('[Orders API] payment_orders 업데이트 (무통장 입금): orderId=' . $orderId);
        } else {
            // 새 레코드 삽입
            $insertId = db()->insert(
                "INSERT INTO payment_orders 
                    (order_id, order_name, amount, customer_name, customer_email, status, payment_key, order_data) 
                 VALUES (?, ?, ?, ?, ?, 'READY', NULL, ?)",
                [
                    $orderId,
                    $orderName,
                    $amount,
                    $customerName,
                    $customerEmail,
                    $orderDataJson
                ]
            );
            error_log('[Orders API] payment_orders 저장 (무통장 입금): orderId=' . $orderId . ', insertId=' . $insertId);
        }
        
        error_log('[Orders API] saveToPaymentOrders: ✅ 저장 완료. orderId=' . $orderId);
        echo json_encode(['ok' => true, 'message' => '주문 정보가 저장되었습니다.'], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Exception $e) {
        error_log('[Orders API] payment_orders 저장 실패: ' . $e->getMessage());
        error_log('[Orders API] payment_orders 저장 실패 스택: ' . $e->getTraceAsString());
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => '주문 정보 저장 중 오류가 발생했습니다.', 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// payment_orders에서 주문 정보 복구 및 저장 (결제 승인 후)
if ($action === 'saveFromPayment' && $method === 'POST') {
    // 🔍 디버그: 요청 시작 로그 및 디버그 파일 기록
    $debugLog = "\n==== " . date("Y-m-d H:i:s") . " ==== saveFromPayment ====\n";
    $debugLog .= "REQUEST_METHOD: " . ($_SERVER['REQUEST_METHOD'] ?? 'N/A') . "\n";
    $debugLog .= "CONTENT_TYPE: " . ($_SERVER['CONTENT_TYPE'] ?? 'N/A') . "\n";
    $debugLog .= "GET orderId: " . ($_GET['orderId'] ?? 'N/A') . "\n";
    
    // 🔒 WAF 우회: POST Body에서 orderId 받기 (이미 위에서 Base64 디코딩됨)
    $rawInput = file_get_contents('php://input');
    $debugLog .= "POST Body Length: " . strlen($rawInput) . "\n";
    $debugLog .= "POST Body (first 500 chars): " . substr($rawInput, 0, 500) . "\n";
    
    // 위에서 이미 파싱된 requestData 사용
    $postData = $requestData;
    if (!$postData && !empty($rawInput)) {
        // 하위 호환성: requestData가 없으면 직접 파싱
        $postJson = json_decode($rawInput, true);
        
        // Base64 인코딩된 데이터가 있는 경우만 디코딩 시도 (하위 호환성)
        if ($postJson && isset($postJson['data']) && !isset($postJson['action'])) {
            try {
                $decodedJson = base64_decode($postJson['data'], true);
                if ($decodedJson !== false) {
                    $postData = json_decode($decodedJson, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $debugLog .= "JSON 파싱 오류: " . json_last_error_msg() . "\n";
                        $postData = null;
                    }
                }
            } catch (Exception $e) {
                $debugLog .= "Base64 디코딩 예외: " . $e->getMessage() . "\n";
                $postData = null;
            }
        } else {
            // 일반 JSON 형식 (action이 직접 포함된 경우)
            $postData = $postJson;
        }
    }
    
    $debugLog .= "POST Data decoded: " . ($postData ? 'yes' : 'no') . "\n";
    if ($postData) {
        $debugLog .= "POST Data keys: " . implode(', ', array_keys($postData)) . "\n";
    }
    
    // orderId는 POST body에서만 읽기 (GET 사용 안 함 - WAF 우회)
    $paymentOrderId = null;
    if ($postData && isset($postData['orderId'])) {
        $paymentOrderId = trim($postData['orderId']);
        $debugLog .= "orderId from POST body: " . $paymentOrderId . "\n";
    } else {
        $debugLog .= "❌ orderId를 찾을 수 없습니다. postData keys: " . ($postData ? implode(', ', array_keys($postData)) : 'null') . "\n";
        $debugLog .= "requestData keys: " . ($requestData ? implode(', ', array_keys($requestData)) : 'null') . "\n";
        $debugLog .= "rawInput (first 200): " . substr($rawInput, 0, 200) . "\n";
        
        // 디버그 로그 저장
        @file_put_contents(__DIR__ . '/saveFromPayment_debug.log', $debugLog, FILE_APPEND);
        
        ob_clean();
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'message' => '주문번호가 필요합니다.',
            'debug' => defined('APP_DEBUG') && APP_DEBUG ? [
                'postData' => $postData,
                'requestData' => $requestData,
                'rawInputLength' => strlen($rawInput),
                'rawInputPreview' => substr($rawInput, 0, 200)
            ] : null
        ], JSON_UNESCAPED_UNICODE);
        ob_end_flush();
        exit;
    }
    
    // 디버그 로그 파일에 기록
    @file_put_contents(__DIR__ . '/error_log.txt', $debugLog, FILE_APPEND);
    error_log('[Orders API] saveFromPayment: 요청 시작. orderId=' . ($paymentOrderId ?? 'N/A') . ', REQUEST_METHOD=' . ($_SERVER['REQUEST_METHOD'] ?? 'N/A'));
    
    // DB 연결 상태 확인 (상세 에러 로깅)
    try {
        $dbInstance = db();
        $testConn = $dbInstance->getConnection();
        if (!$testConn) {
            $errorInfo = $dbInstance->getErrorInfo();
            error_log('[Orders API] saveFromPayment: ❌ DB 연결 객체가 null. PDO Error: ' . json_encode($errorInfo));
            throw new Exception('DB 연결 객체가 null입니다. PDO Error: ' . json_encode($errorInfo));
        }
        
        // 연결 상태 확인
        if (!$dbInstance->isConnected()) {
            $errorInfo = $dbInstance->getErrorInfo();
            error_log('[Orders API] saveFromPayment: ❌ DB 연결 상태 확인 실패. PDO Error: ' . json_encode($errorInfo));
            throw new Exception('DB 연결이 끊어졌습니다. PDO Error: ' . json_encode($errorInfo));
        }
        
        // 간단한 쿼리로 연결 테스트
        $testResult = db()->fetchOne("SELECT 1 as test");
        if (!$testResult || !isset($testResult['test'])) {
            $errorInfo = db()->getErrorInfo();
            error_log('[Orders API] saveFromPayment: ❌ DB 쿼리 테스트 실패. PDO Error: ' . json_encode($errorInfo));
            throw new Exception('DB 쿼리 테스트 실패. PDO Error: ' . json_encode($errorInfo));
        }
        
        error_log('[Orders API] saveFromPayment: ✅ DB 연결 확인 완료');
    } catch (PDOException $dbTestError) {
        $errorInfo = $dbTestError->errorInfo ?? db()->getErrorInfo();
        error_log('[Orders API] saveFromPayment: ❌ DB 연결 실패 (PDOException): ' . $dbTestError->getMessage());
        error_log('[Orders API] saveFromPayment: ❌ PDO ErrorInfo: ' . json_encode($errorInfo));
        ob_clean();
        http_response_code(500);
        echo json_encode([
            'ok' => false, 
            'message' => '데이터베이스 연결에 실패했습니다.',
            'error' => defined('APP_DEBUG') && APP_DEBUG ? $dbTestError->getMessage() : 'Database connection failed',
            'debug' => defined('APP_DEBUG') && APP_DEBUG ? ['pdo_error' => $errorInfo] : null
        ], JSON_UNESCAPED_UNICODE);
        ob_end_flush();
        exit;
    } catch (Exception $dbTestError) {
        error_log('[Orders API] saveFromPayment: ❌ DB 연결 실패 (Exception): ' . $dbTestError->getMessage());
        ob_clean();
        http_response_code(500);
        echo json_encode([
            'ok' => false, 
            'message' => '데이터베이스 연결에 실패했습니다.',
            'error' => defined('APP_DEBUG') && APP_DEBUG ? $dbTestError->getMessage() : 'Database connection failed'
        ], JSON_UNESCAPED_UNICODE);
        ob_end_flush();
        exit;
    }
    
    // paymentOrderId는 위에서 이미 설정됨
    
    if (empty($paymentOrderId)) {
        $errorMsg = '[Orders API] saveFromPayment: ❌ 주문번호 누락';
        error_log($errorMsg);
        @file_put_contents(__DIR__ . '/error_log.txt', $errorMsg . "\n", FILE_APPEND);
        ob_clean();
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => '주문번호가 필요합니다.'], JSON_UNESCAPED_UNICODE);
        ob_end_flush();
        exit;
    }
    
    error_log('[Orders API] saveFromPayment: 주문번호 확인. paymentOrderId=' . $paymentOrderId);
    
    try {
        // payment_orders에서 주문 정보 조회
        $dbLog = '[Orders API] saveFromPayment: payment_orders 조회 시작. orderId=' . $paymentOrderId . "\n";
        error_log($dbLog);
        @file_put_contents(__DIR__ . '/error_log.txt', $dbLog, FILE_APPEND);
        
        try {
            $paymentOrder = db()->fetchOne(
                "SELECT order_id, order_name, amount, customer_name, customer_email, order_data, status 
                 FROM payment_orders 
                 WHERE order_id = ?",
                [$paymentOrderId]
            );
            
            $dbLog = '[Orders API] saveFromPayment: payment_orders 조회 결과. found=' . ($paymentOrder ? 'yes' : 'no') . "\n";
            if ($paymentOrder) {
                $dbLog .= "order_name: " . ($paymentOrder['order_name'] ?? 'N/A') . "\n";
                $dbLog .= "amount: " . ($paymentOrder['amount'] ?? 'N/A') . "\n";
                $dbLog .= "order_data length: " . strlen($paymentOrder['order_data'] ?? '') . "\n";
            }
            error_log($dbLog);
            @file_put_contents(__DIR__ . '/error_log.txt', $dbLog, FILE_APPEND);
        } catch (Exception $dbError) {
            $errorLog = '[Orders API] saveFromPayment: ❌ DB 조회 실패: ' . $dbError->getMessage() . "\n";
            $errorLog .= "PDO ErrorInfo: " . json_encode(db()->getErrorInfo()) . "\n";
            error_log($errorLog);
            @file_put_contents(__DIR__ . '/error_log.txt', $errorLog, FILE_APPEND);
            throw $dbError;
        }
        
        if (!$paymentOrder) {
            error_log('[Orders API] saveFromPayment: ❌ payment_orders에서 주문 정보를 찾을 수 없음. orderId=' . $paymentOrderId);
            ob_clean();
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => '결제 정보를 찾을 수 없습니다.', 'debug' => ['orderId' => $paymentOrderId]], JSON_UNESCAPED_UNICODE);
            ob_end_flush();
            exit;
        }
        
        error_log('[Orders API] saveFromPayment: payment_orders 데이터 확인. order_name=' . ($paymentOrder['order_name'] ?? 'N/A') . ', amount=' . ($paymentOrder['amount'] ?? 'N/A'));
        
        // 이미 주문이 저장되었는지 확인
        error_log('[Orders API] saveFromPayment: 기존 주문 확인 시작. orderNumber=' . $paymentOrderId);
        $existingOrder = db()->fetchOne(
            "SELECT id FROM orders WHERE order_number = ?",
            [$paymentOrderId]
        );
        
        if ($existingOrder) {
            error_log('[Orders API] saveFromPayment: ✅ 이미 저장된 주문. orderId=' . $existingOrder['id']);
            ob_clean();
            echo json_encode(['ok' => true, 'message' => '이미 저장된 주문입니다.', 'orderId' => $existingOrder['id']], JSON_UNESCAPED_UNICODE);
            ob_end_flush();
            exit;
        }
        
        error_log('[Orders API] saveFromPayment: 기존 주문 없음. 새 주문 생성 진행');
        
        // order_data가 있으면 사용, 없으면 payment_orders의 기본 정보로 주문 생성 (하위 호환성)
        $orderData = null;
        if (!empty($paymentOrder['order_data'])) {
            $orderData = json_decode($paymentOrder['order_data'], true);
        }
        
        // order_data가 없으면 기본 정보로 주문 생성 (v1 SDK 사용 시)
        if (!$orderData) {
            // 🔍 디버그: order_data가 없는 경우 로그
            error_log('[Orders API] saveFromPayment: order_data가 없습니다. paymentOrderId=' . $paymentOrderId);
            error_log('[Orders API] saveFromPayment: paymentOrder=' . json_encode($paymentOrder, JSON_UNESCAPED_UNICODE));
            
            // payment_orders의 기본 정보로 최소한의 주문 생성
            // 단, 이 경우 상품 정보가 없으므로 주문 상품은 저장하지 않음
            // 실제로는 프론트엔드에서 sessionStorage를 통해 주문 정보를 전달해야 함
            ob_clean();
            http_response_code(400);
            echo json_encode([
                'ok' => false, 
                'message' => '주문 정보를 찾을 수 없습니다. 페이지를 새로고침하지 말고 주문을 다시 진행해주세요.',
                'requiresSessionStorage' => true,
                'debug' => [
                    'paymentOrderId' => $paymentOrderId,
                    'hasOrderData' => !empty($paymentOrder['order_data']),
                    'orderDataLength' => strlen($paymentOrder['order_data'] ?? '')
                ]
            ], JSON_UNESCAPED_UNICODE);
            ob_end_flush();
            exit;
        }
        
        // 🔍 디버그: order_data 파싱 확인
        error_log('[Orders API] saveFromPayment: order_data 파싱 성공. orderData keys=' . implode(',', array_keys($orderData ?? [])));
        error_log('[Orders API] saveFromPayment: order_data 상세. items_count=' . count($orderData['items'] ?? []) . ', customer=' . ($orderData['customer']['name'] ?? 'N/A') . ', payment_method=' . ($orderData['payment']['method'] ?? 'N/A'));
        
        // 주문 저장 (기존 POST 로직 재사용)
        $orderNumber = $paymentOrderId;
        $items = $orderData['items'] ?? [];
        $customer = $orderData['customer'] ?? [];
        $payment = $orderData['payment'] ?? [];
        $total = (int)($payment['total'] ?? $paymentOrder['amount'] ?? 0);
        
        // 🔍 WAF 우회: 데이터 검증 및 정제 (특수문자, 긴 문자열 체크)
        error_log('[Orders API] saveFromPayment: 데이터 검증 시작. orderNumber=' . ($orderNumber ? '있음' : '없음') . ', items_count=' . count($items) . ', total=' . $total);
        
        // orderNumber 검증 (WAF 우회: 특수문자 제거)
        $orderNumber = preg_replace('/[^a-zA-Z0-9\-_]/', '', $orderNumber);
        if (strlen($orderNumber) > 100) {
            $orderNumber = substr($orderNumber, 0, 100);
        }
        
        // customer 데이터 검증 및 정제 (WAF 우회: 긴 문자열 처리)
        if (isset($customer['name'])) {
            $customer['name'] = mb_substr(trim($customer['name']), 0, 50);
            // 특수문자 제거 (WAF 차단 방지)
            $customer['name'] = preg_replace('/[<>"\']/', '', $customer['name']);
        }
        if (isset($customer['phone'])) {
            $customer['phone'] = preg_replace('/[^0-9\-]/', '', $customer['phone']);
            $customer['phone'] = mb_substr($customer['phone'], 0, 20);
        }
        if (isset($customer['address'])) {
            $customer['address'] = mb_substr(trim($customer['address']), 0, 500);
            // 특수문자 제거 (WAF 차단 방지)
            $customer['address'] = preg_replace('/[<>"\']/', '', $customer['address']);
        }
        if (isset($customer['email'])) {
            $customer['email'] = filter_var(trim($customer['email']), FILTER_SANITIZE_EMAIL);
            $customer['email'] = mb_substr($customer['email'], 0, 100);
        }
        
        // 🔒 계좌 이체 정보 처리 (가상계좌 등 긴 문자열)
        if (isset($payment['bankAccount']) && strlen($payment['bankAccount']) > 100) {
            $payment['bankAccount'] = mb_substr($payment['bankAccount'], 0, 100);
        }
        if (isset($payment['bankName']) && strlen($payment['bankName']) > 50) {
            $payment['bankName'] = mb_substr($payment['bankName'], 0, 50);
        }
        if (isset($payment['virtualAccount']) && strlen($payment['virtualAccount']) > 50) {
            $payment['virtualAccount'] = mb_substr($payment['virtualAccount'], 0, 50);
        }
        
        // items 데이터 검증 및 정제
        $validatedItems = [];
        foreach ($items as $idx => $item) {
            if (!is_array($item)) {
                error_log('[Orders API] saveFromPayment: ⚠️ items[' . $idx . ']가 배열이 아님. 타입: ' . gettype($item));
                continue;
            }
            
            $validItem = [
                'id' => isset($item['id']) ? (int)$item['id'] : 0,
                'name' => isset($item['name']) ? mb_substr(trim($item['name']), 0, 200) : '상품명 없음',
                'qty' => isset($item['qty']) ? (int)$item['qty'] : (isset($item['quantity']) ? (int)$item['quantity'] : 1),
                'price' => isset($item['price']) ? (int)$item['price'] : 0,
                'variantId' => isset($item['variantId']) ? (int)$item['variantId'] : (isset($item['variant_id']) ? (int)$item['variant_id'] : null)
            ];
            
            // 수량 및 가격 범위 검증
            if ($validItem['qty'] <= 0 || $validItem['qty'] > 100) {
                error_log('[Orders API] saveFromPayment: ⚠️ items[' . $idx . '] 수량 범위 초과. qty=' . $validItem['qty']);
                continue;
            }
            if ($validItem['price'] < 0 || $validItem['price'] > 10000000) {
                error_log('[Orders API] saveFromPayment: ⚠️ items[' . $idx . '] 가격 범위 초과. price=' . $validItem['price']);
                continue;
            }
            
            $validatedItems[] = $validItem;
        }
        
        error_log('[Orders API] saveFromPayment: 데이터 검증 완료. orderNumber=' . ($orderNumber ? '있음' : '없음') . ', validated_items_count=' . count($validatedItems) . ', total=' . $total);
        
        if (!$orderNumber || empty($validatedItems) || $total <= 0) {
            $errorLog = '[Orders API] saveFromPayment: ❌ 데이터 검증 실패. orderNumber=' . ($orderNumber ? '있음' : '없음') . ', validated_items_empty=' . (empty($validatedItems) ? 'yes' : 'no') . ', total=' . $total . "\n";
            error_log($errorLog);
            @file_put_contents(__DIR__ . '/error_log.txt', $errorLog, FILE_APPEND);
            ob_clean();
            http_response_code(400);
            echo json_encode([
                'ok' => false, 
                'message' => '주문 정보가 올바르지 않습니다.',
                'debug' => defined('APP_DEBUG') && APP_DEBUG ? [
                    'orderNumber' => $orderNumber ? '있음' : '없음',
                    'validated_items_empty' => empty($validatedItems),
                    'validated_items_count' => count($validatedItems),
                    'original_items_count' => count($items),
                    'total' => $total
                ] : null
            ], JSON_UNESCAPED_UNICODE);
            ob_end_flush();
            exit;
        }
        
        // 검증된 items로 교체
        $items = $validatedItems;
        
        // 비회원 주문인 경우 이메일 필수
        $userId = $_SESSION['user_id'] ?? null;
        $isGuest = empty($userId);
        $guestEmail = $customer['email'] ?? $paymentOrder['customer_email'] ?? '';
        $guestSessionId = session_id();
        
        if ($isGuest && empty($guestEmail)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => '비회원 주문은 이메일이 필요합니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // 🔍 디버그: 트랜잭션 시작 전 DB 연결 재확인
        error_log('[Orders API] saveFromPayment: 트랜잭션 시작 전 DB 연결 확인');
        try {
            $conn = db()->getConnection();
            if (!$conn) {
                throw new Exception('DB 연결 객체를 가져올 수 없습니다.');
            }
            error_log('[Orders API] saveFromPayment: ✅ DB 연결 객체 획득 성공');
            
            $conn->beginTransaction();
            error_log('[Orders API] saveFromPayment: ✅ 트랜잭션 시작');
        } catch (Exception $connError) {
            error_log('[Orders API] saveFromPayment: ❌ 트랜잭션 시작 실패: ' . $connError->getMessage());
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => '데이터베이스 트랜잭션을 시작할 수 없습니다.', 'error' => $connError->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // 주문 저장 로직 (기존 POST 로직과 동일)
        $paymentMethod = $payment['method'] ?? 'card';
        $orderStatus = ($paymentMethod === 'card') ? 'paid' : 'pending';
        
        // 재고 확인 및 주문 저장 (기존 로직 재사용)
        // ... (기존 POST 로직의 재고 확인 및 주문 저장 부분)
        // 여기서는 간단히 기존 POST 로직을 호출하는 대신 직접 처리
        
        // 재고 확인
        $stockErrors = [];
        $validatedItems = [];
        
        foreach ($items as $item) {
            $productId = (int)($item['id'] ?? 0);
            $productName = $item['name'] ?? '상품명 없음';
            $quantity = (int)($item['qty'] ?? $item['quantity'] ?? 1);
            $price = (int)($item['price'] ?? 0);
            $variantId = isset($item['variantId']) ? (int)$item['variantId'] : null;
            
            if ($productId <= 0) {
                $product = db()->fetchOne("SELECT id FROM products WHERE name = ? LIMIT 1", [$productName]);
                $productId = $product ? $product['id'] : 0;
            }
            
            if ($productId <= 0) {
                $stockErrors[] = "{$productName}: 상품을 찾을 수 없습니다.";
                continue;
            }
            
            if ($variantId) {
                $variant = db()->fetchOne("SELECT stock, volume FROM product_variants WHERE id = ?", [$variantId]);
                if (!$variant || (int)$variant['stock'] < $quantity) {
                    $variantVolume = isset($variant['volume']) ? $variant['volume'] : '';
                    $stockErrors[] = "{$productName} ({$variantVolume}): 재고가 부족합니다.";
                    continue;
                }
            } else {
                $product = db()->fetchOne("SELECT stock FROM products WHERE id = ?", [$productId]);
                if (!$product || (int)$product['stock'] < $quantity) {
                    $stockErrors[] = "{$productName}: 재고가 부족합니다.";
                    continue;
                }
            }
            
            $validatedItems[] = [
                'productId' => $productId,
                'productName' => $productName,
                'quantity' => $quantity,
                'price' => $price,
                'variantId' => $variantId
            ];
        }
        
        if (!empty($stockErrors)) {
            $conn->rollBack();
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => '재고가 부족한 상품이 있습니다.', 'errors' => $stockErrors], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // 🔍 DB 저장 전 변환된 데이터를 debug_final.txt에 저장
        $finalDebugLog = date('Y-m-d H:i:s') . " - [saveFromPayment] 변환된 데이터 (DB 저장 전)\n";
        $finalDebugLog .= "orderNumber: " . ($orderNumber ?? 'N/A') . " (길이: " . mb_strlen($orderNumber ?? '') . ", 최대: 50)\n";
        $finalDebugLog .= "total: " . ($total ?? 'N/A') . "\n";
        $finalDebugLog .= "paymentMethod: " . ($paymentMethod ?? 'N/A') . "\n";
        $finalDebugLog .= "orderStatus: " . ($orderStatus ?? 'N/A') . "\n";
        $finalDebugLog .= "userId: " . ($userId ?? 'NULL') . "\n";
        $finalDebugLog .= "isGuest: " . ($isGuest ? 'yes' : 'no') . "\n";
        $finalDebugLog .= "customer.name: " . ($customer['name'] ?? 'N/A') . " (길이: " . mb_strlen($customer['name'] ?? '') . ", 최대: 50)\n";
        $finalDebugLog .= "customer.phone: " . ($customer['phone'] ?? 'N/A') . " (길이: " . mb_strlen($customer['phone'] ?? '') . ", 최대: 20)\n";
        $finalDebugLog .= "customer.email: " . ($customer['email'] ?? 'N/A') . " (길이: " . mb_strlen($customer['email'] ?? '') . ", 최대: 255)\n";
        $finalDebugLog .= "customer.address: " . (isset($customer['address']) ? mb_substr($customer['address'], 0, 100) . '...' : 'N/A') . " (길이: " . mb_strlen($customer['address'] ?? '') . ", TEXT 제한 없음)\n";
        if (isset($payment['virtualAccount'])) {
            $finalDebugLog .= "payment.virtualAccount: " . ($payment['virtualAccount'] ?? 'N/A') . " (길이: " . mb_strlen($payment['virtualAccount'] ?? '') . ", 최대: 50)\n";
        }
        if (isset($payment['bankAccount'])) {
            $finalDebugLog .= "payment.bankAccount: " . ($payment['bankAccount'] ?? 'N/A') . " (길이: " . mb_strlen($payment['bankAccount'] ?? '') . ", 최대: 100)\n";
        }
        $finalDebugLog .= "items count: " . count($validatedItems) . "\n";
        $finalDebugLog .= "전체 데이터 (JSON): " . json_encode([
            'orderNumber' => $orderNumber,
            'total' => $total,
            'paymentMethod' => $paymentMethod,
            'orderStatus' => $orderStatus,
            'customer' => $customer,
            'payment' => $payment,
            'items' => $validatedItems
        ], JSON_UNESCAPED_UNICODE) . "\n";
        $finalDebugLog .= "========================================\n";
        @file_put_contents(__DIR__ . '/debug_final.txt', $finalDebugLog, FILE_APPEND);
        
        // 🔍 디버그: 주문 저장 전 로그
        error_log('[Orders API] saveFromPayment: 주문 저장 시작. orderNumber=' . $orderNumber . ', paymentMethod=' . $paymentMethod . ', orderStatus=' . $orderStatus . ', total=' . $total);
        error_log('[Orders API] saveFromPayment: userId=' . ($userId ?? 'NULL') . ', customerName=' . ($customer['name'] ?? 'N/A') . ', isGuest=' . ($isGuest ? 'yes' : 'no'));
        
        // 주문 저장
        $insertLog = '[Orders API] saveFromPayment: orders 테이블 INSERT 시작' . "\n";
        $insertLog .= "INSERT 데이터: userId=" . ($userId ?? 'NULL') . ", orderNumber=" . $orderNumber . ", total=" . $total . ", status=" . $orderStatus . "\n";
        error_log($insertLog);
        @file_put_contents(__DIR__ . '/error_log.txt', $insertLog, FILE_APPEND);
        
        try {
            $orderId = db()->insert(
                "INSERT INTO orders (user_id, order_number, total_price, status, shipping_name, shipping_phone, shipping_address, guest_email, guest_session_id, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [
                    $userId,
                    $orderNumber,
                    $total,
                    $orderStatus,
                    $customer['name'] ?? $paymentOrder['customer_name'] ?? '',
                    $customer['phone'] ?? '',
                    $customer['address'] ?? '',
                    $isGuest ? $guestEmail : null,
                    $isGuest ? $guestSessionId : null
                ]
            );
            
            // 🔍 디버그: INSERT 결과 확인
            if ($orderId && $orderId > 0) {
                $successLog = '[Orders API] saveFromPayment: ✅ 주문 INSERT 성공. orderId=' . $orderId . ', orderNumber=' . $orderNumber . "\n";
                error_log($successLog);
                @file_put_contents(__DIR__ . '/error_log.txt', $successLog, FILE_APPEND);
            } else {
                $errorLog = '[Orders API] saveFromPayment: ❌ 주문 INSERT 실패. orderId=' . ($orderId ?? 'NULL') . ', orderNumber=' . $orderNumber . "\n";
                $errorLog .= "PDO ErrorInfo: " . json_encode(db()->getErrorInfo()) . "\n";
                error_log($errorLog);
                @file_put_contents(__DIR__ . '/error_log.txt', $errorLog, FILE_APPEND);
                throw new Exception('주문 INSERT가 실패했습니다. orderId가 반환되지 않았습니다.');
            }
        } catch (PDOException $insertError) {
            $errorLog = '[Orders API] saveFromPayment: ❌ 주문 INSERT 예외 (PDOException): ' . $insertError->getMessage() . "\n";
            $errorLog .= "PDO ErrorInfo: " . json_encode($insertError->errorInfo ?? db()->getErrorInfo()) . "\n";
            $errorLog .= "SQL State: " . ($insertError->getCode() ?? 'N/A') . "\n";
            error_log($errorLog);
            @file_put_contents(__DIR__ . '/error_log.txt', $errorLog, FILE_APPEND);
            $conn->rollBack();
            ob_clean();
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => '주문 저장 중 오류가 발생했습니다.', 'error' => $insertError->getMessage()], JSON_UNESCAPED_UNICODE);
            ob_end_flush();
            exit;
        } catch (Exception $insertError) {
            $errorLog = '[Orders API] saveFromPayment: ❌ 주문 INSERT 예외: ' . $insertError->getMessage() . "\n";
            error_log($errorLog);
            @file_put_contents(__DIR__ . '/error_log.txt', $errorLog, FILE_APPEND);
            $conn->rollBack();
            ob_clean();
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => '주문 저장 중 오류가 발생했습니다.', 'error' => $insertError->getMessage()], JSON_UNESCAPED_UNICODE);
            ob_end_flush();
            exit;
        }
        
        // 주문 상품 저장 및 재고 감소
        error_log('[Orders API] saveFromPayment: 주문 상품 저장 시작. items_count=' . count($validatedItems));
        try {
            foreach ($validatedItems as $index => $item) {
                error_log('[Orders API] saveFromPayment: 상품 ' . ($index + 1) . ' 저장 시작. productId=' . $item['productId'] . ', quantity=' . $item['quantity']);
                
                $itemId = db()->insert(
                    "INSERT INTO order_items (order_id, product_id, product_name, quantity, price, variant_id, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW())",
                    [$orderId, $item['productId'], $item['productName'], $item['quantity'], $item['price'], $item['variantId']]
                );
                
                if (!$itemId || $itemId <= 0) {
                    throw new Exception('주문 상품 INSERT 실패: productId=' . $item['productId']);
                }
                
                error_log('[Orders API] saveFromPayment: ✅ 상품 ' . ($index + 1) . ' 저장 완료. itemId=' . $itemId);
                
                // 재고 감소
                if ($item['variantId']) {
                    $stockResult = db()->execute("UPDATE product_variants SET stock = stock - ? WHERE id = ?", [$item['quantity'], $item['variantId']]);
                    error_log('[Orders API] saveFromPayment: 재고 감소 (variant). variantId=' . $item['variantId'] . ', result=' . ($stockResult ? 'success' : 'failed'));
                } else {
                    $stockResult = db()->execute("UPDATE products SET stock = stock - ? WHERE id = ?", [$item['quantity'], $item['productId']]);
                    error_log('[Orders API] saveFromPayment: 재고 감소 (product). productId=' . $item['productId'] . ', result=' . ($stockResult ? 'success' : 'failed'));
                }
            }
            error_log('[Orders API] saveFromPayment: ✅ 모든 주문 상품 저장 완료');
        } catch (Exception $itemsError) {
            error_log('[Orders API] saveFromPayment: ❌ 주문 상품 저장 예외: ' . $itemsError->getMessage());
            $conn->rollBack();
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => '주문 상품 저장 중 오류가 발생했습니다.', 'error' => $itemsError->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // 쿠폰 사용 처리
        $couponCode = $payment['coupon'] ?? null;
        $discountAmount = (int)($payment['discount'] ?? 0);
        
        if ($couponCode && $discountAmount > 0 && $userId) {
            $coupon = db()->fetchOne("SELECT id FROM coupons WHERE code = ? AND active = 1", [strtoupper(trim($couponCode))]);
            if ($coupon) {
                $couponId = (int)$coupon['id'];
                $alreadyUsed = db()->fetchOne("SELECT id FROM coupon_usages WHERE user_id = ? AND coupon_id = ?", [$userId, $couponId]);
                
                if (!$alreadyUsed) {
                    $updateResult = db()->execute(
                        "UPDATE user_coupons SET used = 1, used_at = NOW(), order_id = ? WHERE user_id = ? AND coupon_id = ? AND used = 0",
                        [$orderId, $userId, $couponId]
                    );
                    
                    if ($updateResult > 0) {
                        db()->insert(
                            "INSERT INTO coupon_usages (user_id, coupon_id, order_id, order_number, discount_amount) VALUES (?, ?, ?, ?, ?)",
                            [$userId, $couponId, $orderId, $orderNumber, $discountAmount]
                        );
                        db()->execute("UPDATE coupons SET used_count = used_count + 1 WHERE id = ?", [$couponId]);
                    }
                }
            }
        }
        
        // 🔍 디버그: 트랜잭션 커밋 전 최종 확인
        error_log('[Orders API] saveFromPayment: 트랜잭션 커밋 시작');
        try {
            $conn->commit();
            error_log('[Orders API] saveFromPayment: ✅ 트랜잭션 커밋 성공');
        } catch (Exception $commitError) {
            error_log('[Orders API] saveFromPayment: ❌ 트랜잭션 커밋 실패: ' . $commitError->getMessage());
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => '주문 저장 커밋 중 오류가 발생했습니다.', 'error' => $commitError->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // 🔍 디버그: 주문 저장 성공 로그
        error_log('[Orders API] saveFromPayment: ✅ 주문 저장 성공. orderId=' . $orderId . ', orderNumber=' . $orderNumber . ', paymentMethod=' . $paymentMethod . ', orderStatus=' . $orderStatus);
        error_log('[Orders API] saveFromPayment: ✅ DB 저장 확인: orders 테이블에 INSERT 완료, orderId=' . $orderId);
        
        // 최종 확인: DB에서 주문이 실제로 저장되었는지 확인
        try {
            $verifyOrder = db()->fetchOne("SELECT id, order_number, status FROM orders WHERE id = ?", [$orderId]);
            if ($verifyOrder) {
                error_log('[Orders API] saveFromPayment: ✅ 최종 확인 완료. DB에서 주문 확인됨. orderId=' . $verifyOrder['id'] . ', orderNumber=' . $verifyOrder['order_number'] . ', status=' . $verifyOrder['status']);
            } else {
                error_log('[Orders API] saveFromPayment: ⚠️ 최종 확인 실패. DB에서 주문을 찾을 수 없음. orderId=' . $orderId);
            }
        } catch (Exception $verifyError) {
            error_log('[Orders API] saveFromPayment: ⚠️ 최종 확인 중 오류: ' . $verifyError->getMessage());
        }
        
        echo json_encode(['ok' => true, 'orderId' => $orderId, 'orderNumber' => $orderNumber], JSON_UNESCAPED_UNICODE);
        exit;
        
    } catch (PDOException $e) {
        if (isset($conn)) {
            try {
                $conn->rollBack();
                error_log('[Orders API] saveFromPayment: ❌ 트랜잭션 롤백 완료');
            } catch (Exception $rollbackError) {
                error_log('[Orders API] saveFromPayment: ❌ 트랜잭션 롤백 실패: ' . $rollbackError->getMessage());
            }
        }
        
        $errorInfo = $e->errorInfo ?? db()->getErrorInfo();
        $errorMsg = '주문 저장 중 오류가 발생했습니다.';
        
        // 🔍 디버그: PDO 예외 상세 로그
        error_log('[Orders API] saveFromPayment: ❌ 주문 저장 실패 (PDOException): ' . $e->getMessage());
        error_log('[Orders API] saveFromPayment: ❌ PDO ErrorInfo: ' . json_encode($errorInfo));
        error_log('[Orders API] saveFromPayment: ❌ PDO ErrorCode: ' . ($e->getCode() ?? 'N/A'));
        error_log('[Orders API] saveFromPayment: ❌ 스택 트레이스: ' . $e->getTraceAsString());
        error_log('[Orders API] saveFromPayment: ❌ paymentOrderId=' . ($paymentOrderId ?? 'N/A'));
        
        ob_clean();
        http_response_code(500);
        echo json_encode([
            'ok' => false, 
            'message' => $errorMsg,
            'error' => defined('APP_DEBUG') && APP_DEBUG ? $e->getMessage() : 'Database error occurred',
            'debug' => defined('APP_DEBUG') && APP_DEBUG ? [
                'pdo_error' => $errorInfo,
                'pdo_code' => $e->getCode(),
                'paymentOrderId' => $paymentOrderId ?? 'N/A'
            ] : null
        ], JSON_UNESCAPED_UNICODE);
        ob_end_flush();
        exit;
    } catch (Exception $e) {
        if (isset($conn)) {
            try {
                $conn->rollBack();
                error_log('[Orders API] saveFromPayment: ❌ 트랜잭션 롤백 완료');
            } catch (Exception $rollbackError) {
                error_log('[Orders API] saveFromPayment: ❌ 트랜잭션 롤백 실패: ' . $rollbackError->getMessage());
            }
        }
        
        $errorMsg = '주문 저장 중 오류가 발생했습니다.';
        
        // 🔍 디버그: 예외 상세 로그
        error_log('[Orders API] saveFromPayment: ❌ 주문 저장 실패: ' . $e->getMessage());
        error_log('[Orders API] saveFromPayment: ❌ 예외 타입: ' . get_class($e));
        error_log('[Orders API] saveFromPayment: ❌ 스택 트레이스: ' . $e->getTraceAsString());
        error_log('[Orders API] saveFromPayment: ❌ paymentOrderId=' . ($paymentOrderId ?? 'N/A'));
        
        ob_clean();
        http_response_code(500);
        echo json_encode([
            'ok' => false, 
            'message' => $errorMsg,
            'error' => defined('APP_DEBUG') && APP_DEBUG ? $e->getMessage() : 'An error occurred',
            'debug' => defined('APP_DEBUG') && APP_DEBUG ? [
                'exception_type' => get_class($e),
                'paymentOrderId' => $paymentOrderId ?? 'N/A'
            ] : null
        ], JSON_UNESCAPED_UNICODE);
        ob_end_flush();
        exit;
    }
}

switch ($method) {
    case 'GET':
        // 주문 목록 조회 (회원/비회원 모두 허용)
        $from = $_GET['from'] ?? null;
        $to   = $_GET['to'] ?? null;
        $orderNumber = $_GET['orderNumber'] ?? null;
        $guestEmail = trim($_GET['guestEmail'] ?? '');
        $guestPhone = trim($_GET['guestPhone'] ?? '');

        // 관리자는 모든 주문, 일반 사용자는 자신의 주문만, 비회원은 이메일/전화번호로 조회 (주문번호는 선택사항)
        error_log('[Orders API] isAdmin: ' . ($isAdmin ? 'true' : 'false'));
        error_log('[Orders API] role: ' . ($_SESSION['role'] ?? 'not set'));
        error_log('[Orders API] admin_logged_in: ' . (isset($_SESSION['admin_logged_in']) ? ($_SESSION['admin_logged_in'] ? 'true' : 'false') : 'not set'));
        error_log('[Orders API] user_id: ' . ($_SESSION['user_id'] ?? 'not set'));
        
        $where = [];
        $params = [];
        $currentUserId = $_SESSION['user_id'] ?? null;

        // 로그인한 사용자가 있으면 무조건 자신의 주문만 조회 (비회원 주문 제외)
        if ($isAdmin) {
            // 관리자는 모든 주문 조회
            error_log('[Orders API] 관리자 모드 - 전체 주문 조회');
            // 관리자도 이메일/전화번호로 필터링 가능
            if ($guestEmail) {
                $where[] = 'LOWER(TRIM(o.guest_email)) = LOWER(TRIM(?))';
                $params[] = $guestEmail;
            } else if ($guestPhone) {
                $phoneDigits = preg_replace('/[^0-9]/', '', $guestPhone);
                $where[] = 'REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(o.shipping_phone, "-", ""), " ", ""), "(", ""), ")", ""), ".", "") = ?';
                $params[] = $phoneDigits;
            }
        } else if (!empty($currentUserId)) {
            // 회원: 자신의 주문만 조회 (user_id가 정확히 일치하는 주문만)
            // 로그인한 사용자는 비회원 주문을 절대 볼 수 없음
            // guestEmail이나 guestPhone 파라미터는 완전히 무시
            $where[] = 'o.user_id = ?';
            $params[] = (int)$currentUserId; // 정수형으로 명시적 변환
            if ($orderNumber) {
                $where[] = 'o.order_number = ?';
                $params[] = $orderNumber;
            }
            // 추가 보안: user_id가 NULL이거나 다른 사용자의 주문은 절대 조회 불가
            // SQL 쿼리에서 이미 필터링되지만, 명시적으로 확인
        } else {
            // 비회원 조회: 주문번호 필수 + 이메일 또는 전화번호 검증 (보안 강화)
            if (!$orderNumber) {
                // 주문번호가 없으면 접근 거부
                http_response_code(400);
                echo json_encode(['ok' => false, 'message' => '주문 조회를 위해 주문번호가 필요합니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            
            $isGuestLookup = !empty($guestEmail) || !empty($guestPhone);
            
            if (!$isGuestLookup) {
                // 주문번호만으로는 조회 불가 (보안)
                http_response_code(400);
                echo json_encode(['ok' => false, 'message' => '주문 조회를 위해 주문번호와 이메일 또는 전화번호가 모두 필요합니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            
            // 비회원 조회: 주문번호 + 이메일 또는 전화번호로 조회 (둘 다 일치해야 함)
            $where[] = 'o.order_number = ?';
            $params[] = $orderNumber;
            
            if ($guestEmail) {
                // 이메일은 대소문자 구분 없이, 공백 제거하여 비교
                $where[] = 'LOWER(TRIM(o.guest_email)) = LOWER(TRIM(?))';
                $params[] = $guestEmail;
            } else if ($guestPhone) {
                // 전화번호는 숫자만 추출하여 비교 (하이픈, 공백, 괄호 제거)
                $phoneDigits = preg_replace('/[^0-9]/', '', $guestPhone);
                $where[] = 'REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(o.shipping_phone, "-", ""), " ", ""), "(", ""), ")", ""), ".", "") = ?';
                $params[] = $phoneDigits;
            }
            // 비회원 조회는 user_id가 NULL이어야 함
            $where[] = 'o.user_id IS NULL';
        }

        if ($from) {
            $where[] = 'DATE(o.created_at) >= ?';
            $params[] = $from;
        }
        if ($to) {
            $where[] = 'DATE(o.created_at) <= ?';
            $params[] = $to;
        }

        // 취소된 주문도 포함하여 조회 (상태 필터링 없음)
        $sql = "SELECT o.id, o.order_number, o.total_price, o.status, o.cancel_requested, o.cancel_reason, o.created_at, 
                       o.shipping_name, o.shipping_phone, o.shipping_address, o.user_id, o.guest_email, o.guest_session_id, 
                       u.name as user_name, u.email as user_email
                FROM orders o 
                LEFT JOIN users u ON o.user_id = u.id";
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        // 모든 상태의 주문 조회 (취소된 주문 포함)
        $sql .= ' ORDER BY o.created_at DESC, o.id DESC';

        // 디버깅: 쿼리 로그
        error_log('[Orders API] SQL: ' . $sql);
        error_log('[Orders API] Parameters: ' . json_encode($params));
        
        try {
            error_log('[Orders API] DB query 시작');
            $startTime = microtime(true);
            
            $rows = db()->fetchAll($sql, $params);
            
            $queryTime = microtime(true) - $startTime;
            error_log('[Orders API] DB query 완료: ' . round($queryTime * 1000, 2) . 'ms, Orders count: ' . count($rows));
        } catch (Exception $e) {
            error_log('[Orders API] DB query error: ' . $e->getMessage());
            error_log('[Orders API] Stack trace: ' . $e->getTraceAsString());
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => '주문 조회 중 오류가 발생했습니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // $rows가 없으면 빈 배열로 초기화
        if (!is_array($rows)) {
            $rows = [];
        }

        // 추가 보안: 로그인한 사용자의 경우 반환된 주문이 모두 자신의 것인지 확인
        $currentUserId = $_SESSION['user_id'] ?? null;
        if (!empty($currentUserId) && !$isAdmin && !empty($rows)) {
            foreach ($rows as $row) {
                $orderUserId = $row['user_id'] ?? null;
                if ($orderUserId != $currentUserId) {
                    if (defined('APP_DEBUG') && APP_DEBUG) {
                        error_log("보안 경고: 사용자 ID {$currentUserId}가 다른 사용자(ID: {$orderUserId})의 주문을 조회하려고 시도함. 주문번호: " . (isset($row['order_number']) ? $row['order_number'] : 'N/A'));
                    }
                    // 다른 사용자의 주문은 제거
                    $rows = array_filter($rows, function($r) use ($currentUserId) {
                        return (isset($r['user_id']) ? $r['user_id'] : null) == $currentUserId;
                    });
                    $rows = array_values($rows); // 인덱스 재정렬
                    break;
                }
            }
        }
        
        // N+1 쿼리 방지: 모든 주문의 상품을 한 번에 조회
        $allOrderItems = [];
        if (!empty($rows) && is_array($rows)) {
            $orderIds = array_column($rows, 'id');
            if (!empty($orderIds) && is_array($orderIds)) {
                $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
                try {
                    $allOrderItemsRaw = db()->fetchAll(
                        "SELECT oi.order_id, oi.product_id, oi.product_name, oi.quantity, oi.price, oi.variant_id, 
                                p.image as product_image,
                                pv.volume as variant_volume
                         FROM order_items oi
                         LEFT JOIN products p ON oi.product_id = p.id
                         LEFT JOIN product_variants pv ON oi.variant_id = pv.id
                         WHERE oi.order_id IN ($placeholders)
                         ORDER BY oi.order_id, oi.id",
                        $orderIds
                    );
                    
                    // order_id별로 그룹화
                    if (is_array($allOrderItemsRaw)) {
                        foreach ($allOrderItemsRaw as $item) {
                            $orderId = (int)$item['order_id'];
                            if (!isset($allOrderItems[$orderId])) {
                                $allOrderItems[$orderId] = [];
                            }
                            $allOrderItems[$orderId][] = [
                                'product_id' => (int)$item['product_id'],
                                'product_name' => $item['product_name'],
                                'quantity' => (int)$item['quantity'],
                                'price' => (int)$item['price'],
                                'variant_id' => !empty($item['variant_id']) ? (int)$item['variant_id'] : null,
                                'product_image' => isset($item['product_image']) ? $item['product_image'] : null,
                                'variant_volume' => isset($item['variant_volume']) ? $item['variant_volume'] : null
                            ];
                        }
                    }
                } catch (Exception $e) {
                    if (defined('APP_DEBUG') && APP_DEBUG) {
                        error_log("주문 상품 일괄 조회 오류: " . $e->getMessage());
                    }
                }
            }
        }
        
        $orders = array_map(function ($row) use ($currentUserId, $isAdmin, $allOrderItems) {
            $orderId = $row['id'];
            $orderUserId = $row['user_id'] ?? null;
            
            // 추가 보안 체크: 로그인한 사용자는 자신의 주문만 볼 수 있음
            if (!empty($currentUserId) && !$isAdmin && $orderUserId != $currentUserId) {
                if (defined('APP_DEBUG') && APP_DEBUG) {
                    error_log("보안: 사용자 ID {$currentUserId}가 다른 사용자(ID: {$orderUserId})의 주문 접근 시도 차단");
                }
                return null; // 이 주문은 반환하지 않음
            }
            
            // 주문 상품 정보 가져오기 (일괄 조회한 데이터 사용 - N+1 쿼리 방지)
            $items = isset($allOrderItems[$orderId]) ? $allOrderItems[$orderId] : [];
            
            return [
                'id' => $row['order_number'] ?: (string) $row['id'],
                'total' => (int) ($row['total_price'] ?? 0),
                'status' => map_order_status($row['status'] ?? ''),
                'orderedAt' => substr($row['created_at'] ?? '', 0, 10),
                'createdAt' => $row['created_at'] ?? '',
                'customer' => $row['user_name'] ?? $row['shipping_name'] ?? '비회원',
                'customer_name' => $row['user_name'] ?? $row['shipping_name'] ?? '',
                'customer_phone' => $row['shipping_phone'] ?? '',
                'customer_address' => $row['shipping_address'] ?? '',
                'email' => $row['user_email'] ?? $row['guest_email'] ?? null,
                'is_guest' => empty($row['user_id']),
                'cancelRequested' => (bool) ($row['cancel_requested'] ?? 0),
                'cancelReason' => $row['cancel_reason'] ?? null,
                'items' => array_map(function ($item) {
                    return [
                        'product_id' => $item['product_id'],
                        'name' => $item['product_name'],
                        'quantity' => (int) $item['quantity'],
                        'qty' => (int) $item['quantity'],
                        'price' => (int) $item['price'],
                        'image' => $item['product_image'] ?? null,
                        'imageUrl' => $item['product_image'] ?? null,
                        'variant_id' => $item['variant_id'] ?? null,
                        'variant_volume' => $item['variant_volume'] ?? null,
                    ];
                }, $items),
                'payment' => [
                    'subtotal' => (int) ($row['total_price'] ?? 0) - 3000,
                    'shipping' => 3000,
                    'total' => (int) ($row['total_price'] ?? 0),
                ],
            ];
        }, $rows ?: []);
        
        // null 값 제거 (보안 체크에서 필터링된 주문)
        $orders = array_filter($orders, function($order) {
            return $order !== null;
        });
        $orders = array_values($orders); // 인덱스 재정렬

        echo json_encode($orders, JSON_UNESCAPED_UNICODE);
        break;

    case 'POST':
        // 주문 생성 (회원/비회원 모두 허용)
        // POST 진입 직후 상세 로그
        $raw = file_get_contents('php://input');
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        error_log('[Orders API] POST start: action='.$action.' ct='.$contentType.' raw_len='.strlen($raw));
        
        // 최소 테스트: {"ping":1} 체크
        $testData = json_decode($raw, true);
        if (isset($testData['ping']) && $testData['ping'] == 1) {
            echo json_encode(['ok' => true, 'message' => 'pong', 'server' => 'save_order.php'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // Content-Type이 application/json일 때만 JSON 처리
        if (strpos($contentType, 'application/json') !== false) {
            $data = json_decode($raw, true);
            if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
                error_log('[Orders API] JSON decode failed: '.json_last_error_msg());
                http_response_code(400);
                echo json_encode(['ok' => false, 'which_check' => 'json_decode_failed', 'message' => '요청 데이터 형식이 올바르지 않습니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        } else {
            // form-data 또는 x-www-form-urlencoded
            $data = $_POST;
            
            // B 방법: x-www-form-urlencoded로 payload=JSON.stringify(orderData) 형태 처리
            if (isset($_POST['payload'])) {
                $data = json_decode($_POST['payload'], true);
                if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
                    error_log('[Orders API] payload JSON decode failed: '.json_last_error_msg());
                    http_response_code(400);
                    echo json_encode(['ok' => false, 'which_check' => 'payload_decode_failed', 'message' => '요청 데이터 형식이 올바르지 않습니다.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }
        }
        
        // A 방법: 중립적 키 매핑 (on/it/cu/pm -> orderNumber/items/customer/payment)
        if (isset($data['on'])) {
            // 중립적 키를 원래 구조로 매핑
            $mappedData = [
                'orderNumber' => $data['on'] ?? '',
                'items' => $data['it'] ?? [],
                'customer' => $data['cu'] ?? [],
                'payment' => $data['pm'] ?? [],
                'total' => $data['tt'] ?? (isset($data['pm']['total']) ? $data['pm']['total'] : 0),
            ];
            $data = $mappedData;
            error_log('[Orders API] Neutral keys detected, mapped to original structure');
        }
        
        // decoded data 요약 로그
        error_log('[Orders API] decoded keys='.implode(',', array_keys($data ?? [])));
        
        if (empty($data)) {
            error_log('[Orders API] data is empty');
            http_response_code(400);
            echo json_encode(['ok' => false, 'which_check' => 'data_empty', 'message' => '요청 데이터가 없습니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $orderNumber = trim($data['orderNumber'] ?? $data['id'] ?? '');
        $items = $data['items'] ?? [];
        $customer = $data['customer'] ?? [];
        $payment = $data['payment'] ?? [];
        $total = (int)($payment['total'] ?? $data['total'] ?? 0);

        // items 타입 및 필수값 누락 여부 로그
        error_log('[Orders API] items_is_array='.(is_array($items) ? 'yes' : 'no').' items_type='.gettype($items).' items_count='.(is_array($items) ? count($items) : 'N/A'));
        error_log('[Orders API] orderNumber='.$orderNumber.' total='.$total.' customer_keys='.implode(',', array_keys($customer ?? [])).' payment_keys='.implode(',', array_keys($payment ?? [])));

        // 입력값 검증
        if (!$orderNumber || strlen($orderNumber) > 100) {
            error_log('[Orders API] validation failed: orderNumber invalid');
            http_response_code(400);
            echo json_encode(['ok' => false, 'which_check' => 'orderNumber_invalid', 'message' => '주문번호가 올바르지 않습니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        if (empty($items) || !is_array($items)) {
            error_log('[Orders API] validation failed: items_not_array or empty. items_type='.gettype($items).' items_empty='.(empty($items) ? 'yes' : 'no'));
            http_response_code(400);
            echo json_encode(['ok' => false, 'which_check' => 'items_not_array', 'message' => '주문 상품이 없습니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        if ($total <= 0 || $total > 100000000) { // 최대 1억원
            error_log('[Orders API] validation failed: total invalid. total='.$total);
            http_response_code(400);
            echo json_encode(['ok' => false, 'which_check' => 'total_invalid', 'message' => '주문 금액이 올바르지 않습니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // 고객 정보 검증
        $customerName = trim($customer['name'] ?? '');
        $customerPhone = trim($customer['phone'] ?? '');
        $customerAddress = trim($customer['address'] ?? '');
        
        if (empty($customerName) || strlen($customerName) > 50) {
            error_log('[Orders API] validation failed: customerName invalid');
            http_response_code(400);
            echo json_encode(['ok' => false, 'which_check' => 'customerName_invalid', 'message' => '이름을 올바르게 입력해주세요.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        if (!empty($customerPhone)) {
            // 전화번호 형식 검증 (숫자, 하이픈, 공백, 괄호만 허용)
            $phoneDigits = preg_replace('/[^0-9]/', '', $customerPhone);
            if (strlen($phoneDigits) < 10 || strlen($phoneDigits) > 11) {
                error_log('[Orders API] validation failed: customerPhone invalid');
                http_response_code(400);
                echo json_encode(['ok' => false, 'which_check' => 'customerPhone_invalid', 'message' => '전화번호 형식이 올바르지 않습니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        
        if (empty($customerAddress) || strlen($customerAddress) > 500) {
            error_log('[Orders API] validation failed: customerAddress invalid');
            http_response_code(400);
            echo json_encode(['ok' => false, 'which_check' => 'customerAddress_invalid', 'message' => '주소를 올바르게 입력해주세요.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 비회원 주문인 경우 이메일 필수 및 검증
        $userId = $_SESSION['user_id'] ?? null;
        $isGuest = empty($userId);
        $guestEmail = trim($customer['email'] ?? '');
        $guestSessionId = session_id();

        if ($isGuest) {
            if (empty($guestEmail)) {
                error_log('[Orders API] validation failed: guestEmail required');
                http_response_code(400);
                echo json_encode(['ok' => false, 'which_check' => 'guestEmail_required', 'message' => '비회원 주문은 이메일이 필요합니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            
            // 이메일 형식 검증
            if (!filter_var($guestEmail, FILTER_VALIDATE_EMAIL) || strlen($guestEmail) > 255) {
                error_log('[Orders API] validation failed: guestEmail invalid');
                http_response_code(400);
                echo json_encode(['ok' => false, 'which_check' => 'guestEmail_invalid', 'message' => '올바른 이메일 주소를 입력해주세요.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        
        // 상품 정보 검증
        foreach ($items as $item) {
            $quantity = (int)($item['qty'] ?? $item['quantity'] ?? 1);
            $price = (int)($item['price'] ?? 0);
            
            if ($quantity <= 0 || $quantity > 100) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'message' => '상품 수량이 올바르지 않습니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            
            if ($price < 0 || $price > 10000000) { // 최대 1천만원
                http_response_code(400);
                echo json_encode(['ok' => false, 'message' => '상품 가격이 올바르지 않습니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        try {
            $conn = db()->getConnection();
            $conn->beginTransaction();

            // 1단계: 모든 상품의 재고 확인 (주문 저장 전)
            $stockErrors = [];
            $validatedItems = [];
            
            foreach ($items as $item) {
                $productId = (int)($item['id'] ?? 0);
                $productName = $item['name'] ?? '상품명 없음';
                $quantity = (int)($item['qty'] ?? $item['quantity'] ?? 1);
                $price = (int)($item['price'] ?? 0);
                $variantId = isset($item['variantId']) ? (int)$item['variantId'] : null;

                // product_id가 없으면 products 테이블에서 찾기
                if ($productId <= 0) {
                    $product = db()->fetchOne("SELECT id FROM products WHERE name = ? LIMIT 1", [$productName]);
                    $productId = $product ? $product['id'] : 0;
                }

                if ($productId <= 0) {
                    $stockErrors[] = "{$productName}: 상품을 찾을 수 없습니다.";
                    continue;
                }

                // 재고 확인 (variant가 있으면 variant 재고, 없으면 상품 재고)
                if ($variantId) {
                    $variant = db()->fetchOne(
                        "SELECT stock, volume FROM product_variants WHERE id = ?",
                        [$variantId]
                    );
                    
                    if (!$variant) {
                        $stockErrors[] = "{$productName}: 선택한 옵션을 찾을 수 없습니다.";
                        continue;
                    }
                    
                    $currentStock = (int)$variant['stock'];
                    if ($currentStock < $quantity) {
                        $stockErrors[] = "{$productName} ({$variant['volume']}): 재고가 부족합니다. (재고: {$currentStock}개, 주문: {$quantity}개)";
                        continue;
                    }
                } else {
                    $product = db()->fetchOne(
                        "SELECT stock FROM products WHERE id = ?",
                        [$productId]
                    );
                    
                    if (!$product) {
                        $stockErrors[] = "{$productName}: 상품을 찾을 수 없습니다.";
                        continue;
                    }
                    
                    $currentStock = (int)$product['stock'];
                    if ($currentStock < $quantity) {
                        $stockErrors[] = "{$productName}: 재고가 부족합니다. (재고: {$currentStock}개, 주문: {$quantity}개)";
                        continue;
                    }
                }
                
                // 재고가 충분한 경우 validatedItems에 추가
                $validatedItems[] = [
                    'productId' => $productId,
                    'productName' => $productName,
                    'quantity' => $quantity,
                    'price' => $price,
                    'variantId' => $variantId
                ];
            }
            
            // 재고 부족 상품이 있으면 주문 거부
            if (!empty($stockErrors)) {
                $conn->rollBack();
                http_response_code(400);
                echo json_encode([
                    'ok' => false, 
                    'message' => '재고가 부족한 상품이 있습니다.',
                    'errors' => $stockErrors
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // 2단계: 주문 저장 (재고 확인 완료 후)
            // 결제 수단이 카드인 경우 paid, 무통장 입금인 경우 pending
            $paymentMethod = $payment['method'] ?? '';
            $orderStatus = ($paymentMethod === 'card') ? 'paid' : 'pending';
            
            // 🔍 디버그: 주문 저장 전 로그
            error_log('[Orders API] 주문 저장 시작: orderNumber=' . $orderNumber . ', paymentMethod=' . $paymentMethod . ', orderStatus=' . $orderStatus . ', total=' . $total);
            error_log('[Orders API] 주문 저장 파라미터: userId=' . ($userId ?? 'NULL') . ', customerName=' . ($customer['name'] ?? 'N/A') . ', isGuest=' . ($isGuest ? 'yes' : 'no'));
            
            $orderId = db()->insert(
                "INSERT INTO orders (user_id, order_number, total_price, status, shipping_name, shipping_phone, shipping_address, guest_email, guest_session_id, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [
                    $userId, // NULL이면 비회원
                    $orderNumber,
                    $total,
                    $orderStatus,
                    $customer['name'] ?? '',
                    $customer['phone'] ?? '',
                    $customer['address'] ?? '',
                    $isGuest ? $guestEmail : null,
                    $isGuest ? $guestSessionId : null
                ]
            );
            
            // 🔍 디버그: INSERT 결과 확인
            error_log('[Orders API] 주문 INSERT 완료: orderId=' . $orderId . ', orderNumber=' . $orderNumber);

            // 3단계: 주문 상품 저장 및 재고 감소 (재고 확인 완료된 상품만)
            foreach ($validatedItems as $item) {
                $productId = $item['productId'];
                $productName = $item['productName'];
                $quantity = $item['quantity'];
                $price = $item['price'];
                $variantId = $item['variantId'];

                // 주문 상품 저장
                db()->insert(
                    "INSERT INTO order_items (order_id, product_id, product_name, quantity, price, variant_id, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW())",
                    [$orderId, $productId, $productName, $quantity, $price, $variantId]
                );

                // 재고 감소 (재고 확인 완료된 상품이므로 안전하게 감소)
                if ($variantId) {
                    $stockUpdateResult = db()->execute(
                        "UPDATE product_variants SET stock = stock - ? WHERE id = ?",
                        [$quantity, $variantId]
                    );
                    
                    if ($stockUpdateResult === 0) {
                        throw new Exception("재고 감소 실패: variantId={$variantId}");
                    }
                } else {
                    $stockUpdateResult = db()->execute(
                        "UPDATE products SET stock = stock - ? WHERE id = ?",
                        [$quantity, $productId]
                    );
                    
                    if ($stockUpdateResult === 0) {
                        throw new Exception("재고 감소 실패: productId={$productId}");
                    }
                }
            }

            // 쿠폰 사용 처리 (주문 저장과 함께 처리하여 확실하게)
            $couponCode = $payment['coupon'] ?? null;
            $discountAmount = (int)($payment['discount'] ?? 0);
            
            if (defined('APP_DEBUG') && APP_DEBUG) {
                error_log("[Orders API] 쿠폰 사용 처리 시작: couponCode=" . ($couponCode ?? 'NULL') . ", discountAmount={$discountAmount}, userId=" . ($userId ?? 'NULL') . ", orderId={$orderId}");
            }
            
            if ($couponCode && $discountAmount > 0 && $userId) {
                try {
                    // 쿠폰 코드로 쿠폰 ID 찾기
                    $coupon = db()->fetchOne(
                        "SELECT id FROM coupons WHERE code = ? AND active = 1",
                        [strtoupper(trim($couponCode))]
                    );
                    
                    if ($coupon) {
                        $couponId = (int)$coupon['id'];
                        
                        // 이미 사용된 쿠폰인지 확인
                        $alreadyUsed = db()->fetchOne(
                            "SELECT id FROM coupon_usages 
                             WHERE user_id = ? AND coupon_id = ?",
                            [$userId, $couponId]
                        );
                        
                        if ($alreadyUsed) {
                            if (defined('APP_DEBUG') && APP_DEBUG) {
                                error_log("[Orders API] 쿠폰 이미 사용됨: userId={$userId}, couponId={$couponId}");
                            }
                        } else {
                            // user_coupons 업데이트 (used = 0인 것만 업데이트하여 중복 방지)
                            $updateResult = db()->execute(
                                "UPDATE user_coupons SET used = 1, used_at = NOW(), order_id = ? 
                                 WHERE user_id = ? AND coupon_id = ? AND used = 0",
                                [$orderId, $userId, $couponId]
                            );
                            
                            if ($updateResult > 0) {
                                // coupon_usages에 기록 (중복 사용 방지)
                                try {
                                    $usageId = db()->insert(
                                        "INSERT INTO coupon_usages (user_id, coupon_id, order_id, order_number, discount_amount) 
                                         VALUES (?, ?, ?, ?, ?)",
                                        [$userId, $couponId, $orderId, $orderNumber, $discountAmount]
                                    );
                                    if (defined('APP_DEBUG') && APP_DEBUG) {
                                        error_log("[Orders API] 쿠폰 사용 처리 성공: usageId={$usageId}, userId={$userId}, couponId={$couponId}, orderId={$orderId}");
                                    }
                                } catch (Exception $e) {
                                    error_log("[Orders API] coupon_usages 기록 실패: " . $e->getMessage());
                                }
                                
                                // coupons의 used_count 증가
                                db()->execute(
                                    "UPDATE coupons SET used_count = used_count + 1 WHERE id = ?",
                                    [$couponId]
                                );
                            }
                        }
                    }
                } catch (Exception $e) {
                    error_log("[Orders API] 쿠폰 사용 처리 오류: " . $e->getMessage());
                    // 쿠폰 사용 실패해도 주문은 계속 진행
                }
            }

            $conn->commit();
            
            // 🔍 디버그: 주문 저장 성공 로그 (무통장 입금 확인)
            error_log('[Orders API] ✅ 주문 저장 성공: orderId=' . $orderId . ', orderNumber=' . $orderNumber . ', paymentMethod=' . ($paymentMethod ?? 'N/A') . ', orderStatus=' . $orderStatus);
            error_log('[Orders API] ✅ DB 저장 확인: orders 테이블에 INSERT 완료, orderId=' . $orderId);
            
            echo json_encode(['ok' => true, 'orderId' => $orderId, 'orderNumber' => $orderNumber], JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            if (isset($conn)) {
                $conn->rollBack();
                error_log('[Orders API] ❌ 트랜잭션 롤백 완료');
            }
            http_response_code(500);
            $errorMsg = '주문 저장 중 오류가 발생했습니다.';
            
            // 🔍 디버그: 예외 상세 로그
            error_log('[Orders API] ❌ 주문 저장 실패: ' . $e->getMessage());
            error_log('[Orders API] ❌ 예외 타입: ' . get_class($e));
            error_log('[Orders API] ❌ 스택 트레이스: ' . $e->getTraceAsString());
            error_log('[Orders API] ❌ paymentMethod=' . ($paymentMethod ?? 'N/A') . ', orderNumber=' . ($orderNumber ?? 'N/A'));
            
            if (defined('APP_DEBUG') && APP_DEBUG) {
                $errorMsg .= ' ' . $e->getMessage();
            }
            echo json_encode(['ok' => false, 'message' => $errorMsg, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        break;

    case 'PUT':
        // 주문 상태 변경 (관리자만)
        if (!$isAdmin) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => '관리자 권한이 필요합니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $data = json_decode(file_get_contents('php://input'), true);
        if (empty($data)) {
            $data = $_POST;
        }

        $orderNumber = trim($data['orderNumber'] ?? $data['id'] ?? '');
        $newStatus = trim($data['status'] ?? '');

        if (!$orderNumber || !$newStatus) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => '주문번호와 상태를 입력해주세요.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 한국어 상태를 영어로 변환
        $statusEn = reverse_map_order_status($newStatus);
        $allowedStatuses = ['pending', 'paid', 'preparing', 'shipping', 'delivered', 'cancelled'];
        
        if (!in_array($statusEn, $allowedStatuses)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => '올바르지 않은 상태입니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        try {
            // order_number로 주문 찾기
            $order = db()->fetchOne(
                "SELECT id, status FROM orders WHERE order_number = ?",
                [$orderNumber]
            );

            if (!$order) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'message' => '주문을 찾을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $oldStatus = $order['status'];
            
            // 상태 업데이트
            db()->execute(
                "UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?",
                [$statusEn, $order['id']]
            );
            
            // 취소 상태로 변경되는 경우 재고 복구
            if ($statusEn === 'cancelled' && $oldStatus !== 'cancelled') {
                restoreOrderStock($order['id']);
            }

            echo json_encode(['ok' => true, 'message' => '주문 상태가 변경되었습니다.'], JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            http_response_code(500);
            $errorMsg = '주문 상태 변경 중 오류가 발생했습니다.';
            if (defined('APP_DEBUG') && APP_DEBUG) {
                $errorMsg .= ' ' . $e->getMessage();
                error_log('Order status update error: ' . $e->getMessage());
            }
            echo json_encode(['ok' => false, 'message' => $errorMsg], JSON_UNESCAPED_UNICODE);
        }
        break;

    case 'PATCH':
        // 주문 취소 요청 또는 결제 확인 (회원/비회원 모두 지원)
        $data = json_decode(file_get_contents('php://input'), true);
        if (empty($data)) {
            $data = $_POST;
        }

        $orderNumber = trim($data['orderNumber'] ?? $data['id'] ?? '');
        $action = trim($data['action'] ?? ''); // 'cancel_request', 'confirm_payment', 'approve_cancel', 'reject_cancel'
        $guestEmail = trim($data['guestEmail'] ?? '');
        $guestPhone = trim($data['guestPhone'] ?? '');

        if (!$orderNumber || !$action) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => '주문번호와 액션을 입력해주세요.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        try {
            $order = db()->fetchOne(
                "SELECT id, status, user_id, guest_email, shipping_phone FROM orders WHERE order_number = ?",
                [$orderNumber]
            );

            if (!$order) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'message' => '주문을 찾을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            switch ($action) {
                case 'cancel_request':
                    // 사용자가 취소 요청 (회원/비회원 모두)
                    $currentUserId = $_SESSION['user_id'] ?? null;
                    $isGuestOrder = empty($order['user_id']);
                    
                    // 회원 주문인 경우: 본인 확인
                    if (!$isGuestOrder) {
                        if (empty($currentUserId) || $order['user_id'] != $currentUserId) {
                            http_response_code(403);
                            echo json_encode(['ok' => false, 'message' => '본인의 주문만 취소할 수 있습니다.'], JSON_UNESCAPED_UNICODE);
                            exit;
                        }
                    } else {
                        // 비회원 주문인 경우: 이메일 또는 전화번호로 인증
                        $isAuthorized = false;
                        if ($guestEmail) {
                            $isAuthorized = (strtolower(trim($order['guest_email'] ?? '')) === strtolower(trim($guestEmail)));
                        } else if ($guestPhone) {
                            $phoneDigits = preg_replace('/[^0-9]/', '', $guestPhone);
                            $orderPhoneDigits = preg_replace('/[^0-9]/', '', $order['shipping_phone'] ?? '');
                            $isAuthorized = ($orderPhoneDigits === $phoneDigits);
                        }
                        
                        if (!$isAuthorized) {
                            http_response_code(403);
                            echo json_encode(['ok' => false, 'message' => '주문 시 입력한 이메일 또는 전화번호를 확인해주세요.'], JSON_UNESCAPED_UNICODE);
                            exit;
                        }
                    }

                    // 취소 사유 가져오기
                    $reason = trim($data['reason'] ?? '');

                    // 결제대기 상태는 즉시 취소, 결제완료 상태는 취소 요청
                    if ($order['status'] === 'pending') {
                        // 결제대기 상태: 즉시 취소 및 재고 복구
                        try {
                            $conn = db()->getConnection();
                            $conn->beginTransaction();
                            
                            // 주문 상태 변경
                            db()->execute(
                                "UPDATE orders SET status = 'cancelled', cancel_reason = ?, updated_at = NOW() WHERE id = ?",
                                [$reason, $order['id']]
                            );
                            
                            // 재고 복구
                            restoreOrderStock($order['id']);
                            
                            $conn->commit();
                            echo json_encode(['ok' => true, 'message' => '주문이 취소되었습니다.'], JSON_UNESCAPED_UNICODE);
                        } catch (Exception $e) {
                            if (isset($conn)) {
                                $conn->rollBack();
                            }
                            error_log('[Orders API] 주문 취소 실패: ' . $e->getMessage());
                            http_response_code(500);
                            echo json_encode(['ok' => false, 'message' => '주문 취소 중 오류가 발생했습니다.'], JSON_UNESCAPED_UNICODE);
                            exit;
                        }
                    } else if ($order['status'] === 'paid' || $order['status'] === 'preparing') {
                        // 결제완료 또는 배송준비중 상태: 취소 요청
                        db()->execute(
                            "UPDATE orders SET status = 'cancel_requested', cancel_requested = 1, cancel_reason = ?, updated_at = NOW() WHERE id = ?",
                            [$reason, $order['id']]
                        );
                        echo json_encode(['ok' => true, 'message' => '취소 요청이 접수되었습니다. 관리자 승인 후 처리됩니다.'], JSON_UNESCAPED_UNICODE);
                    } else {
                        http_response_code(400);
                        echo json_encode(['ok' => false, 'message' => '현재 상태에서는 취소할 수 없습니다.'], JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                    break;

                case 'confirm_payment':
                    // 관리자가 결제 확인 (결제대기 → 결제완료)
                    if (!$isAdmin) {
                        http_response_code(403);
                        echo json_encode(['ok' => false, 'message' => '관리자 권한이 필요합니다.'], JSON_UNESCAPED_UNICODE);
                        exit;
                    }

                    if ($order['status'] !== 'pending') {
                        http_response_code(400);
                        echo json_encode(['ok' => false, 'message' => '결제대기 상태의 주문만 결제 확인할 수 있습니다.'], JSON_UNESCAPED_UNICODE);
                        exit;
                    }

                    db()->execute(
                        "UPDATE orders SET status = 'paid', updated_at = NOW() WHERE id = ?",
                        [$order['id']]
                    );

                    echo json_encode(['ok' => true, 'message' => '결제가 확인되었습니다.'], JSON_UNESCAPED_UNICODE);
                    break;

                case 'approve_cancel':
                    // 관리자가 취소 승인
                    if (!$isAdmin) {
                        http_response_code(403);
                        echo json_encode(['ok' => false, 'message' => '관리자 권한이 필요합니다.'], JSON_UNESCAPED_UNICODE);
                        exit;
                    }

                    try {
                        $conn = db()->getConnection();
                        $conn->beginTransaction();
                        
                        // 주문 상태 변경
                        db()->execute(
                            "UPDATE orders SET status = 'cancelled', cancel_requested = 0, updated_at = NOW() WHERE id = ?",
                            [$order['id']]
                        );
                        
                        // 재고 복구
                        restoreOrderStock($order['id']);
                        
                        $conn->commit();
                        echo json_encode(['ok' => true, 'message' => '주문 취소가 승인되었습니다.'], JSON_UNESCAPED_UNICODE);
                    } catch (Exception $e) {
                        if (isset($conn)) {
                            $conn->rollBack();
                        }
                        error_log('[Orders API] 취소 승인 실패: ' . $e->getMessage());
                        http_response_code(500);
                        echo json_encode(['ok' => false, 'message' => '취소 승인 중 오류가 발생했습니다.'], JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                    break;

                case 'reject_cancel':
                    // 관리자가 취소 거부
                    if (!$isAdmin) {
                        http_response_code(403);
                        echo json_encode(['ok' => false, 'message' => '관리자 권한이 필요합니다.'], JSON_UNESCAPED_UNICODE);
                        exit;
                    }

                    db()->execute(
                        "UPDATE orders SET cancel_requested = 0, cancel_reason = NULL WHERE id = ?",
                        [$order['id']]
                    );

                    echo json_encode(['ok' => true, 'message' => '취소 요청이 거부되었습니다.'], JSON_UNESCAPED_UNICODE);
                    break;

                default:
                    http_response_code(400);
                    echo json_encode(['ok' => false, 'message' => '올바르지 않은 액션입니다.'], JSON_UNESCAPED_UNICODE);
            }
        } catch (Exception $e) {
            http_response_code(500);
            $errorMsg = '처리 중 오류가 발생했습니다.';
            if (defined('APP_DEBUG') && APP_DEBUG) {
                $errorMsg .= ' ' . $e->getMessage();
                error_log('Order action error: ' . $e->getMessage());
            }
            echo json_encode(['ok' => false, 'message' => $errorMsg], JSON_UNESCAPED_UNICODE);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(['ok' => false, 'message' => '지원하지 않는 메서드입니다.'], JSON_UNESCAPED_UNICODE);
}

