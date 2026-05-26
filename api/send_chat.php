<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => '无效请求']);
}

$input = json_decode(file_get_contents('php://input'), true);
$roomId = $input['room_id'] ?? '';
$userId = $input['user_id'] ?? '';
$message = trim($input['message'] ?? '');

if (!$roomId || !$userId || !$message) {
    jsonResponse(['success' => false, 'error' => '参数缺失']);
}

$pdo = getDB();

try {
    // 获取玩家昵称
    $stmt = $pdo->prepare("SELECT nickname FROM players WHERE id = ?");
    $stmt->execute([$userId]);
    $player = $stmt->fetch();

    if (!$player) {
        jsonResponse(['success' => false, 'error' => '玩家不存在']);
    }

    // 发送消息
    $stmt = $pdo->prepare("
        INSERT INTO chat_messages (room_id, player_id, message, type)
        VALUES (?, ?, ?, 'chat')
    ");
    $stmt->execute([$roomId, $userId, $message]);

    jsonResponse(['success' => true]);

} catch (PDOException $e) {
    jsonResponse(['success' => false, 'error' => '发送失败']);
}