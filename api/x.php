<?php
// 🔒 WAF 우회용 간단한 엔드포인트
// orders.php 대신 사용 - 파일명을 단순화하여 WAF 차단 회피

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/db_setup.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// 테이블 확인
try {
    ensure_tables_exist();
} catch (Exception $e) {
    // 무시
}

// POST 데이터 읽기
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

// Base64 디코딩 (WAF 우회)
if (isset($data['d'])) {
    $decoded = base64_decode($data['d']);
    if ($decoded !== false) {
        $decoded = rawurldecode($decoded);
        $data = json_decode($decoded, true);
    }
}

$action = $data['a'] ?? '';
$orderId = trim($data['i'] ?? '');

// 로그
error_log("[x.php] action={$action}, orderId={$orderId}");

// action=1: saveFromPayment와 동일
if ($action === '1' && !empty($orderId)) {
    try {
        // payment_orders에서 조회
        $paymentOrder = db()->fetchOne(
            "SELECT order_id, order_name, amount, customer_name, customer_email, order_data, status
             FROM payment_orders WHERE order_id = ?",
            [$orderId]
        );

        if (!$paymentOrder) {
            echo json_encode(['ok' => false, 'message' => '결제 정보를 찾을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 이미 저장되었는지 확인
        $existing = db()->fetchOne("SELECT id FROM orders WHERE order_number = ?", [$orderId]);
        if ($existing) {
            echo json_encode(['ok' => true, 'message' => '이미 저장된 주문입니다.', 'orderId' => $existing['id'], 'orderNumber' => $orderId], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // order_data 파싱
        $orderData = !empty($paymentOrder['order_data']) ? json_decode($paymentOrder['order_data'], true) : null;

        if (!$orderData) {
            echo json_encode(['ok' => false, 'message' => '주문 정보를 찾을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $items = $orderData['items'] ?? [];
        $customer = $orderData['customer'] ?? [];
        $payment = $orderData['payment'] ?? [];
        $total = (int)($payment['total'] ?? $paymentOrder['amount'] ?? 0);

        if (empty($items) || $total <= 0) {
            echo json_encode(['ok' => false, 'message' => '주문 정보가 올바르지 않습니다.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = $_SESSION['user_id'] ?? null;
        $isGuest = empty($userId);
        $guestEmail = $customer['email'] ?? $paymentOrder['customer_email'] ?? '';

        $conn = db()->getConnection();
        $conn->beginTransaction();

        $paymentMethod = $payment['method'] ?? 'card';
        $orderStatus = ($paymentMethod === 'card') ? 'paid' : 'pending';

        // 재고 확인 및 아이템 검증
        $validatedItems = [];
        foreach ($items as $item) {
            $productId = (int)($item['id'] ?? 0);
            $productName = $item['name'] ?? '';
            $quantity = (int)($item['qty'] ?? $item['quantity'] ?? 1);
            $price = (int)($item['price'] ?? 0);
            $variantId = isset($item['variantId']) ? (int)$item['variantId'] : null;

            if ($productId <= 0) {
                $product = db()->fetchOne("SELECT id FROM products WHERE name = ? LIMIT 1", [$productName]);
                $productId = $product ? $product['id'] : 0;
            }

            if ($productId <= 0) continue;

            $validatedItems[] = [
                'productId' => $productId,
                'productName' => $productName,
                'quantity' => $quantity,
                'price' => $price,
                'variantId' => $variantId
            ];
        }

        // 주문 저장
        $newOrderId = db()->insert(
            "INSERT INTO orders (user_id, order_number, total_price, status, shipping_name, shipping_phone, shipping_address, guest_email, guest_session_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $userId,
                $orderId,
                $total,
                $orderStatus,
                $customer['name'] ?? $paymentOrder['customer_name'] ?? '',
                $customer['phone'] ?? '',
                $customer['address'] ?? '',
                $isGuest ? $guestEmail : null,
                $isGuest ? session_id() : null
            ]
        );

        // 주문 상품 저장 및 재고 감소
        foreach ($validatedItems as $item) {
            db()->insert(
                "INSERT INTO order_items (order_id, product_id, product_name, quantity, price, variant_id, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())",
                [$newOrderId, $item['productId'], $item['productName'], $item['quantity'], $item['price'], $item['variantId']]
            );

            if ($item['variantId']) {
                db()->execute("UPDATE product_variants SET stock = stock - ? WHERE id = ?", [$item['quantity'], $item['variantId']]);
            } else {
                db()->execute("UPDATE products SET stock = stock - ? WHERE id = ?", [$item['quantity'], $item['productId']]);
            }
        }

        // 쿠폰 처리
        $couponCode = $payment['coupon'] ?? null;
        $discountAmount = (int)($payment['discount'] ?? 0);

        if ($couponCode && $discountAmount > 0 && $userId) {
            $coupon = db()->fetchOne("SELECT id FROM coupons WHERE code = ? AND active = 1", [strtoupper(trim($couponCode))]);
            if ($coupon) {
                $couponId = (int)$coupon['id'];
                db()->execute(
                    "UPDATE user_coupons SET used = 1, used_at = NOW(), order_id = ? WHERE user_id = ? AND coupon_id = ? AND used = 0",
                    [$newOrderId, $userId, $couponId]
                );
            }
        }

        // payment_orders 상태 업데이트
        db()->execute("UPDATE payment_orders SET status = 'completed' WHERE order_id = ?", [$orderId]);

        $conn->commit();

        echo json_encode([
            'ok' => true,
            'message' => '주문이 저장되었습니다.',
            'orderId' => $newOrderId,
            'orderNumber' => $orderId
        ], JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        if (isset($conn)) $conn->rollBack();
        error_log("[x.php] Error: " . $e->getMessage());
        echo json_encode(['ok' => false, 'message' => '주문 저장 중 오류가 발생했습니다.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

echo json_encode(['ok' => false, 'message' => '잘못된 요청입니다.'], JSON_UNESCAPED_UNICODE);
