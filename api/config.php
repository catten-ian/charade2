<?php
// 数据库配置
define('DB_HOST', 'localhost');
define('DB_NAME', 'charade2');
define('DB_USER', 'charade');
define('DB_PASS', 'Charade@2026!');

// 创建数据库连接
function getDB() {
    try {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => '数据库连接失败']);
        exit;
    }
}

// 生成唯一房间码
function generateRoomCode($pdo) {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $maxAttempts = 100;
    
    for ($i = 0; $i < $maxAttempts; $i++) {
        $code = '';
        for ($j = 0; $j < 6; $j++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        
        // 检查是否已存在
        $stmt = $pdo->prepare("SELECT id FROM rooms WHERE room_code = ? AND status = 'active'");
        $stmt->execute([$code]);
        if (!$stmt->fetch()) {
            return $code;
        }
    }
    
    return false;
}

// 生成唯一用户ID
function generateUserId() {
    return 'u_' . bin2hex(random_bytes(8));
}

// JSON 响应
function jsonResponse($data) {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// 启动会话
session_start();
