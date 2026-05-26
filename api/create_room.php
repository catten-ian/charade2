<?php
require_once 'config.php';

// 只接受 POST 请求
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => '无效请求方法']);
}

$input = json_decode(file_get_contents('php://input'), true);

// 获取参数
$password = $input['password'] ?? '';
$difficulty = $input['difficulty'] ?? 'mixed';
$timeout = intval($input['timeout_seconds'] ?? 60);
$aiCount = intval($input['ai_count'] ?? 0);
$aiMode = $input['ai_mode'] ?? 'both';
$wordChoices = intval($input['word_choices'] ?? 1);
$categories = $input['categories'] ?? [];

// 验证参数
if (!in_array($difficulty, ['mixed', 'easy', 'medium', 'hard', 'progressive'])) {
    $difficulty = 'mixed';
}
if (!in_array($aiMode, ['both', 'describe_only', 'guess_only'])) {
    $aiMode = 'both';
}
if ($timeout < 30 || $timeout > 120) {
    $timeout = 60;
}
if ($aiCount < 0 || $aiCount > 4) {
    $aiCount = 0;
}
if ($wordChoices < 1 || $wordChoices > 4) {
    $wordChoices = 1;
}
if (empty($categories)) {
    $categories = ['动物', '食物', '职业', '地点', '成语', '物品', '运动', '动作', '科技', '娱乐', '历史', '自然'];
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
        INSERT INTO rooms (id, room_code, host_id, password, status, difficulty, timeout_seconds, 
                          ai_mode, word_choices, categories, created_at, updated_at)
        VALUES (?, ?, ?, ?, 'waiting', ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    $stmt->execute([
        $roomId, $roomCode, $userId, 
        $password ?: null, $difficulty, $timeout, 
        $aiMode, $wordChoices, json_encode($categories, JSON_UNESCAPED_UNICODE)
    ]);
    
    // 添加房主为玩家
    $stmt = $pdo->prepare("
        INSERT INTO players (id, room_id, nickname, is_host, score, status, joined_at)
        VALUES (?, ?, '房主', 1, 0, 'online', NOW())
    ");
    $stmt->execute([$userId, $roomId]);
    
    // 添加AI玩家
    if ($aiCount > 0) {
        $aiNames = ['小智', '小爱', '小冰', '小云'];
        for ($i = 0; $i < $aiCount; $i++) {
            $aiId = 'ai_' . bin2hex(random_bytes(8));
            $aiName = $aiNames[$i % count($aiNames)] . ' AI';
            
            $stmt = $pdo->prepare("
                INSERT INTO players (id, room_id, nickname, is_host, is_ai, score, status, joined_at)
                VALUES (?, ?, ?, 0, 1, 0, 'online', NOW())
            ");
            $stmt->execute([$aiId, $roomId, $aiName]);
        }
    }
    
    $pdo->commit();
    
    // 保存到会话
    $_SESSION['user_id'] = $userId;
    $_SESSION['room_id'] = $roomId;
    $_SESSION['is_host'] = true;
    
    jsonResponse([
        'success' => true,
        'room_id' => $roomId,
        'room_code' => $roomCode,
        'user_id' => $userId,
        'has_password' => !empty($password),
        'difficulty' => $difficulty,
        'timeout_seconds' => $timeout,
        'ai_count' => $aiCount
    ]);
    
} catch (PDOException $e) {
    $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => '创建房间失败：' . $e->getMessage()]);
}
