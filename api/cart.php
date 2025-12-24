<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/db_setup.php';

header('Content-Type: application/json; charset=utf-8');

// 테이블 자동 생성
ensure_tables_exist();

// 로그인 확인
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => '로그인이 필요합니다.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($method) {
        case 'GET':
            // 장바구니 조회
            $cartItems = db()->fetchAll("
                SELECT 
                    ci.id as dbId,
                    ci.product_id,
                    p.name,
                    p.image as imageUrl,
                    ci.variant_id,
                    pv.volume,
                    COALESCE(pv.price, p.price) as price,
                    ci.quantity as qty,
                    COALESCE(pv.stock, p.stock) as stock
                FROM cart_items ci
                INNER JOIN products p ON ci.product_id = p.id
                LEFT JOIN product_variants pv ON ci.variant_id = pv.id
                WHERE ci.user_id = ?
                ORDER BY ci.created_at DESC
            ", [$userId]);
            
            // 이미지 URL 처리 및 데이터 구조 변환
            foreach ($cartItems as &$item) {
                // DB ID는 dbId로, product_id는 id로
                $item['id'] = $item['product_id'];
                $item['dbId'] = $item['dbId'];
                $item['variantId'] = $item['variant_id'];
                
                if (!empty($item['imageUrl']) && !str_starts_with($item['imageUrl'], 'http') && !str_starts_with($item['imageUrl'], 'data:')) {
                    $item['imageUrl'] = SITE_URL . '/' . ltrim($item['imageUrl'], '/');
                }
                // variant가 있으면 이름에 용량 추가
                if (!empty($item['variant_id']) && !empty($item['volume'])) {
                    $item['name'] = $item['name'] . ' (' . $item['volume'] . ')';
                }
            }
            
            echo json_encode(['ok' => true, 'items' => $cartItems], JSON_UNESCAPED_UNICODE);
            break;
            
        case 'POST':
            // 장바구니에 추가
            $data = json_decode(file_get_contents('php://input'), true);
            
            if (empty($data['product_id'])) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'message' => '상품 ID가 필요합니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            
            $productId = (int) $data['product_id'];
            $variantId = !empty($data['variant_id']) ? (int) $data['variant_id'] : null;
            $quantity = !empty($data['quantity']) ? (int) $data['quantity'] : 1;
            
            // 기존 장바구니 아이템 확인
            $existing = db()->fetchOne("
                SELECT id, quantity FROM cart_items 
                WHERE user_id = ? AND product_id = ? AND (variant_id = ? OR (variant_id IS NULL AND ? IS NULL))
            ", [$userId, $productId, $variantId, $variantId]);
            
            // 재고 확인
            $currentQty = $existing ? (int)$existing['quantity'] : 0;
            $newQuantity = $currentQty + $quantity;
            
            if ($variantId) {
                // variant 재고 확인
                $variant = db()->fetchOne("SELECT stock FROM product_variants WHERE id = ?", [$variantId]);
                if ($variant && isset($variant['stock']) && $variant['stock'] !== null) {
                    $stock = (int)$variant['stock'];
                    if ($stock > 0 && $newQuantity > $stock) {
                        http_response_code(400);
                        echo json_encode([
                            'ok' => false, 
                            'message' => "재고가 부족합니다. (현재 재고: {$stock}개, 장바구니: {$currentQty}개)"
                        ], JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                }
            } else {
                // 상품 재고 확인
                $product = db()->fetchOne("SELECT stock FROM products WHERE id = ?", [$productId]);
                if ($product && isset($product['stock']) && $product['stock'] !== null) {
                    $stock = (int)$product['stock'];
                    if ($stock > 0 && $newQuantity > $stock) {
                        http_response_code(400);
                        echo json_encode([
                            'ok' => false, 
                            'message' => "재고가 부족합니다. (현재 재고: {$stock}개, 장바구니: {$currentQty}개)"
                        ], JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                }
            }
            
            if ($existing) {
                // 기존 아이템이 있으면 수량 증가
                db()->execute("
                    UPDATE cart_items 
                    SET quantity = ?, updated_at = NOW() 
                    WHERE id = ?
                ", [$newQuantity, $existing['id']]);
                $cartItemId = $existing['id'];
            } else {
                // 새 아이템 추가
                $cartItemId = db()->insert("
                    INSERT INTO cart_items (user_id, product_id, variant_id, quantity) 
                    VALUES (?, ?, ?, ?)
                ", [$userId, $productId, $variantId, $quantity]);
            }
            
            echo json_encode(['ok' => true, 'id' => $cartItemId], JSON_UNESCAPED_UNICODE);
            break;
            
        case 'PUT':
            // 장바구니 수량 수정
            $data = json_decode(file_get_contents('php://input'), true);
            
            if (empty($data['id']) || empty($data['quantity'])) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'message' => 'ID와 수량이 필요합니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            
            $cartItemId = (int) $data['id'];
            $quantity = (int) $data['quantity'];
            
            if ($quantity <= 0) {
                // 수량이 0 이하면 삭제
                db()->execute("DELETE FROM cart_items WHERE id = ? AND user_id = ?", [$cartItemId, $userId]);
            } else {
                // 장바구니 아이템 정보 가져오기
                $cartItem = db()->fetchOne("
                    SELECT ci.product_id, ci.variant_id 
                    FROM cart_items ci 
                    WHERE ci.id = ? AND ci.user_id = ?
                ", [$cartItemId, $userId]);
                
                if (!$cartItem) {
                    http_response_code(404);
                    echo json_encode(['ok' => false, 'message' => '장바구니 아이템을 찾을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                
                // 재고 확인
                if ($cartItem['variant_id']) {
                    // variant 재고 확인
                    $variant = db()->fetchOne("SELECT stock FROM product_variants WHERE id = ?", [$cartItem['variant_id']]);
                    if ($variant && isset($variant['stock']) && $variant['stock'] !== null) {
                        $stock = (int)$variant['stock'];
                        if ($stock > 0 && $quantity > $stock) {
                            http_response_code(400);
                            echo json_encode([
                                'ok' => false, 
                                'message' => "재고가 부족합니다. (현재 재고: {$stock}개)"
                            ], JSON_UNESCAPED_UNICODE);
                            exit;
                        }
                    }
                } else {
                    // 상품 재고 확인
                    $product = db()->fetchOne("SELECT stock FROM products WHERE id = ?", [$cartItem['product_id']]);
                    if ($product && isset($product['stock']) && $product['stock'] !== null) {
                        $stock = (int)$product['stock'];
                        if ($stock > 0 && $quantity > $stock) {
                            http_response_code(400);
                            echo json_encode([
                                'ok' => false, 
                                'message' => "재고가 부족합니다. (현재 재고: {$stock}개)"
                            ], JSON_UNESCAPED_UNICODE);
                            exit;
                        }
                    }
                }
                
                // 수량 업데이트
                $affected = db()->execute("
                    UPDATE cart_items 
                    SET quantity = ?, updated_at = NOW() 
                    WHERE id = ? AND user_id = ?
                ", [$quantity, $cartItemId, $userId]);
                
                if ($affected === 0) {
                    http_response_code(404);
                    echo json_encode(['ok' => false, 'message' => '장바구니 아이템을 찾을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }
            
            echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
            break;
            
        case 'DELETE':
            // 장바구니 아이템 삭제
            $data = json_decode(file_get_contents('php://input'), true);
            
            if (empty($data['id'])) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'message' => 'ID가 필요합니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            
            $cartItemId = (int) $data['id'];
            $affected = db()->execute("DELETE FROM cart_items WHERE id = ? AND user_id = ?", [$cartItemId, $userId]);
            
            if ($affected === 0) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'message' => '장바구니 아이템을 찾을 수 없습니다.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            
            echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
            break;
            
        default:
            http_response_code(405);
            echo json_encode(['ok' => false, 'message' => '지원하지 않는 메서드입니다.'], JSON_UNESCAPED_UNICODE);
            break;
    }
} catch (Exception $e) {
    error_log('[Cart API] 오류: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => '서버 오류가 발생했습니다.'], JSON_UNESCAPED_UNICODE);
}

