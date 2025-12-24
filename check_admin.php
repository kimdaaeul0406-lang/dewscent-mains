<?php
/**
 * 관리자 계정 확인 스크립트
 * 브라우저에서 접근하여 현재 관리자 계정 목록을 확인할 수 있습니다.
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/db_setup.php';

// 테이블 자동 생성
try {
    ensure_tables_exist();
} catch (Exception $e) {
    die('DB 오류: ' . $e->getMessage());
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>관리자 계정 확인</title>
    <style>
        body {
            font-family: 'Noto Sans KR', sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h1 {
            color: #6b7a5f;
            margin-bottom: 30px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }
        th {
            background: #f9f9f9;
            font-weight: 600;
            color: #333;
        }
        .level-3 {
            background: #fff3e0;
            font-weight: 600;
            color: #e65100;
        }
        .level-2 {
            background: #e8f5e9;
            color: #2e7d32;
        }
        .level-1 {
            background: #e3f2fd;
            color: #1565c0;
        }
        .level-0 {
            color: #757575;
        }
        .info-box {
            background: #fff3e0;
            border-left: 4px solid #ff9800;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
        }
        .warning-box {
            background: #ffebee;
            border-left: 4px solid #f44336;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
        }
        .sql-box {
            background: #f5f5f5;
            padding: 15px;
            border-radius: 4px;
            font-family: monospace;
            font-size: 14px;
            margin: 10px 0;
            overflow-x: auto;
        }
        .btn {
            display: inline-block;
            padding: 10px 20px;
            background: #6b7a5f;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            margin-top: 20px;
        }
        .btn:hover {
            background: #5a6750;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔐 관리자 계정 확인</h1>
        
        <?php
        try {
            $admins = db()->fetchAll(
                "SELECT id, name, email, is_admin, created_at 
                 FROM users 
                 WHERE is_admin >= 1
                 ORDER BY is_admin DESC, created_at ASC"
            );
            
            $superAdmins = array_filter($admins, function($a) {
                return (int)$a['is_admin'] >= 3;
            });
            
            if (empty($superAdmins)) {
                echo '<div class="warning-box">';
                echo '<strong>⚠️ 경고:</strong> 현재 슈퍼 관리자(레벨 3)가 없습니다!<br>';
                echo '아래 중 하나의 방법으로 슈퍼 관리자를 생성하거나 업그레이드해야 합니다.';
                echo '</div>';
            } else {
                echo '<div class="info-box">';
                echo '<strong>✅ 슈퍼 관리자 확인:</strong> ' . count($superAdmins) . '명의 슈퍼 관리자가 있습니다.';
                echo '</div>';
            }
        } catch (Exception $e) {
            echo '<div class="warning-box">오류: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
        ?>
        
        <h2>관리자 목록</h2>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>이름</th>
                    <th>이메일</th>
                    <th>레벨</th>
                    <th>가입일</th>
                </tr>
            </thead>
            <tbody>
                <?php
                try {
                    $admins = db()->fetchAll(
                        "SELECT id, name, email, is_admin, created_at 
                         FROM users 
                         WHERE is_admin >= 1
                         ORDER BY is_admin DESC, created_at ASC"
                    );
                    
                    if (empty($admins)) {
                        echo '<tr><td colspan="5" style="text-align:center;color:#757575;">등록된 관리자가 없습니다.</td></tr>';
                    } else {
                        foreach ($admins as $admin) {
                            $level = (int)$admin['is_admin'];
                            $levelName = '';
                            $levelClass = '';
                            
                            if ($level >= 3) {
                                $levelName = '슈퍼 관리자 (레벨 3)';
                                $levelClass = 'level-3';
                            } elseif ($level >= 2) {
                                $levelName = '일반 관리자 (레벨 2)';
                                $levelClass = 'level-2';
                            } elseif ($level >= 1) {
                                $levelName = '조회 전용 (레벨 1)';
                                $levelClass = 'level-1';
                            }
                            
                            echo '<tr>';
                            echo '<td>' . htmlspecialchars($admin['id']) . '</td>';
                            echo '<td>' . htmlspecialchars($admin['name'] ?? '-') . '</td>';
                            echo '<td>' . htmlspecialchars($admin['email']) . '</td>';
                            echo '<td class="' . $levelClass . '">' . $levelName . '</td>';
                            echo '<td>' . htmlspecialchars(substr($admin['created_at'], 0, 10)) . '</td>';
                            echo '</tr>';
                        }
                    }
                } catch (Exception $e) {
                    echo '<tr><td colspan="5" style="color:#f44336;">오류: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                }
                ?>
            </tbody>
        </table>
        
        <h2>기본 슈퍼 관리자 계정</h2>
        <div class="info-box">
            <strong>기본 계정 정보:</strong><br>
            이메일: <code>admin@dewscent.com</code><br>
            비밀번호: <code>admin123</code><br>
            레벨: <strong>3 (슈퍼 관리자)</strong>
        </div>
        
        <div class="warning-box">
            <strong>⚠️ 만약 기본 계정으로 로그인할 수 없다면:</strong><br><br>
            
            <strong>방법 1: DB에서 직접 확인/변경</strong><br>
            다음 SQL을 실행하세요:
            <div class="sql-box">
-- 현재 관리자 확인<br>
SELECT id, name, email, is_admin FROM users WHERE is_admin >= 1;<br><br>
-- 특정 계정을 슈퍼 관리자로 변경 (이메일을 실제 이메일로 변경)<br>
UPDATE users SET is_admin = 3 WHERE email = 'your_email@example.com';<br><br>
-- 기본 계정이 없다면 생성 (비밀번호 해시는 직접 생성 필요)<br>
-- INSERT INTO users (email, password, name, is_admin, created_at)<br>
-- VALUES ('admin@dewscent.com', '$2y$10$...', '관리자', 3, NOW());
            </div>
            
            <strong>방법 2: PHPMyAdmin 사용</strong><br>
            1. PHPMyAdmin 접속<br>
            2. users 테이블 선택<br>
            3. 자신의 계정의 is_admin 값을 3으로 변경
        </div>
        
        <a href="admin/login.php" class="btn">관리자 로그인 페이지로 이동</a>
    </div>
</body>
</html>

