<?php
require_once 'config.php';

// 添加 AI 玩家
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => '无效请求']);
}

$input = json_decode(file_get_contents('php://input'), true);
$roomId = $input['room_id'] ?? '';
$userId = $input['user_id'] ?? '';

if (!$roomId || !$userId) {
    jsonResponse(['success' => false, 'error' => '参数缺失']);
}

$pdo = getDB();

try {
    // 检查是否是房主
    $stmt = $pdo->prepare("SELECT host_id, status FROM rooms WHERE id = ?");
    $stmt->execute([$roomId]);
    $room = $stmt->fetch();

    if (!$room) {
        jsonResponse(['success' => false, 'error' => '房间不存在']);
    }

    if ($room['host_id'] !== $userId) {
        jsonResponse(['success' => false, 'error' => '只有房主可以添加 AI 玩家']);
    }

    if ($room['status'] !== 'waiting') {
        jsonResponse(['success' => false, 'error' => '游戏已开始，无法添加 AI']);
    }

    // 检查房间人数
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM players WHERE room_id = ?");
    $stmt->execute([$roomId]);
    $playerCount = $stmt->fetch()['cnt'];

    if ($playerCount >= 8) {
        jsonResponse(['success' => false, 'error' => '房间已满']);
    }

    // 生成 AI 玩家 ID 和昵称
    $aiId = 'ai_' . bin2hex(random_bytes(8));
    $aiNames = ['小爱', '小冰', '小智', '小慧', '小聪', '小明', '小华', '小龙'];
    $aiNickname = $aiNames[array_rand($aiNames)] . '(AI)';

    // 添加 AI 玩家
    $stmt = $pdo->prepare("
        INSERT INTO players (id, room_id, nickname, is_host, is_ai, score, status, joined_at)
        VALUES (?, ?, ?, 0, 1, 0, 'online', NOW())
    ");
    $stmt->execute([$aiId, $roomId, $aiNickname]);

    // 发送系统消息
    $stmt = $pdo->prepare("
        INSERT INTO chat_messages (room_id, player_id, message, type)
        VALUES (?, '', '🤖 {$aiNickname} 加入了游戏', 'system')
    ");
    $stmt->execute([$roomId]);

    jsonResponse([
        'success' => true,
        'ai_id' => $aiId,
        'ai_nickname' => $aiNickname
    ]);

} catch (PDOException $e) {
    jsonResponse(['success' => false, 'error' => '添加 AI 失败']);
}
