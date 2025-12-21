<?php
// api/products.php
// 상품 CRUD API

// 세션 시작 (인증 체크용)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// CORS 설정 - 같은 도메인만 허용 (프로덕션용)
$allowed_origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
if (strpos($allowed_origin, 'localhost') !== false || $allowed_origin === '') {
    header('Access-Control-Allow-Origin: ' . ($allowed_origin ?: '*'));
}
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Credentials: true');

// OPTIONS 요청 처리 (CORS preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/db_setup.php';

// 테이블 자동 생성
ensure_tables_exist();

// 에러 리포팅 (배포 서버 디버깅용)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

$method = $_SERVER['REQUEST_METHOD'];
$path = isset($_SERVER['PATH_INFO']) ? trim($_SERVER['PATH_INFO'], '/') : '';
$pathParts = $path ? explode('/', $path) : [];

// ID 추출 (있으면)
$id = isset($pathParts[0]) && is_numeric($pathParts[0]) ? (int)$pathParts[0] : null;

// 상품에 variants 추가하는 헬퍼 함수
function addVariantsToProduct($product) {
    if (!$product) return $product;
    try {
        $variants = db()->fetchAll(
            "SELECT id, volume, price, stock, is_default, sort_order
             FROM product_variants
             WHERE product_id = ?
             ORDER BY sort_order ASC, price ASC",
            [$product['id']]
        );
        $product['variants'] = $variants ?: [];
    } catch (Exception $e) {
        // variants 테이블이 없으면 빈 배열 반환
        $product['variants'] = [];
    }
    // type 필드를 category로도 매핑 (프론트엔드 호환성)
    if (isset($product['type']) && !isset($product['category'])) {
        $product['category'] = $product['type'];
    }
    // emotion_keys를 배열로 변환 (JSON 문자열인 경우)
    if (isset($product['emotion_keys']) && is_string($product['emotion_keys']) && !empty($product['emotion_keys'])) {
        try {
            $product['emotionKeys'] = json_decode($product['emotion_keys'], true);
            if (!is_array($product['emotionKeys'])) {
                $product['emotionKeys'] = [];
            }
        } catch (Exception $e) {
            $product['emotionKeys'] = [];
        }
    } else {
        $product['emotionKeys'] = [];
    }
    // fragrance_type을 fragranceType으로도 매핑
    if (isset($product['fragrance_type']) && !isset($product['fragranceType'])) {
        $product['fragranceType'] = $product['fragrance_type'];
    }
    // image를 imageUrl로도 매핑 (프론트엔드 호환성) - NULL이나 빈 문자열이 아닐 때만
    if (isset($product['image']) && $product['image'] !== null && $product['image'] !== '') {
        $trimmedImage = trim($product['image']);
        if ($trimmedImage !== '' && $trimmedImage !== 'null' && $trimmedImage !== 'NULL' && strlen($trimmedImage) > 10 && !isset($product['imageUrl'])) {
            $product['imageUrl'] = $trimmedImage;
        }
    }
    // detail_image를 detailImageUrl로도 매핑 (프론트엔드 호환성) - NULL이나 빈 문자열이 아닐 때만
    if (isset($product['detail_image']) && $product['detail_image'] !== null && $product['detail_image'] !== '') {
        $trimmedDetailImage = trim($product['detail_image']);
        if ($trimmedDetailImage !== '' && $trimmedDetailImage !== 'null' && $trimmedDetailImage !== 'NULL' && strlen($trimmedDetailImage) > 10 && !isset($product['detailImageUrl'])) {
            $product['detailImageUrl'] = $trimmedDetailImage;
        }
    }
    return $product;
}

// 관리자 API 체크 (GET 요청은 public, 나머지는 관리자만)
if ($method !== 'GET') {
    require_once __DIR__ . '/../admin/guard.php';
}

try {
    switch ($method) {
        case 'GET':
            if ($id) {
                // 단일 상품 조회 (variants 포함) - 인덱스 활용
                $product = db()->fetchOne("SELECT * FROM products WHERE id = ? LIMIT 1", [$id]);
                if ($product) {
                    $product = addVariantsToProduct($product);
                    echo json_encode($product);
                } else {
                    http_response_code(404);
                    echo json_encode(['error' => '상품을 찾을 수 없습니다.']);
                }
            } else {
                // 쿼리 실행 시간 측정 시작
                $startTime = microtime(true);
                
                // 전체 상품 목록 조회 (판매중 상품만, 상태 인덱스 활용)
                // 페이징 및 필터링 지원
                $status = $_GET['status'] ?? null;
                $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : null;
                $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
                $page = isset($_GET['page']) ? (int)$_GET['page'] : null;
                $category = $_GET['category'] ?? null;
                $fragrance = $_GET['fragrance'] ?? null;
                $filter = $_GET['filter'] ?? null;
                $search = $_GET['search'] ?? null;
                $sort = $_GET['sort'] ?? null;
                $featured = isset($_GET['featured']) ? filter_var($_GET['featured'], FILTER_VALIDATE_BOOLEAN) : false;
                
                // page 파라미터가 있으면 offset 계산
                if ($page !== null && $page > 0 && $limit !== null) {
                    $offset = ($page - 1) * $limit;
                }
                
                // featured가 true면 main_products 테이블에서 관리자 추천 ID 조회
                $featuredProductIds = [];
                if ($featured) {
                    try {
                        $mainProducts = db()->fetchAll(
                            "SELECT product_id FROM main_products ORDER BY `order` ASC LIMIT 12"
                        );
                        $featuredProductIds = array_map(function($item) {
                            return (int)$item['product_id'];
                        }, $mainProducts);
                        if (empty($featuredProductIds)) {
                            // 관리자 추천이 없으면 빈 결과 반환
                            echo json_encode([
                                'items' => [],
                                'total' => 0,
                                'page' => $page ?? 1,
                                'limit' => $limit ?? null
                            ], JSON_UNESCAPED_UNICODE);
                            exit;
                        }
                    } catch (Exception $e) {
                        // main_products 테이블이 없거나 에러면 빈 배열
                        $featuredProductIds = [];
                    }
                }
                
                // 목록 조회용 최소 필드 (성능 최적화)
                $fieldsList = "id, name, type, price, rating, reviews, badge, image, status, fragrance_type";
                $fieldsDetail = "id, name, type, price, originalPrice, rating, reviews, badge, `desc`, image, detail_image, stock, status, fragrance_type, emotion_keys, created_at, updated_at";
                $fields = ($limit !== null && $limit > 0 && !$search) ? $fieldsList : $fieldsDetail;
                
                $query = "SELECT {$fields} FROM products";
                $params = [];
                $whereConditions = [];
                
                // status 파라미터가 있으면 해당 status만, 없으면 판매중만 (프론트엔드 목록 조회 기본값)
                if ($status) {
                    $whereConditions[] = "status = ?";
                    $params[] = $status;
                } else {
                    // 프론트엔드 목록 조회는 기본적으로 판매중만
                    $whereConditions[] = "(status = '판매중' OR status IS NULL OR status = '')";
                }
                
                // featured 필터링 (관리자 추천)
                if ($featured && !empty($featuredProductIds)) {
                    $placeholders = implode(',', array_fill(0, count($featuredProductIds), '?'));
                    $whereConditions[] = "id IN ($placeholders)";
                    $params = array_merge($params, $featuredProductIds);
                }
                
                // category 필터링 (type 필드 사용)
                if ($category) {
                    $whereConditions[] = "type = ?";
                    $params[] = $category;
                }
                
                // fragrance 필터링 (fragrance_type 필드 사용, 대소문자 구분 없이)
                if ($fragrance) {
                    $whereConditions[] = "LOWER(fragrance_type) = LOWER(?)";
                    $params[] = $fragrance;
                }
                
                // filter 필터링 (badge 또는 reviews 기준)
                if ($filter === 'best') {
                    // BEST 배지가 있거나 리뷰가 10개 이상
                    $whereConditions[] = "(badge = 'BEST' OR badge = 'best' OR reviews >= 10)";
                } elseif ($filter === 'new') {
                    // NEW 배지가 있는 상품
                    $whereConditions[] = "(badge = 'NEW' OR badge = 'new')";
                }
                
                // search 필터링 (name, desc, type에서 검색)
                if ($search) {
                    $whereConditions[] = "(name LIKE ? OR `desc` LIKE ? OR type LIKE ?)";
                    $searchTerm = '%' . $search . '%';
                    $params[] = $searchTerm;
                    $params[] = $searchTerm;
                    $params[] = $searchTerm;
                }
                
                // WHERE 절 구성
                if (!empty($whereConditions)) {
                    $query .= " WHERE " . implode(" AND ", $whereConditions);
                }
                
                // 정렬: sort 파라미터 또는 filter에 따라
                $orderBy = " ORDER BY ";
                if ($sort === 'popular') {
                    $orderBy .= "reviews DESC, id DESC";
                } elseif ($sort === 'newest') {
                    $orderBy .= "id DESC";
                } elseif ($sort === 'price-low') {
                    $orderBy .= "price ASC, id DESC";
                } elseif ($sort === 'price-high') {
                    $orderBy .= "price DESC, id DESC";
                } elseif ($filter === 'best') {
                    $orderBy .= "reviews DESC, id DESC";
                } elseif ($filter === 'new') {
                    $orderBy .= "id DESC";
                } elseif ($featured) {
                    // featured일 때는 main_products의 order 순서 유지
                    if (!empty($featuredProductIds)) {
                        $orderBy .= "FIELD(id, " . implode(',', $featuredProductIds) . ")";
                    } else {
                        $orderBy .= "id DESC";
                    }
                } else {
                    $orderBy .= "id DESC";
                }
                $query .= $orderBy;
                
                // LIMIT 적용 (N+1 방지 및 성능 최적화)
                if ($limit !== null && $limit > 0) {
                    $query .= " LIMIT ? OFFSET ?";
                    $params[] = $limit;
                    $params[] = $offset;
                }
                
                // Total count 조회 (페이징용) - WHERE 조건만 복사해서 COUNT 쿼리
                $totalCount = 0;
                if ($limit !== null || $page !== null) {
                    $countQuery = "SELECT COUNT(*) as total FROM products";
                    $countWhereConditions = [];
                    $countParams = [];
                    
                    // status 조건
                    if ($status) {
                        $countWhereConditions[] = "status = ?";
                        $countParams[] = $status;
                    } else {
                        $countWhereConditions[] = "(status = '판매중' OR status IS NULL OR status = '')";
                    }
                    
                    // featured 조건
                    if ($featured && !empty($featuredProductIds)) {
                        $placeholders = implode(',', array_fill(0, count($featuredProductIds), '?'));
                        $countWhereConditions[] = "id IN ($placeholders)";
                        $countParams = array_merge($countParams, $featuredProductIds);
                    }
                    
                    // category 조건
                    if ($category) {
                        $countWhereConditions[] = "type = ?";
                        $countParams[] = $category;
                    }
                    
                    // fragrance 조건
                    if ($fragrance) {
                        $countWhereConditions[] = "LOWER(fragrance_type) = LOWER(?)";
                        $countParams[] = $fragrance;
                    }
                    
                    // filter 조건
                    if ($filter === 'best') {
                        $countWhereConditions[] = "(badge = 'BEST' OR badge = 'best' OR reviews >= 10)";
                    } elseif ($filter === 'new') {
                        $countWhereConditions[] = "(badge = 'NEW' OR badge = 'new')";
                    }
                    
                    // search 조건
                    if ($search) {
                        $countWhereConditions[] = "(name LIKE ? OR `desc` LIKE ? OR type LIKE ?)";
                        $searchTerm = '%' . $search . '%';
                        $countParams[] = $searchTerm;
                        $countParams[] = $searchTerm;
                        $countParams[] = $searchTerm;
                    }
                    
                    if (!empty($countWhereConditions)) {
                        $countQuery .= " WHERE " . implode(" AND ", $countWhereConditions);
                    }
                    
                    try {
                        $countResult = db()->fetchOne($countQuery, $countParams);
                        $totalCount = (int)($countResult['total'] ?? 0);
                    } catch (Exception $e) {
                        if (defined('APP_DEBUG') && APP_DEBUG) {
                            error_log('[Products API] Count query error: ' . $e->getMessage());
                        }
                        // count 실패해도 계속 진행
                    }
                }
                
                $queryStart = microtime(true);
                try {
                    $products = db()->fetchAll($query, $params);
                    $queryTime = microtime(true) - $queryStart;
                    $rowCount = count($products);
                    
                    // 디버그 모드에서만 상세 로그 출력
                    if (defined('APP_DEBUG') && APP_DEBUG) {
                        error_log('[Products API] Query time: ' . round($queryTime * 1000, 2) . 'ms, Products count: ' . $rowCount);
                    }
                } catch (Exception $e) {
                    $queryTime = microtime(true) - $queryStart;
                    // 에러는 항상 로그에 기록 (프로덕션에서도 중요)
                    error_log('[Products API] DB query error: ' . $e->getMessage());
                    if (defined('APP_DEBUG') && APP_DEBUG) {
                        error_log('[Products API] Stack trace: ' . $e->getTraceAsString());
                    }
                    http_response_code(500);
                    echo json_encode(['ok' => false, 'error' => '상품 목록 조회 중 오류가 발생했습니다.', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                
                // 목록 조회일 때는 variants 생략 (성능 최적화)
                // 상세 조회나 검색일 때만 variants 포함
                $includeVariants = ($search !== null || $limit === null);
                
                if ($includeVariants) {
                    // N+1 문제 해결: 모든 variants를 한 번에 조회
                    $variantStart = microtime(true);
                    $productIds = array_column($products, 'id');
                    $allVariants = [];
                    if (!empty($productIds)) {
                        try {
                            $placeholders = implode(',', array_fill(0, count($productIds), '?'));
                            $variantQuery = "SELECT id, product_id, volume, price, stock, is_default, sort_order
                                             FROM product_variants
                                             WHERE product_id IN ($placeholders)
                                             ORDER BY product_id ASC, sort_order ASC, price ASC";
                            if (defined('APP_DEBUG') && APP_DEBUG) {
                                error_log('[Products API] Variants query: ' . $variantQuery);
                                error_log('[Products API] Variants params: ' . json_encode($productIds));
                            }
                            $allVariants = db()->fetchAll($variantQuery, $productIds);
                        } catch (Exception $e) {
                            if (defined('APP_DEBUG') && APP_DEBUG) {
                                error_log('[Products API] Variants query error: ' . $e->getMessage());
                                error_log('[Products API] Variants stack trace: ' . $e->getTraceAsString());
                            }
                            $allVariants = [];
                        }
                    }
                    
                    // variants를 product_id로 그룹화
                    $variantsByProduct = [];
                    foreach ($allVariants as $variant) {
                        $pid = $variant['product_id'];
                        if (!isset($variantsByProduct[$pid])) {
                            $variantsByProduct[$pid] = [];
                        }
                        $variantsByProduct[$pid][] = $variant;
                    }
                    if (defined('APP_DEBUG') && APP_DEBUG) {
                        $variantTime = microtime(true) - $variantStart;
                        error_log('[Products API] Variants query time: ' . round($variantTime * 1000, 2) . 'ms, Variants count: ' . count($allVariants));
                    }
                }
                
                // 상품 데이터 후처리
                foreach ($products as &$p) {
                    if ($includeVariants) {
                        $p['variants'] = $variantsByProduct[$p['id']] ?? [];
                    } else {
                        $p['variants'] = []; // 목록 조회는 variants 없음
                    }
                    
                    // 필드 매핑
                    if (isset($p['type']) && !isset($p['category'])) {
                        $p['category'] = $p['type'];
                    }
                    if (isset($p['emotion_keys']) && is_string($p['emotion_keys']) && !empty($p['emotion_keys'])) {
                        try {
                            $p['emotionKeys'] = json_decode($p['emotion_keys'], true);
                            if (!is_array($p['emotionKeys'])) {
                                $p['emotionKeys'] = [];
                            }
                        } catch (Exception $e) {
                            $p['emotionKeys'] = [];
                        }
                    } else {
                        $p['emotionKeys'] = [];
                    }
                    if (isset($p['fragrance_type']) && !isset($p['fragranceType'])) {
                        $p['fragranceType'] = $p['fragrance_type'];
                    }
                    if (isset($p['image']) && $p['image'] !== null && $p['image'] !== '') {
                        $trimmedImage = trim($p['image']);
                        if ($trimmedImage !== '' && $trimmedImage !== 'null' && $trimmedImage !== 'NULL' && strlen($trimmedImage) > 10 && !isset($p['imageUrl'])) {
                            $p['imageUrl'] = $trimmedImage;
                        }
                    }
                    if (isset($p['detail_image']) && $p['detail_image'] !== null && $p['detail_image'] !== '') {
                        $trimmedDetailImage = trim($p['detail_image']);
                        if ($trimmedDetailImage !== '' && $trimmedDetailImage !== 'null' && $trimmedDetailImage !== 'NULL' && strlen($trimmedDetailImage) > 10 && !isset($p['detailImageUrl'])) {
                            $p['detailImageUrl'] = $trimmedDetailImage;
                        }
                    }
                }
                
                if (defined('APP_DEBUG') && APP_DEBUG) {
                    $totalTime = microtime(true) - $startTime;
                    error_log('[Products API] Total time: ' . round($totalTime * 1000, 2) . 'ms, Products: ' . count($products) . ', Total: ' . $totalCount);
                }
                
                // 응답 형식: { items, total, page, limit }
                $response = [
                    'items' => $products,
                    'total' => $totalCount > 0 ? $totalCount : count($products), // total이 없으면 현재 개수
                    'page' => $page ?? 1,
                    'limit' => $limit ?? count($products)
                ];
                
                echo json_encode($response, JSON_UNESCAPED_UNICODE);
            }
            break;

        case 'POST':
            // 관리자 인증 필요
            if (!ensure_admin_api()) {
                exit;
            }

            // 상품 등록
            $data = json_decode(file_get_contents('php://input'), true);

            if (empty($data['name'])) {
                http_response_code(400);
                echo json_encode(['error' => '상품명은 필수입니다.']);
                exit;
            }

            // category/type 값 검증 및 정리
            $category = $data['category'] ?? $data['type'] ?? '향수';
            $validCategories = ['향수', '바디미스트', '헤어미스트', '디퓨저', '섬유유연제', '룸스프레이'];
            // category가 너무 길거나 유효하지 않으면 기본값 사용
            if (strlen($category) > 50 || !in_array($category, $validCategories)) {
                $category = '향수';
            }

            // price는 variants의 기본 가격이 있으면 사용, 없으면 0 (호환성 유지)
            $price = isset($data['price']) && $data['price'] > 0 ? (int)$data['price'] : 0;

            // 향기 타입 및 감정 키 처리
            $fragranceType = !empty($data['fragranceType']) ? trim($data['fragranceType']) : null;
            $emotionKeys = null;
            if (!empty($data['emotionKeys']) && is_array($data['emotionKeys'])) {
                $emotionKeys = json_encode($data['emotionKeys'], JSON_UNESCAPED_UNICODE);
            } elseif (!empty($data['emotionKeys']) && is_string($data['emotionKeys'])) {
                $emotionKeys = $data['emotionKeys'];
            }

            // 이미지 데이터 처리: 빈 문자열이면 NULL로
            $imageData = $data['imageUrl'] ?? $data['image'] ?? null;
            if ($imageData !== null) {
                $imageData = trim($imageData);
                if ($imageData === '' || $imageData === 'null' || $imageData === 'NULL') {
                    $imageData = null;
                }
            }
            
            $detailImageData = $data['detailImageUrl'] ?? $data['detail_image'] ?? null;
            if ($detailImageData !== null) {
                $detailImageData = trim($detailImageData);
                if ($detailImageData === '' || $detailImageData === 'null' || $detailImageData === 'NULL') {
                    $detailImageData = null;
                }
            }

            // status 값 처리: 기본값 '판매중' 보장
            $status = !empty($data['status']) ? trim($data['status']) : '판매중';
            // 유효한 status 값 검증
            $validStatuses = ['판매중', '품절', '숨김'];
            if (!in_array($status, $validStatuses)) {
                $status = '판매중'; // 기본값으로 강제 설정
            }
            
            // stock 값 처리: 기본값 10 (테스트/전시 목적)
            $stock = isset($data['stock']) ? (int)$data['stock'] : 10;
            if ($stock < 0) {
                $stock = 10; // 음수면 기본값으로 설정
            }
            
            error_log('[Products API] 상품 등록 시작 - name: ' . $data['name'] . ', status: ' . $status . ', stock: ' . $stock);
            
            $sql = "INSERT INTO products (name, type, price, originalPrice, rating, reviews, badge, `desc`, image, detail_image, stock, status, fragrance_type, emotion_keys)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $params = [
                $data['name'],
                $category,
                $price,
                isset($data['originalPrice']) ? (int)$data['originalPrice'] : null,
                $data['rating'] ?? 0,
                $data['reviews'] ?? 0,
                $data['badge'] ?? null,
                $data['desc'] ?? '',
                $imageData,
                $detailImageData,
                $stock, // stock 값 추가 (기본값 10)
                $status, // 검증된 status 값 사용
                $fragranceType,
                $emotionKeys
            ];

            try {
                $newId = db()->insert($sql, $params);
                error_log('[Products API] 상품 INSERT 성공 - id: ' . $newId . ', name: ' . $data['name']);
                
                $newProduct = db()->fetchOne("SELECT * FROM products WHERE id = ?", [$newId]);
                if ($newProduct) {
                    error_log('[Products API] 등록된 상품 확인 - id: ' . $newProduct['id'] . ', name: ' . $newProduct['name'] . ', status: ' . ($newProduct['status'] ?? 'not set'));
                    $newProduct = addVariantsToProduct($newProduct);
                } else {
                    error_log('[Products API] 경고: INSERT 후 상품 조회 실패 - id: ' . $newId);
                }
                
                http_response_code(201);
                echo json_encode($newProduct);
            } catch (Exception $e) {
                error_log('[Products API] 상품 INSERT 실패 - name: ' . $data['name'] . ', error: ' . $e->getMessage());
                error_log('[Products API] SQL: ' . $sql);
                error_log('[Products API] Params: ' . json_encode($params));
                throw $e;
            }
            break;

        case 'PUT':
            // 관리자 인증 필요
            if (!ensure_admin_api()) {
                exit;
            }

            // 상품 수정
            if (!$id) {
                http_response_code(400);
                echo json_encode(['error' => '상품 ID가 필요합니다.']);
                exit;
            }

            $data = json_decode(file_get_contents('php://input'), true);

            // 기존 상품 확인
            $existing = db()->fetchOne("SELECT * FROM products WHERE id = ?", [$id]);
            if (!$existing) {
                http_response_code(404);
                echo json_encode(['error' => '상품을 찾을 수 없습니다.']);
                exit;
            }

            // category/type 값 검증 및 정리
            $category = $data['category'] ?? $data['type'] ?? $existing['type'];
            // 유효한 카테고리 목록
            $validCategories = ['향수', '바디미스트', '헤어미스트', '디퓨저', '섬유유연제', '룸스프레이'];
            // category가 너무 길거나 유효하지 않으면 기본값 사용
            if (strlen($category) > 50 || !in_array($category, $validCategories)) {
                $category = $existing['type'] ?? '향수';
            }

            // stock 값 처리 (수정 시에는 기존 값 유지, 명시적으로 전달되면 업데이트)
            $stock = isset($data['stock']) ? (int)$data['stock'] : ($existing['stock'] ?? 10);
            if ($stock < 0) {
                $stock = $existing['stock'] ?? 10; // 음수면 기존 값 또는 기본값 사용
            }

            // 향기 타입 및 감정 키 처리
            $fragranceType = isset($data['fragranceType']) ? (!empty($data['fragranceType']) ? trim($data['fragranceType']) : null) : $existing['fragrance_type'];
            $emotionKeys = null;
            if (isset($data['emotionKeys'])) {
                if (is_array($data['emotionKeys']) && count($data['emotionKeys']) > 0) {
                    $emotionKeys = json_encode($data['emotionKeys'], JSON_UNESCAPED_UNICODE);
                } elseif (is_string($data['emotionKeys']) && !empty($data['emotionKeys'])) {
                    $emotionKeys = $data['emotionKeys'];
                } else {
                    $emotionKeys = null;
                }
            } else {
                $emotionKeys = $existing['emotion_keys'] ?? null;
            }

            // stock 값 처리 (수정 시에는 기존 값 유지, 명시적으로 전달되면 업데이트)
            $stock = isset($data['stock']) ? (int)$data['stock'] : ($existing['stock'] ?? 10);
            if ($stock < 0) {
                $stock = $existing['stock'] ?? 10; // 음수면 기존 값 또는 기본값 사용
            }
            
            $sql = "UPDATE products SET 
                    name = ?,
                    type = ?,
                    price = ?,
                    originalPrice = ?,
                    rating = ?,
                    reviews = ?,
                    badge = ?,
                    `desc` = ?,
                    image = ?,
                    detail_image = ?,
                    stock = ?,
                    status = ?,
                    fragrance_type = ?,
                    emotion_keys = ?
                    WHERE id = ?";
            // price는 variants의 기본 가격이 있으면 사용, 없으면 기존 값 유지 (호환성)
            $price = isset($data['price']) && $data['price'] > 0 ? (int)$data['price'] : ($existing['price'] ?? 0);

            // 이미지 데이터 처리: 빈 문자열이면 NULL로, 아니면 trim
            $imageData = $data['imageUrl'] ?? $data['image'] ?? null;
            if ($imageData !== null) {
                $imageData = trim($imageData);
                if ($imageData === '' || $imageData === 'null' || $imageData === 'NULL') {
                    $imageData = $existing['image'] ?? null;
                }
            } else {
                $imageData = $existing['image'] ?? null;
            }
            
            $detailImageData = $data['detailImageUrl'] ?? $data['detail_image'] ?? null;
            if ($detailImageData !== null) {
                $detailImageData = trim($detailImageData);
                if ($detailImageData === '' || $detailImageData === 'null' || $detailImageData === 'NULL') {
                    $detailImageData = $existing['detail_image'] ?? null;
                }
            } else {
                $detailImageData = $existing['detail_image'] ?? null;
            }

            $params = [
                trim($data['name'] ?? $existing['name']),
                $category,
                $price,
                isset($data['originalPrice']) ? (int)$data['originalPrice'] : $existing['originalPrice'],
                $data['rating'] ?? $existing['rating'],
                $data['reviews'] ?? $existing['reviews'],
                $data['badge'] ?? $existing['badge'],
                $data['desc'] ?? $existing['desc'],
                $imageData,
                $detailImageData,
                $stock, // stock 값 추가
                $data['status'] ?? $existing['status'] ?? '판매중',
                $fragranceType,
                $emotionKeys,
                $id
            ];

            try {
                db()->execute($sql, $params);
                $updated = db()->fetchOne("SELECT * FROM products WHERE id = ?", [$id]);
                $updated = addVariantsToProduct($updated);
                echo json_encode($updated);
            } catch (Exception $e) {
                error_log('Product update error: ' . $e->getMessage() . ' - SQL: ' . $sql . ' - Params: ' . json_encode($params));
                throw $e;
            }
            break;

        case 'DELETE':
            // 관리자 인증 필요
            if (!ensure_admin_api()) {
                exit;
            }

            // 상품 삭제
            if (!$id) {
                http_response_code(400);
                echo json_encode(['error' => '상품 ID가 필요합니다.']);
                exit;
            }

            $existing = db()->fetchOne("SELECT * FROM products WHERE id = ?", [$id]);
            if (!$existing) {
                http_response_code(404);
                echo json_encode(['error' => '상품을 찾을 수 없습니다.']);
                exit;
            }

            db()->execute("DELETE FROM products WHERE id = ?", [$id]);
            echo json_encode(['success' => true, 'message' => '상품이 삭제되었습니다.']);
            break;

        default:
            http_response_code(405);
            echo json_encode(['error' => '허용되지 않는 메소드입니다.']);
    }
} catch (Exception $e) {
    // 에러는 항상 로그에 기록
    error_log('Products API Error: ' . $e->getMessage());
    if (defined('APP_DEBUG') && APP_DEBUG) {
        error_log('Products API Stack Trace: ' . $e->getTraceAsString());
    }
    http_response_code(500);
    // 프로덕션에서는 상세 에러 메시지 숨김
    $errorMessage = '서버 오류가 발생했습니다.';
    if (defined('APP_DEBUG') && APP_DEBUG) {
        $errorMessage = '서버 오류: ' . $e->getMessage();
    }
    echo json_encode(['error' => $errorMessage], JSON_UNESCAPED_UNICODE);
}
