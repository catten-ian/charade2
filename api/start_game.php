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
    $stmt = $pdo->prepare("SELECT id, nickname, is_ai FROM players WHERE room_id = ?");
    $stmt->execute([$roomId]);
    $players = $stmt->fetchAll();
    $playerCount = count($players);

    if ($playerCount < 2) {
        jsonResponse(['success' => false, 'error' => '至少需要2名玩家']);
    }

    // 随机排列玩家顺序
    shuffle($players);
    $playerOrder = array_column($players, 'id');
    $playerOrderJson = json_encode($playerOrder);
    
    // 第一个描述者
    $describer = $players[0];

    // 获取词语选择数量
    $stmt = $pdo->prepare("SELECT word_choices FROM rooms WHERE id = ?");
    $stmt->execute([$roomId]);
    $roomSettings = $stmt->fetch();
    $wordChoices = $roomSettings['word_choices'] ?? 1;

    // 根据设置生成多个词语选项
    $stmt = $pdo->prepare("SELECT word FROM words ORDER BY RAND() LIMIT ?");
    $stmt->execute([$wordChoices]);
    $words = $stmt->fetchAll();
    $wordOptions = array_column($words, 'word');
    $wordOptionsJson = json_encode($wordOptions);
    
    // 如果只有一个词，直接设为当前词语
    $currentWord = ($wordChoices === 1) ? $wordOptions[0] : null;

    // 开始游戏
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        UPDATE rooms 
        SET status = 'playing', 
            current_round = 1, 
            describer_id = ?, 
            current_word = ?,
            word_options = ?,
            player_order = ?,
            give_up_count = 0,
            updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$describer['id'], $currentWord, $wordOptionsJson, $playerOrderJson, $roomId]);
    
    // 重置所有玩家的放弃标记
    $stmt = $pdo->prepare("UPDATE players SET has_given_up = 0 WHERE room_id = ?");
    $stmt->execute([$roomId]);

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
        'word_options' => $wordOptions,
        'current_word' => $currentWord,
        'describer_id' => $describer['id'],
        'player_order' => $playerOrder,
        'need_ai_action' => $needAIAction
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => '开始失败']);
}