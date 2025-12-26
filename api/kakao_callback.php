<?php
/**
 * 카카오 소셜 로그인 콜백 처리
 */

// 디버깅용 에러 표시
ini_set('display_errors', 1);
error_reporting(E_ALL);

try {
    require_once __DIR__ . '/../includes/config.php';
    require_once __DIR__ . '/../includes/db.php';
    require_once __DIR__ . '/../includes/db_setup.php';
    ensure_tables_exist();

    // 1. 인가 코드 받기
    $code = $_GET['code'] ?? '';
    if (empty($code)) {
        header('Location: ' . SITE_URL . '?error=kakao_auth_failed');
        exit;
    }

    // 2. 액세스 토큰 발급
    $ch = curl_init();
    $tokenData = [
        'grant_type' => 'authorization_code',
        'client_id' => KAKAO_CLIENT_ID,
        'redirect_uri' => KAKAO_REDIRECT_URI,
        'code' => $code
    ];

    curl_setopt_array($ch, [
        CURLOPT_URL => "https://kauth.kakao.com/oauth/token",
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($tokenData),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded;charset=utf-8'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30
    ]);

    $tokenResponse = curl_exec($ch);
    if (curl_error($ch)) {
        throw new Exception('토큰 요청 실패: ' . curl_error($ch));
    }

    $tokenResult = json_decode($tokenResponse, true);
    if (!isset($tokenResult['access_token'])) {
        throw new Exception('토큰 응답 오류: ' . ($tokenResult['error'] ?? 'unknown'));
    }

    $accessToken = $tokenResult['access_token'];

    // 3. 사용자 정보 조회
    curl_setopt_array($ch, [
        CURLOPT_URL => "https://kapi.kakao.com/v2/user/me",
        CURLOPT_POST => false,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $accessToken],
        CURLOPT_RETURNTRANSFER => true
    ]);

    $profileResponse = curl_exec($ch);
    if (curl_error($ch)) {
        throw new Exception('프로필 요청 실패: ' . curl_error($ch));
    }
    curl_close($ch);

    $profileResult = json_decode($profileResponse, true);
    if (!isset($profileResult['id'])) {
        throw new Exception('프로필 응답 오류');
    }

    // 사용자 정보 추출
    $kakaoId = (string) $profileResult['id'];
    $nickname = $profileResult['properties']['nickname'] ?? '카카오사용자';
    $profileImage = $profileResult['properties']['profile_image'] ?? null;
    $kakaoEmail = $profileResult['kakao_account']['email'] ?? null;

    // 4. 기존 회원 확인
    $user = db()->fetchOne(
        "SELECT id, name, email, is_admin, kakao_id, profile_image FROM users WHERE kakao_id = ? LIMIT 1",
        [$kakaoId]
    );

    if ($user) {
        // 기존 회원 - 프로필 이미지 업데이트
        if ($profileImage && $profileImage !== $user['profile_image']) {
            db()->execute("UPDATE users SET profile_image = ? WHERE id = ?", [$profileImage, $user['id']]);
        }
    } else {
        // 신규 회원 처리
        if ($kakaoEmail) {
            $existingUser = db()->fetchOne("SELECT * FROM users WHERE email = ? LIMIT 1", [$kakaoEmail]);
            if ($existingUser) {
                db()->execute("UPDATE users SET kakao_id = ?, profile_image = ? WHERE id = ?", [$kakaoId, $profileImage, $existingUser['id']]);
                $user = $existingUser;
                $user['kakao_id'] = $kakaoId;
            } else {
                $newUserId = db()->insert(
                    "INSERT INTO users (name, username, email, password, role, kakao_id, profile_image, created_at) VALUES (?, ?, ?, '', 'user', ?, ?, NOW())",
                    [$nickname, $nickname, $kakaoEmail, $kakaoId, $profileImage]
                );
                $user = ['id' => (int)$newUserId, 'name' => $nickname, 'email' => $kakaoEmail, 'is_admin' => 0];
            }
        } else {
            $email = 'kakao_' . $kakaoId . '@dewscent.local';
            $newUserId = db()->insert(
                "INSERT INTO users (name, username, email, password, role, kakao_id, profile_image, created_at) VALUES (?, ?, ?, '', 'user', ?, ?, NOW())",
                [$nickname, $nickname, $email, $kakaoId, $profileImage]
            );
            $user = ['id' => (int)$newUserId, 'name' => $nickname, 'email' => $email, 'is_admin' => 0];
        }
    }

    // 5. 세션 설정
    regenerate_session();
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['name'] ?? $nickname;
    $_SESSION['email'] = $user['email'] ?? '';
    $_SESSION['role'] = !empty($user['is_admin']) ? 'admin' : 'user';
    $_SESSION['profile_image'] = $profileImage;
    $_SESSION['login_type'] = 'kakao';

    if (!empty($user['is_admin'])) {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_email'] = $user['email'] ?? '';
        $_SESSION['admin_name'] = $user['name'] ?? $nickname;
        $_SESSION['admin_id'] = (int) $user['id'];
    }

    // 6. 메인 페이지로 리다이렉트
    header('Location: ' . SITE_URL . '?login=success');
    exit;

} catch (Exception $e) {
    // 오류 발생 시 화면에 표시
    die('<h2>카카오 로그인 오류</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="' . SITE_URL . '">메인으로 돌아가기</a></p>');
} catch (Error $e) {
    // PHP 에러도 캐치
    die('<h2>카카오 로그인 시스템 오류</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p>File: ' . $e->getFile() . ' Line: ' . $e->getLine() . '</p>');
}
