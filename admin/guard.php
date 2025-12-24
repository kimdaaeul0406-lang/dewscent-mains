<?php
if (session_status() === PHP_SESSION_NONE) {
	session_start();
}

function ensure_admin(): void
{
	// 세션이 시작되지 않았다면 시작
	if (session_status() === PHP_SESSION_NONE) {
		session_start();
	}
	
	// 세션 값만으로 관리자 여부 판단 (DB 재조회 안 함)
	// DB의 is_admin 값을 그대로 세션에 저장하므로, 세션의 is_admin로 판단
	// 레벨 1 이상 (조회 전용 이상)이면 관리자로 인정
	$adminLevel = isset($_SESSION['is_admin']) ? (int)$_SESSION['is_admin'] : 0;
	$isAdmin = $adminLevel >= 1;
	
	// 디버깅 로그 (디버그 모드에서만)
	if (defined('APP_DEBUG') && APP_DEBUG) {
		error_log('[ensure_admin] ========== 권한 체크 시작 ==========');
		error_log('[ensure_admin] Session Status: ' . (session_status() === PHP_SESSION_ACTIVE ? 'ACTIVE' : 'INACTIVE'));
		error_log('[ensure_admin] Session ID: ' . session_id());
		error_log('[ensure_admin] user_id: ' . ($_SESSION['user_id'] ?? 'not set'));
		error_log('[ensure_admin] role: ' . ($_SESSION['role'] ?? 'not set'));
		error_log('[ensure_admin] is_admin (레벨): ' . ($adminLevel ?? 'not set'));
		error_log('[ensure_admin] isAdmin 계산 결과: ' . ($isAdmin ? 'true' : 'false'));
	}
	
	if (!$isAdmin) {
		if (defined('APP_DEBUG') && APP_DEBUG) {
			error_log('[ensure_admin] Access denied - redirecting to admin/login.php');
		}
		
		// 현재 요청한 URL을 return URL로 사용 (다시 돌아올 곳)
		$currentUrl = $_SERVER['REQUEST_URI'] ?? '/admin/dashboard.php';
		$returnUrl = urlencode($currentUrl);
		
		// admin/login.php로 리다이렉트 (return URL 포함)
		// SITE_URL이 정의되어 있으면 절대 경로, 없으면 상대 경로 사용
		if (defined('SITE_URL')) {
			$loginUrl = rtrim(SITE_URL, '/') . '/admin/login.php';
		} else {
			$loginUrl = dirname($_SERVER['SCRIPT_NAME']) . '/login.php';
		}
		
		// return URL이 있으면 추가
		$redirectUrl = $loginUrl . '?next=' . $returnUrl;
		
		if (defined('APP_DEBUG') && APP_DEBUG) {
			error_log('[ensure_admin] Redirect URL: ' . $redirectUrl);
			error_log('[ensure_admin] Return URL: ' . $currentUrl);
		}
		header('Location: ' . $redirectUrl);
		exit;
	}
	
	// 관리자 확인 완료 - 로그 기록 (디버그 모드에서만)
	if (defined('APP_DEBUG') && APP_DEBUG) {
		error_log('[ensure_admin] 관리자 권한 확인 완료 (레벨: ' . $adminLevel . ')');
	}
}

// 레벨별 권한 체크 함수
function ensure_admin_level(int $minLevel): void
{
	// 세션이 시작되지 않았다면 시작
	if (session_status() === PHP_SESSION_NONE) {
		session_start();
	}
	
	// 먼저 관리자인지 확인
	ensure_admin();
	
	// 현재 관리자 레벨 확인
	$adminLevel = isset($_SESSION['is_admin']) ? (int)$_SESSION['is_admin'] : 0;
	
	if ($adminLevel < $minLevel) {
		if (defined('APP_DEBUG') && APP_DEBUG) {
			error_log('[ensure_admin_level] 권한 부족 - 현재 레벨: ' . $adminLevel . ', 필요 레벨: ' . $minLevel);
		}
		
		http_response_code(403);
		die('권한이 없습니다. 레벨 ' . $minLevel . ' 이상의 관리자만 접근할 수 있습니다.');
	}
}

// 레벨별 권한 체크 함수 (API용, JSON 응답)
function ensure_admin_level_api(int $minLevel): bool
{
	// 세션이 시작되지 않았다면 시작
	if (session_status() === PHP_SESSION_NONE) {
		session_start();
	}
	
	// 먼저 관리자인지 확인
	if (!ensure_admin_api()) {
		return false;
	}
	
	// 현재 관리자 레벨 확인
	$adminLevel = isset($_SESSION['is_admin']) ? (int)$_SESSION['is_admin'] : 0;
	
	if ($adminLevel < $minLevel) {
		http_response_code(403);
		echo json_encode([
			'ok' => false, 
			'message' => '권한이 없습니다. 레벨 ' . $minLevel . ' 이상의 관리자만 접근할 수 있습니다.'
		], JSON_UNESCAPED_UNICODE);
		return false;
	}
	
	return true;
}

// 현재 관리자 레벨 반환
function get_admin_level(): int
{
	if (session_status() === PHP_SESSION_NONE) {
		session_start();
	}
	return isset($_SESSION['is_admin']) ? (int)$_SESSION['is_admin'] : 0;
}

// 관리자 레벨 이름 반환
function get_admin_level_name(int $level): string
{
	switch ($level) {
		case 0:
			return '일반 사용자';
		case 1:
			return '조회 전용';
		case 2:
			return '일반 관리자';
		case 3:
			return '슈퍼 관리자';
		default:
			return '알 수 없음';
	}
}

// API용 관리자 인증 체크 (JSON 응답)
function ensure_admin_api(): bool
{
	// 세션 값만으로 관리자 여부 판단 (DB 재조회 안 함)
	// 레벨 1 이상이면 관리자로 인정
	$adminLevel = isset($_SESSION['is_admin']) ? (int)$_SESSION['is_admin'] : 0;
	$isAdmin = $adminLevel >= 1;
	
	if (!$isAdmin) {
		http_response_code(401);
		echo json_encode(['ok' => false, 'message' => '관리자 로그인이 필요합니다.'], JSON_UNESCAPED_UNICODE);
		return false;
	}
	
	return true;
}

// 관리자 로그인 여부 확인 (리다이렉트 없이)
function is_admin(): bool
{
	// 세션 값만으로 관리자 여부 판단
	// 레벨 1 이상이면 관리자로 인정
	$adminLevel = isset($_SESSION['is_admin']) ? (int)$_SESSION['is_admin'] : 0;
	return $adminLevel >= 1;
}


