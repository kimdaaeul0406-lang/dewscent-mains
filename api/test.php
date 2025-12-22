<?php
// 간단한 테스트 파일
header('Content-Type: application/json; charset=utf-8');

// PHP 버전 확인
$phpVersion = phpversion();

// 파일 존재 확인
$configExists = file_exists(__DIR__ . '/../includes/config.php');
$dbExists = file_exists(__DIR__ . '/../includes/db.php');
$dbSetupExists = file_exists(__DIR__ . '/../includes/db_setup.php');
$envExists = file_exists(__DIR__ . '/../.env');

$result = [
    'status' => 'ok',
    'phpVersion' => $phpVersion,
    'files' => [
        'config.php' => $configExists ? 'exists' : 'NOT FOUND',
        'db.php' => $dbExists ? 'exists' : 'NOT FOUND',
        'db_setup.php' => $dbSetupExists ? 'exists' : 'NOT FOUND',
        '.env' => $envExists ? 'exists' : 'NOT FOUND'
    ],
    'currentDir' => __DIR__,
    'parentDir' => dirname(__DIR__)
];

// includes/config.php 로드 테스트
if ($configExists) {
    try {
        require_once __DIR__ . '/../includes/config.php';
        $result['configLoaded'] = 'success';
        $result['siteUrl'] = defined('SITE_URL') ? SITE_URL : 'NOT DEFINED';
    } catch (Exception $e) {
        $result['configLoaded'] = 'error: ' . $e->getMessage();
    }
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
