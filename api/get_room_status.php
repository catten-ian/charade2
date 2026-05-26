<?php
require_once 'config.php';

$roomId = $_GET['room_id'] ?? '';
$userId = $_GET['user_id'] ?? '';

if (!$roomId || !$userId) {
    jsonResponse(['success' => false, 'error' => '参数缺失']);
}

$pdo = getDB();

try {
    // 获取房间信息
    $stmt = $pdo->prepare("SELECT * FROM rooms WHERE id = ?");
    $stmt->execute([$roomId]);
    $room = $stmt->fetch();

    if (!$room) {
        jsonResponse(['success' => false, 'error' => '房间不存在']);
    }

    // 获取玩家列表（包含 has_given_up）
    $stmt = $pdo->prepare("SELECT id, nickname, is_host, is_ai, score, status, has_given_up FROM players WHERE room_id = ? ORDER BY joined_at");
    $stmt->execute([$roomId]);
    $players = $stmt->fetchAll();
    
    // 获取当前玩家的 has_given_up 状态
    $currentPlayerGivenUp = false;
    foreach ($players as $player) {
        if ($player['id'] === $userId) {
            $currentPlayerGivenUp = !empty($player['has_given_up']);
            break;
        }
    }

    // 获取最近的聊天消息
    $stmt = $pdo->prepare("
        SELECT m.message, m.type, m.created_at, p.nickname as sender
        FROM chat_messages m
        LEFT JOIN players p ON m.player_id = p.id
        WHERE m.room_id = ?
        ORDER BY m.created_at DESC
        LIMIT 50
    ");
    $stmt->execute([$roomId]);
    $messages = array_reverse($stmt->fetchAll());

    // 格式化时间
    foreach ($messages as &$msg) {
        $msg['time'] = date('H:i', strtotime($msg['created_at']));
    }

    // 更新玩家心跳
    $stmt = $pdo->prepare("UPDATE players SET last_heartbeat = NOW() WHERE id = ?");
    $stmt->execute([$userId]);

    // 检查是否需要AI行动
    $needAIAction = false;
    if ($room['status'] === 'playing' && $room['describer_id']) {
        $stmt = $pdo->prepare("SELECT is_ai FROM players WHERE id = ?");
        $stmt->execute([$room['describer_id']]);
        $describer = $stmt->fetch();
        
        if ($describer && !empty($describer['is_ai']) && empty($room['current_description'])) {
            // 描述者是AI且还没描述
            $needAIAction = true;
        } elseif (!empty($room['current_description'])) {
            // 已有描述，检查是否有AI玩家需要猜测
            $stmt = $pdo->prepare("SELECT id FROM players WHERE room_id = ? AND id != ? AND is_ai = 1");
            $stmt->execute([$roomId, $room['describer_id']]);
            $aiGuessers = $stmt->fetchAll();
            
            if (!empty($aiGuessers)) {
                $aiIds = array_column($aiGuessers, 'id');
                $placeholders = implode(',', array_fill(0, count($aiIds), '?'));
                // 检查在最新描述后是否已有AI猜过
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) as cnt FROM chat_messages 
                    WHERE room_id = ? AND type = 'guess' 
                    AND player_id IN ($placeholders)
                    AND created_at > (SELECT IFNULL(MAX(created_at), '1970-01-01') FROM chat_messages WHERE room_id = ? AND type = 'chat' AND message LIKE '【描述】%')
                ");
                $params = array_merge([$roomId], $aiIds, [$roomId]);
                $stmt->execute($params);
                if ($stmt->fetch()['cnt'] == 0) {
                    $needAIAction = true;
                }
            }
        }
    }

    // 准备返回数据
    $responseData = [
        'success' => true,
        'room' => $room,
        'players' => $players,
        'messages' => $messages,
        'need_ai_action' => $needAIAction,
        'current_player_given_up' => $currentPlayerGivenUp
    ];
    
    // 如果当前用户是描述者，返回词语选项
    if ($room['describer_id'] === $userId && $room['word_options']) {
        $responseData['word_options'] = json_decode($room['word_options'], true);
    }
    
    // 返回玩家顺序
    if ($room['player_order']) {
        $responseData['player_order'] = json_decode($room['player_order'], true);
    }
    
    // 返回放弃计数
    $responseData['give_up_count'] = $room['give_up_count'] ?? 0;

    jsonResponse($responseData);

} catch (PDOException $e) {
    jsonResponse(['success' => false, 'error' => '查询失败']);
}