<?php
// 소셜 로그인 테스트 파일
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "1. PHP 시작 OK<br>";

// config 로드 테스트
try {
    require_once __DIR__ . '/../includes/config.php';
    echo "2. config.php 로드 OK<br>";
    echo "   - SITE_URL: " . SITE_URL . "<br>";
    echo "   - KAKAO_CLIENT_ID: " . (KAKAO_CLIENT_ID === 'NOT_SET' ? '미설정' : '설정됨') . "<br>";
    echo "   - NAVER_CLIENT_ID: " . (NAVER_CLIENT_ID === 'NOT_SET' ? '미설정' : '설정됨') . "<br>";
} catch (Exception $e) {
    die("config.php 오류: " . $e->getMessage());
}

// DB 로드 테스트
try {
    require_once __DIR__ . '/../includes/db.php';
    echo "3. db.php 로드 OK<br>";
} catch (Exception $e) {
    die("db.php 오류: " . $e->getMessage());
}

// DB 연결 테스트
try {
    $conn = db()->getConnection();
    echo "4. DB 연결 OK<br>";
} catch (Exception $e) {
    die("DB 연결 오류: " . $e->getMessage());
}

// db_setup 로드 테스트
try {
    require_once __DIR__ . '/../includes/db_setup.php';
    echo "5. db_setup.php 로드 OK<br>";
} catch (Exception $e) {
    die("db_setup.php 오류: " . $e->getMessage());
}

// ensure_tables_exist 테스트
try {
    ensure_tables_exist();
    echo "6. ensure_tables_exist() OK<br>";
} catch (Exception $e) {
    die("ensure_tables_exist 오류: " . $e->getMessage());
}

// curl 테스트
if (function_exists('curl_init')) {
    echo "7. curl 사용 가능 OK<br>";
} else {
    echo "7. curl 사용 불가!<br>";
}

echo "<br><strong>모든 테스트 통과!</strong>";
