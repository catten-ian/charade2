<?php
require_once 'config.php';

// 只接受 POST 请求
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => '无效请求方法']);
}

$pdo = getDB();

// 生成房间码
$roomCode = generateRoomCode($pdo);
if (!$roomCode) {
    jsonResponse(['success' => false, 'error' => '无法生成房间码，请重试']);
}

// 生成房间ID和用户ID
$roomId = 'r_' . bin2hex(random_bytes(8));
$userId = generateUserId();

try {
    $pdo->beginTransaction();
    
    // 创建房间
    $stmt = $pdo->prepare("
        INSERT INTO rooms (id, room_code, host_id, status, created_at, updated_at)
        VALUES (?, ?, ?, 'waiting', NOW(), NOW())
    ");
    $stmt->execute([$roomId, $roomCode, $userId]);
    
    // 添加房主为玩家
    $stmt = $pdo->prepare("
        INSERT INTO players (id, room_id, nickname, is_host, score, status, joined_at)
        VALUES (?, ?, '房主', 1, 0, 'online', NOW())
    ");
    $stmt->execute([$userId, $roomId]);
    
    $pdo->commit();
    
    // 保存到会话
    $_SESSION['user_id'] = $userId;
    $_SESSION['room_id'] = $roomId;
    $_SESSION['is_host'] = true;
    
    jsonResponse([
        'success' => true,
        'room_id' => $roomId,
        'room_code' => $roomCode,
        'user_id' => $userId
    ]);
    
} catch (PDOException $e) {
    $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => '创建房间失败：' . $e->getMessage()]);
}
