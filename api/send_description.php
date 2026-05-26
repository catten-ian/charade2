<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => '无效请求']);
}

$input = json_decode(file_get_contents('php://input'), true);
$roomId = $input['room_id'] ?? '';
$userId = $input['user_id'] ?? '';
$description = $input['description'] ?? '';
$selectedWord = $input['selected_word'] ?? null; // 新增：选中的词语

if (!$roomId || !$userId || !$description) {
    jsonResponse(['success' => false, 'error' => '参数缺失']);
}

$pdo = getDB();

try {
    // 检查是否是当前描述者
    $stmt = $pdo->prepare("SELECT describer_id, current_word, word_options, ai_mode FROM rooms WHERE id = ?");
    $stmt->execute([$roomId]);
    $room = $stmt->fetch();

    if (!$room || $room['describer_id'] !== $userId) {
        jsonResponse(['success' => false, 'error' => '你不是描述者']);
    }

    // 如果有词语选择（word_options 不为空），处理词语选择
    if ($selectedWord && $room['word_options']) {
        $wordOptions = json_decode($room['word_options'], true);
        if (!in_array($selectedWord, $wordOptions)) {
            jsonResponse(['success' => false, 'error' => '选择的词语不在选项中']);
        }
        // 更新当前词语
        $stmt = $pdo->prepare("UPDATE rooms SET current_word = ?, word_options = NULL WHERE id = ?");
        $stmt->execute([$selectedWord, $roomId]);
        $room['current_word'] = $selectedWord;
    }

    // 检查描述是否包含词语本身
    if (stripos($description, $room['current_word']) !== false) {
        jsonResponse(['success' => false, 'error' => '描述不能包含词语本身！']);
    }

    // 保存描述
    $stmt = $pdo->prepare("
        UPDATE rooms 
        SET current_description = ?, updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$description, $roomId]);

    // 发送描述消息
    $stmt = $pdo->prepare("SELECT nickname FROM players WHERE id = ?");
    $stmt->execute([$userId]);
    $nickname = $stmt->fetch()['nickname'];

    $stmt = $pdo->prepare("
        INSERT INTO chat_messages (room_id, player_id, message, type)
        VALUES (?, ?, ?, 'chat')
    ");
    $stmt->execute([$roomId, $userId, "【描述】 $description"]);

    // 检查是否有 AI 玩家需要猜测
    $stmt = $pdo->prepare("SELECT id FROM players WHERE room_id = ? AND is_ai = 1 AND id != ? LIMIT 1");
    $stmt->execute([$roomId, $userId]);
    $aiPlayer = $stmt->fetch();

    jsonResponse([
        'success' => true,
        'need_ai_guess' => $aiPlayer ? true : false
    ]);

} catch (PDOException $e) {
    jsonResponse(['success' => false, 'error' => '发送失败']);
}