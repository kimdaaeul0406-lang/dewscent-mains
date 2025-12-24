<?php
/**
 * 관리자 계정 레벨 업그레이드 스크립트
 * 특정 계정을 슈퍼 관리자(레벨 3)로 업그레이드합니다.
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

$message = '';
$error = '';

// POST 요청 처리
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $action = $_POST['action'] ?? '';
    
    if ($action === 'upgrade') {
        if (!$email) {
            $error = '이메일을 입력해주세요.';
        } else {
            try {
                // 계정 확인
                $user = db()->fetchOne(
                    "SELECT id, name, email, is_admin FROM users WHERE email = ? OR name = ?",
                    [$email, $email]
                );
                
                if (!$user) {
                    $error = '해당 계정을 찾을 수 없습니다.';
                } else {
                    // 레벨 3으로 업그레이드
                    db()->execute(
                        "UPDATE users SET is_admin = 3 WHERE id = ?",
                        [$user['id']]
                    );
                    
                    $message = "✅ 성공: '{$user['email']}' 계정이 슈퍼 관리자(레벨 3)로 업그레이드되었습니다!";
                }
            } catch (Exception $e) {
                $error = '오류: ' . $e->getMessage();
            }
        }
    }
}

// 현재 관리자 목록 조회
try {
    $admins = db()->fetchAll(
        "SELECT id, name, email, is_admin, created_at 
         FROM users 
         WHERE is_admin >= 1
         ORDER BY is_admin DESC, created_at ASC"
    );
} catch (Exception $e) {
    $error = '관리자 목록 조회 오류: ' . $e->getMessage();
    $admins = [];
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>관리자 계정 업그레이드</title>
    <style>
        body {
            font-family: 'Noto Sans KR', sans-serif;
            max-width: 900px;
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
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }
        input[type="text"], input[type="email"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
            box-sizing: border-box;
        }
        .btn {
            padding: 12px 24px;
            background: #6b7a5f;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
        }
        .btn:hover {
            background: #5a6750;
        }
        .btn-danger {
            background: #f44336;
        }
        .btn-danger:hover {
            background: #d32f2f;
        }
        .message {
            background: #e8f5e9;
            border-left: 4px solid #4caf50;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
            color: #2e7d32;
        }
        .error {
            background: #ffebee;
            border-left: 4px solid #f44336;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
            color: #c62828;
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
        .info-box {
            background: #fff3e0;
            border-left: 4px solid #ff9800;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔐 관리자 계정 업그레이드</h1>
        
        <?php if ($message): ?>
            <div class="message"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <div class="info-box">
            <strong>📌 사용 방법:</strong><br>
            1. 아래에서 현재 관리자 목록을 확인하세요.<br>
            2. 업그레이드할 계정의 이메일 또는 이름을 입력하세요.<br>
            3. "슈퍼 관리자로 업그레이드" 버튼을 클릭하세요.
        </div>
        
        <h2>계정 업그레이드</h2>
        <form method="POST">
            <input type="hidden" name="action" value="upgrade">
            <div class="form-group">
                <label for="email">이메일 또는 이름:</label>
                <input type="text" id="email" name="email" placeholder="admin 또는 admin@example.com" required>
                <small style="color: #757575; display: block; margin-top: 5px;">
                    이메일 또는 이름으로 검색 가능합니다.
                </small>
            </div>
            <button type="submit" class="btn btn-danger">슈퍼 관리자로 업그레이드 (레벨 3)</button>
        </form>
        
        <h2>현재 관리자 목록</h2>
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
                ?>
            </tbody>
        </table>
        
        <div style="margin-top: 30px;">
            <a href="admin/login.php" class="btn" style="text-decoration: none; display: inline-block;">관리자 로그인 페이지로 이동</a>
        </div>
    </div>
</body>
</html>

