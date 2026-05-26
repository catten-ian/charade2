<?php
require_once 'config.php';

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
        jsonResponse(['success' => false, 'error' => '只有房主可以开始游戏']);
    }

    if ($room['status'] !== 'waiting') {
        jsonResponse(['success' => false, 'error' => '游戏已开始']);
    }

    // 检查玩家数量
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM players WHERE room_id = ?");
    $stmt->execute([$roomId]);
    $playerCount = $stmt->fetch()['cnt'];

    if ($playerCount < 2) {
        jsonResponse(['success' => false, 'error' => '至少需要2名玩家']);
    }

    // 随机选择第一个描述者
    $stmt = $pdo->prepare("SELECT id, is_ai FROM players WHERE room_id = ? ORDER BY RAND() LIMIT 1");
    $stmt->execute([$roomId]);
    $describer = $stmt->fetch();

    // 随机选择一个词语
    $stmt = $pdo->prepare("SELECT word FROM words ORDER BY RAND() LIMIT 1");
    $stmt->execute();
    $word = $stmt->fetch()['word'];

    // 开始游戏
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        UPDATE rooms 
        SET status = 'playing', 
            current_round = 1, 
            describer_id = ?, 
            current_word = ?,
            updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$describer['id'], $word, $roomId]);

    // 发送系统消息
    $stmt = $pdo->prepare("
        INSERT INTO chat_messages (room_id, player_id, message, type)
        VALUES (?, '', '游戏开始！第1轮', 'system')
    ");
    $stmt->execute([$roomId]);

    $pdo->commit();

    // 如果第一个描述者是 AI，立即触发 AI 行动
    $needAIAction = isset($describer['is_ai']) && $describer['is_ai'];

    jsonResponse([
        'success' => true, 
        'word' => $word, 
        'describer_id' => $describer['id'],
        'need_ai_action' => $needAIAction
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => '开始失败']);
}