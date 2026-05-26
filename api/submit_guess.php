<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => '无效请求']);
}

$input = json_decode(file_get_contents('php://input'), true);
$roomId = $input['room_id'] ?? '';
$userId = $input['user_id'] ?? '';
$guess = trim($input['guess'] ?? '');

if (!$roomId || !$userId || !$guess) {
    jsonResponse(['success' => false, 'error' => '参数缺失']);
}

$pdo = getDB();

try {
    // 获取房间信息
    $stmt = $pdo->prepare("SELECT current_word, describer_id FROM rooms WHERE id = ?");
    $stmt->execute([$roomId]);
    $room = $stmt->fetch();

    if (!$room) {
        jsonResponse(['success' => false, 'error' => '房间不存在']);
    }

    if ($room['describer_id'] === $userId) {
        jsonResponse(['success' => false, 'error' => '描述者不能猜测']);
    }

    // 获取玩家昵称
    $stmt = $pdo->prepare("SELECT nickname, score FROM players WHERE id = ?");
    $stmt->execute([$userId]);
    $player = $stmt->fetch();

    // 发送猜测消息
    $stmt = $pdo->prepare("
        INSERT INTO chat_messages (room_id, player_id, message, type)
        VALUES (?, ?, ?, 'guess')
    ");
    $stmt->execute([$roomId, $userId, "【猜测】 $guess"]);

    // 检查是否正确
    $correct = (strtolower($guess) === strtolower($room['current_word']));

    if ($correct) {
        $pdo->beginTransaction();

        // 加分
        $newScore = $player['score'] + 10;
        $stmt = $pdo->prepare("UPDATE players SET score = ? WHERE id = ?");
        $stmt->execute([$newScore, $userId]);

        // 发送系统消息
        $stmt = $pdo->prepare("
            INSERT INTO chat_messages (room_id, player_id, message, type)
            VALUES (?, '', '🎉 {$player['nickname']} 猜对了！答案是 {$room['current_word']}', 'system')
        ");
        $stmt->execute([$roomId]);

        // 下一轮（简化版：直接切换描述者和词语）
        $stmt = $pdo->prepare("SELECT id FROM players WHERE room_id = ? AND id != ? ORDER BY RAND() LIMIT 1");
        $stmt->execute([$roomId, $room['describer_id']]);
        $nextDescriber = $stmt->fetch();

        if ($nextDescriber) {
            $stmt = $pdo->prepare("SELECT word FROM words ORDER BY RAND() LIMIT 1");
            $stmt->execute();
            $newWord = $stmt->fetch()['word'];

            $stmt = $pdo->prepare("
                UPDATE rooms 
                SET current_round = current_round + 1,
                    describer_id = ?,
                    current_word = ?,
                    current_description = NULL,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$nextDescriber['id'], $newWord, $roomId]);

            // 检查是否达到最大轮数
            $stmt = $pdo->prepare("SELECT current_round, max_rounds FROM rooms WHERE id = ?");
            $stmt->execute([$roomId]);
            $updatedRoom = $stmt->fetch();

            if ($updatedRoom['current_round'] > $updatedRoom['max_rounds']) {
                $stmt = $pdo->prepare("UPDATE rooms SET status = 'finished' WHERE id = ?");
                $stmt->execute([$roomId]);

                $stmt = $pdo->prepare("
                    INSERT INTO chat_messages (room_id, player_id, message, type)
                    VALUES (?, '', '游戏结束！', 'system')
                ");
                $stmt->execute([$roomId]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO chat_messages (room_id, player_id, message, type)
                    VALUES (?, '', '第 {$updatedRoom['current_round']} 轮开始', 'system')
                ");
                $stmt->execute([$roomId]);
            }
        }

        $pdo->commit();

        // 检查下一个描述者是否是 AI
        $needAIAction = false;
        if ($nextDescriber) {
            $stmt = $pdo->prepare("SELECT is_ai FROM players WHERE id = ?");
            $stmt->execute([$nextDescriber['id']]);
            $nextPlayer = $stmt->fetch();
            $needAIAction = isset($nextPlayer['is_ai']) && $nextPlayer['is_ai'];
        }

        jsonResponse([
            'success' => true, 
            'correct' => true, 
            'new_score' => $newScore,
            'need_ai_action' => $needAIAction
        ]);
    } else {
        jsonResponse(['success' => true, 'correct' => false]);
    }

} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => '提交失败']);
}