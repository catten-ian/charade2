<?php
require_once 'config.php';

// 只接受 POST 请求
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => '无效请求方法']);
}

// 获取请求数据
$input = json_decode(file_get_contents('php://input'), true);
$roomCode = strtoupper(trim($input['room_code'] ?? ''));

if (strlen($roomCode) !== 6) {
    jsonResponse(['success' => false, 'error' => '房间码格式错误']);
}

$pdo = getDB();

try {
    // 查找房间
    $stmt = $pdo->prepare("
        SELECT id, room_code, status, host_id 
        FROM rooms 
        WHERE room_code = ? AND status IN ('waiting', 'playing')
    ");
    $stmt->execute([$roomCode]);
    $room = $stmt->fetch();
    
    if (!$room) {
        jsonResponse(['success' => false, 'error' => '房间不存在或已结束']);
    }
    
    // 检查房间人数
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM players WHERE room_id = ?");
    $stmt->execute([$room['id']]);
    $playerCount = $stmt->fetch()['cnt'];
    
    if ($playerCount >= 8) {
        jsonResponse(['success' => false, 'error' => '房间已满']);
    }
    
    // 生成用户ID
    $userId = generateUserId();
    $nickname = '玩家' . ($playerCount + 1);
    
    // 添加玩家
    $stmt = $pdo->prepare("
        INSERT INTO players (id, room_id, nickname, is_host, score, status, joined_at)
        VALUES (?, ?, ?, 0, 0, 'online', NOW())
    ");
    $stmt->execute([$userId, $room['id'], $nickname]);
    
    // 更新房间时间
    $stmt = $pdo->prepare("UPDATE rooms SET updated_at = NOW() WHERE id = ?");
    $stmt->execute([$room['id']]);
    
    // 保存到会话
    $_SESSION['user_id'] = $userId;
    $_SESSION['room_id'] = $room['id'];
    $_SESSION['is_host'] = false;
    
    jsonResponse([
        'success' => true,
        'room_id' => $room['id'],
        'room_code' => $roomCode,
        'user_id' => $userId,
        'nickname' => $nickname
    ]);
    
} catch (PDOException $e) {
    jsonResponse(['success' => false, 'error' => '加入房间失败：' . $e->getMessage()]);
}
