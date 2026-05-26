<?php
require_once 'config.php';

// AI 自动行动处理
// 当轮到 AI 时，自动生成描述或猜测

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => '无效请求']);
}

$input = json_decode(file_get_contents('php://input'), true);
$roomId = $input['room_id'] ?? '';

if (!$roomId) {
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

    // 获取当前描述者
    $stmt = $pdo->prepare("SELECT * FROM players WHERE id = ?");
    $stmt->execute([$room['describer_id']]);
    $describer = $stmt->fetch();

    if (!$describer) {
        jsonResponse(['success' => false, 'error' => '描述者不存在']);
    }

    $describerIsAI = !empty($describer['is_ai']);
    $hasDescription = !empty($room['current_description']);
    $aiMode = $room['ai_mode'] ?? 'both';
    $wordOptions = $room['word_options'] ? json_decode($room['word_options'], true) : null;

    // 情况1：描述者是AI，还没描述 → AI生成描述
    if ($describerIsAI && !$hasDescription) {
        // 检查 AI 模式（guess_only 的 AI 不能描述）
        if ($aiMode === 'guess_only') {
            jsonResponse(['success' => false, 'error' => 'AI 在 guess_only 模式下不能描述']);
        }
        
        // 如果有多个词语选项，AI 先选择一个
        if ($wordOptions && count($wordOptions) > 1) {
            // AI 随机选择一个词语
            $selectedWord = $wordOptions[array_rand($wordOptions)];
            $stmt = $pdo->prepare("UPDATE rooms SET current_word = ?, word_options = NULL WHERE id = ?");
            $stmt->execute([$selectedWord, $roomId]);
            $word = $selectedWord;
        } else {
            $word = $room['current_word'];
        }
        
        $description = generateAIDescription($word);
        
        // 保存描述
        $stmt = $pdo->prepare("UPDATE rooms SET current_description = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$description, $roomId]);
        
        // 发送描述消息
        $stmt = $pdo->prepare("
            INSERT INTO chat_messages (room_id, player_id, message, type)
            VALUES (?, ?, ?, 'chat')
        ");
        $stmt->execute([$roomId, $describer['id'], "【描述】 $description"]);
        
        jsonResponse(['success' => true, 'action' => 'describe', 'description' => $description]);
    }

    // 情况2：已经有描述 → 让AI玩家（非描述者）猜测
    if ($hasDescription) {
        // 找出所有AI玩家（除了当前描述者），且根据 ai_mode 过滤
        $stmt = $pdo->prepare("SELECT * FROM players WHERE room_id = ? AND id != ? AND is_ai = 1");
        $stmt->execute([$roomId, $room['describer_id']]);
        $allAIGuessers = $stmt->fetchAll();
        
        // 过滤掉 describe_only 模式的 AI
        $aiGuessers = array_filter($allAIGuessers, function($ai) use ($aiMode) {
            return $aiMode !== 'describe_only';
        });
        
        if (empty($aiGuessers)) {
            jsonResponse(['success' => false, 'error' => '没有可猜测的AI']);
        }
        
        // 检查最新描述之后是否已有AI猜过
        $aiIds = array_column($aiGuessers, 'id');
        $placeholders = implode(',', array_fill(0, count($aiIds), '?'));
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as cnt FROM chat_messages 
            WHERE room_id = ? AND type = 'guess' 
            AND player_id IN ($placeholders)
            AND created_at > (SELECT IFNULL(MAX(created_at), '1970-01-01') FROM chat_messages WHERE room_id = ? AND type = 'chat' AND message LIKE '【描述】%')
        ");
        $params = array_merge([$roomId], $aiIds, [$roomId]);
        $stmt->execute($params);
        $alreadyGuessed = $stmt->fetch()['cnt'];
        
        if ($alreadyGuessed > 0) {
            jsonResponse(['success' => false, 'error' => 'AI已经猜过当前描述了']);
        }
        
        // 让第一个AI玩家猜测
        $aiGuesser = $aiGuessers[0];
        $description = $room['current_description'];
        $word = $room['current_word'];
        $guess = generateAIGuess($description);
        
        // 检查是否正确（精确匹配或包含）
        $correct = (strtolower($guess) === strtolower($word)) || 
                   (mb_strlen($guess) > 0 && mb_strpos($guess, $word) !== false);
        
        // 如果AI猜不出来（猜测为空或不合理），有 20% 概率放弃
        $giveUp = false;
        if (!$correct && mb_strlen($guess) < 2) {
            $giveUp = (rand(1, 100) <= 20); // 20% 概率放弃
        }
        
        if ($giveUp) {
            // AI 放弃猜测
            $stmt = $pdo->prepare("UPDATE players SET has_given_up = 1 WHERE id = ?");
            $stmt->execute([$aiGuesser['id']]);
            
            $newGiveUpCount = $room['give_up_count'] + 1;
            $stmt = $pdo->prepare("UPDATE rooms SET give_up_count = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$newGiveUpCount, $roomId]);
            
            $stmt = $pdo->prepare("INSERT INTO chat_messages (room_id, player_id, message, type) VALUES (?, ?, ?, 'system')");
            $stmt->execute([$roomId, $aiGuesser['id'], "玩家 {$aiGuesser['nickname']} 放弃了猜测"]);
            
            jsonResponse(['success' => true, 'action' => 'give_up', 'give_up_count' => $newGiveUpCount]);
        }
        
        // 发送猜测消息
        $stmt = $pdo->prepare("
            INSERT INTO chat_messages (room_id, player_id, message, type)
            VALUES (?, ?, ?, 'guess')
        ");
        $stmt->execute([$roomId, $aiGuesser['id'], "【猜测】 $guess"]);
        
        if ($correct) {
            handleCorrectGuess($pdo, $roomId, $aiGuesser, $room);
        }
        
        jsonResponse(['success' => true, 'action' => 'guess', 'guess' => $guess, 'correct' => $correct]);
    }

    jsonResponse(['success' => false, 'error' => '当前不是 AI 回合']);

} catch (PDOException $e) {
    jsonResponse(['success' => false, 'error' => 'AI 行动失败: ' . $e->getMessage()]);
}

// 生成 AI 描述
function generateAIDescription($word) {
    $apiKey = 'sk-TMNZIXGjpnjiW9fX52Dd9e1272444eDd87105bD9B677037b';
    $apiUrl = 'https://api.v3.cm/v1/chat/completions';
    
    $prompt = "你正在玩一个猜词游戏。你需要描述词语「{$word}」，但不能直接说出这个词或包含这个词的字。请用简洁的语言描述，不超过50字。";
    
    $data = [
        'model' => 'glm-4-flash',
        'messages' => [
            ['role' => 'user', 'content' => $prompt]
        ],
        'temperature' => 0.8,
        'max_tokens' => 100
    ];
    
    $ch = curl_init($apiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey
    ]);
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    $result = json_decode($response, true);
    
    if (isset($result['choices'][0]['message']['content'])) {
        $description = trim($result['choices'][0]['message']['content']);
        // 确保不包含词语本身
        if (stripos($description, $word) !== false) {
            $description = str_ireplace($word, '***', $description);
        }
        return $description;
    }
    
    // 备用描述（如果 API 失败）
    return "这是一个常见的东西，大家应该都知道。";
}

// 生成 AI 猜测
function generateAIGuess($description) {
    $apiKey = 'sk-TMNZIXGjpnjiW9fX52Dd9e1272444eDd87105bD9B677037b';
    $apiUrl = 'https://api.v3.cm/v1/chat/completions';
    
    $prompt = "你正在玩一个猜词游戏。描述者说：「{$description}」。请直接猜一个词语，只回答词语本身，不要解释。";
    
    $data = [
        'model' => 'glm-4-flash',
        'messages' => [
            ['role' => 'user', 'content' => $prompt]
        ],
        'temperature' => 0.7,
        'max_tokens' => 20
    ];
    
    $ch = curl_init($apiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey
    ]);
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    $result = json_decode($response, true);
    
    if (isset($result['choices'][0]['message']['content'])) {
        $guess = trim($result['choices'][0]['message']['content']);
        // 清理猜测结果（移除标点和多余字符）
        $guess = preg_replace('/[^\p{L}\p{N}]/u', '', $guess);
        return $guess;
    }
    
    // 备用猜测
    return "不知道";
}

// 处理正确猜测
function handleCorrectGuess($pdo, $roomId, $guesser, $room) {
    $pdo->beginTransaction();
    
    // 加分
    $newScore = $guesser['score'] + 10;
    $stmt = $pdo->prepare("UPDATE players SET score = ? WHERE id = ?");
    $stmt->execute([$newScore, $guesser['id']]);
    
    // 发送系统消息
    $stmt = $pdo->prepare("
        INSERT INTO chat_messages (room_id, player_id, message, type)
        VALUES (?, '', '🎉 {$guesser['nickname']} 猜对了！答案是 {$room['current_word']}', 'system')
    ");
    $stmt->execute([$roomId]);
    
    // 下一轮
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
}
