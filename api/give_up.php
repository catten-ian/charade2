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
    // 获取房间信息
    $stmt = $pdo->prepare("SELECT * FROM rooms WHERE id = ?");
    $stmt->execute([$roomId]);
    $room = $stmt->fetch();

    if (!$room || $room['status'] !== 'playing') {
        jsonResponse(['success' => false, 'error' => '游戏未进行中']);
    }

    // 检查玩家是否是描述者
    if ($room['describer_id'] === $userId) {
        jsonResponse(['success' => false, 'error' => '描述者不能放弃猜测']);
    }

    // 获取玩家信息
    $stmt = $pdo->prepare("SELECT * FROM players WHERE id = ? AND room_id = ?");
    $stmt->execute([$userId, $roomId]);
    $player = $stmt->fetch();

    if (!$player) {
        jsonResponse(['success' => false, 'error' => '玩家不存在']);
    }

    // 检查是否已经放弃过
    if ($player['has_given_up']) {
        jsonResponse(['success' => false, 'error' => '你已经放弃过了']);
    }

    $pdo->beginTransaction();

    // 设置玩家放弃标记
    $stmt = $pdo->prepare("UPDATE players SET has_given_up = 1 WHERE id = ?");
    $stmt->execute([$userId]);

    // 增加放弃计数
    $newGiveUpCount = $room['give_up_count'] + 1;
    $stmt = $pdo->prepare("UPDATE rooms SET give_up_count = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$newGiveUpCount, $roomId]);

    // 发送系统消息
    $stmt = $pdo->prepare("
        INSERT INTO chat_messages (room_id, player_id, message, type)
        VALUES (?, '', '玩家 {$player['nickname']} 放弃了猜测', 'system')
    ");
    $stmt->execute([$roomId]);

    // 计算总非描述者玩家数量
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM players WHERE room_id = ? AND id != ?");
    $stmt->execute([$roomId, $room['describer_id']]);
    $totalGuessers = $stmt->fetch()['cnt'];

    // 检查是否所有猜测者都放弃了
    $allGivenUp = ($newGiveUpCount >= $totalGuessers);

    if ($allGivenUp) {
        // 描述者扣5分
        $stmt = $pdo->prepare("SELECT * FROM players WHERE id = ?");
        $stmt->execute([$room['describer_id']]);
        $describer = $stmt->fetch();
        
        $newDescriberScore = $describer['score'] - 5;
        $stmt = $pdo->prepare("UPDATE players SET score = ? WHERE id = ?");
        $stmt->execute([$newDescriberScore, $room['describer_id']]);

        // 发送系统消息
        $stmt = $pdo->prepare("
            INSERT INTO chat_messages (room_id, player_id, message, type)
            VALUES (?, '', '大家都猜不出来！描述者描述失败，扣5分', 'system')
        ");
        $stmt->execute([$roomId]);

        // 进入下一轮
        $playerOrder = json_decode($room['player_order'], true);
        $currentRound = $room['current_round'];
        
        if ($currentRound < count($playerOrder)) {
            // 还有下一轮
            $nextDescriberId = $playerOrder[$currentRound];
            
            // 获取房间设置
            $wordChoices = $room['word_choices'] ?? 1;
            
            // 生成新的词语选项
            $stmt = $pdo->prepare("SELECT word FROM words ORDER BY RAND() LIMIT ?");
            $stmt->execute([$wordChoices]);
            $words = $stmt->fetchAll();
            $wordOptions = array_column($words, 'word');
            $wordOptionsJson = json_encode($wordOptions);
            
            $currentWord = ($wordChoices === 1) ? $wordOptions[0] : null;
            
            $stmt = $pdo->prepare("
                UPDATE rooms 
                SET current_round = current_round + 1,
                    describer_id = ?,
                    current_word = ?,
                    word_options = ?,
                    current_description = NULL,
                    give_up_count = 0,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$nextDescriberId, $currentWord, $wordOptionsJson, $roomId]);
            
            // 重置所有玩家的放弃标记
            $stmt = $pdo->prepare("UPDATE players SET has_given_up = 0 WHERE room_id = ?");
            $stmt->execute([$roomId]);
            
            // 发送系统消息
            $stmt = $pdo->prepare("
                INSERT INTO chat_messages (room_id, player_id, message, type)
                VALUES (?, '', '第 {$currentRound + 1} 轮开始', 'system')
            ");
            $stmt->execute([$roomId]);
        } else {
            // 游戏结束
            $stmt = $pdo->prepare("UPDATE rooms SET status = 'finished' WHERE id = ?");
            $stmt->execute([$roomId]);
            
            $stmt = $pdo->prepare("
                INSERT INTO chat_messages (room_id, player_id, message, type)
                VALUES (?, '', '游戏结束！', 'system')
            ");
            $stmt->execute([$roomId]);
        }
    }

    $pdo->commit();

    jsonResponse([
        'success' => true,
        'give_up_count' => $newGiveUpCount,
        'all_given_up' => $allGivenUp
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => '放弃失败']);
}