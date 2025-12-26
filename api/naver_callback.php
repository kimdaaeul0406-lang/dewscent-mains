<?php
/**
 * 네이버 소셜 로그인 콜백 처리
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
    $state = $_GET['state'] ?? '';
    if (empty($code)) {
        header('Location: ' . SITE_URL . '?error=naver_auth_failed');
        exit;
    }

    // 2. 액세스 토큰 발급
    $ch = curl_init();
    $tokenParams = http_build_query([
        'grant_type' => 'authorization_code',
        'client_id' => NAVER_CLIENT_ID,
        'client_secret' => NAVER_CLIENT_SECRET,
        'code' => $code,
        'state' => $state
    ]);

    curl_setopt_array($ch, [
        CURLOPT_URL => "https://nid.naver.com/oauth2.0/token?" . $tokenParams,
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
        CURLOPT_URL => "https://openapi.naver.com/v1/nid/me",
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $accessToken],
        CURLOPT_RETURNTRANSFER => true
    ]);

    $profileResponse = curl_exec($ch);
    if (curl_error($ch)) {
        throw new Exception('프로필 요청 실패: ' . curl_error($ch));
    }
    curl_close($ch);

    $profileResult = json_decode($profileResponse, true);
    if ($profileResult['resultcode'] !== '00' || !isset($profileResult['response']['id'])) {
        throw new Exception('프로필 응답 오류: ' . ($profileResult['resultcode'] ?? 'unknown'));
    }

    // 사용자 정보 추출
    $naverUser = $profileResult['response'];
    $naverId = $naverUser['id'];
    $nickname = $naverUser['nickname'] ?? $naverUser['name'] ?? '네이버사용자';
    $email = $naverUser['email'] ?? null;
    $profileImage = $naverUser['profile_image'] ?? null;

    // 4. 기존 회원 확인
    $user = db()->fetchOne(
        "SELECT id, name, email, is_admin, naver_id, profile_image FROM users WHERE naver_id = ? LIMIT 1",
        [$naverId]
    );

    if ($user) {
        // 기존 회원 - 프로필 이미지 업데이트
        if ($profileImage && $profileImage !== $user['profile_image']) {
            db()->execute("UPDATE users SET profile_image = ? WHERE id = ?", [$profileImage, $user['id']]);
        }
    } else {
        // 신규 회원 처리
        if ($email) {
            $existingUser = db()->fetchOne("SELECT * FROM users WHERE email = ? LIMIT 1", [$email]);
            if ($existingUser) {
                db()->execute("UPDATE users SET naver_id = ?, profile_image = ? WHERE id = ?", [$naverId, $profileImage, $existingUser['id']]);
                $user = $existingUser;
                $user['naver_id'] = $naverId;
            } else {
                $newUserId = db()->insert(
                    "INSERT INTO users (name, username, email, password, role, naver_id, profile_image, created_at) VALUES (?, ?, ?, '', 'user', ?, ?, NOW())",
                    [$nickname, $nickname, $email, $naverId, $profileImage]
                );
                $user = ['id' => (int)$newUserId, 'name' => $nickname, 'email' => $email, 'is_admin' => 0];
            }
        } else {
            $userEmail = 'naver_' . $naverId . '@dewscent.local';
            $newUserId = db()->insert(
                "INSERT INTO users (name, username, email, password, role, naver_id, profile_image, created_at) VALUES (?, ?, ?, '', 'user', ?, ?, NOW())",
                [$nickname, $nickname, $userEmail, $naverId, $profileImage]
            );
            $user = ['id' => (int)$newUserId, 'name' => $nickname, 'email' => $userEmail, 'is_admin' => 0];
        }
    }

    // 5. 세션 설정
    regenerate_session();
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['name'] ?? $nickname;
    $_SESSION['email'] = $user['email'] ?? '';
    $_SESSION['role'] = !empty($user['is_admin']) ? 'admin' : 'user';
    $_SESSION['profile_image'] = $profileImage;
    $_SESSION['login_type'] = 'naver';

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
    die('<h2>네이버 로그인 오류</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="' . SITE_URL . '">메인으로 돌아가기</a></p>');
} catch (Error $e) {
    die('<h2>네이버 로그인 시스템 오류</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p>File: ' . $e->getFile() . ' Line: ' . $e->getLine() . '</p>');
}
