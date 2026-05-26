<?php
// 部署验证脚本
// 访问此文件检查部署是否成功

echo "<h1>Charade2 AI 功能部署验证</h1>\n";

// 检查数据库连接
echo "<h2>1. 数据库连接</h2>\n";
try {
    $pdo = new PDO(
        "mysql:host=localhost;dbname=charade2;charset=utf8mb4",
        'charade',
        'Charade@2026!',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    echo "✅ 数据库连接成功<br>\n";
} catch (PDOException $e) {
    echo "❌ 数据库连接失败: " . $e->getMessage() . "<br>\n";
    exit;
}

// 检查 is_ai 字段
echo "<h2>2. 数据库结构</h2>\n";
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM players LIKE 'is_ai'");
    $result = $stmt->fetch();
    if ($result) {
        echo "✅ is_ai 字段存在<br>\n";
        echo "字段类型: " . $result['Type'] . "<br>\n";
    } else {
        echo "❌ is_ai 字段不存在，请运行迁移脚本<br>\n";
    }
} catch (PDOException $e) {
    echo "❌ 检查字段失败: " . $e->getMessage() . "<br>\n";
}

// 检查 API 文件
echo "<h2>3. API 文件</h2>\n";
$apiFiles = [
    'api/ai_action.php',
    'api/add_ai_player.php',
    'api/start_game.php',
    'api/send_description.php',
    'api/submit_guess.php',
    'api/get_room_status.php'
];

foreach ($apiFiles as $file) {
    if (file_exists($file)) {
        echo "✅ $file 存在<br>\n";
    } else {
        echo "❌ $file 不存在<br>\n";
    }
}

// 检查前端文件
echo "<h2>4. 前端文件</h2>\n";
if (file_exists('room.html')) {
    $content = file_get_contents('room.html');
    if (strpos($content, 'addAIPlayer') !== false) {
        echo "✅ room.html 包含 AI 功能<br>\n";
    } else {
        echo "⚠️ room.html 可能未更新<br>\n";
    }
} else {
    echo "❌ room.html 不存在<br>\n";
}

// 检查词库
echo "<h2>5. 词库</h2>\n";
try {
    $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM words");
    $count = $stmt->fetch()['cnt'];
    echo "✅ 词库包含 $count 个词语<br>\n";
} catch (PDOException $e) {
    echo "❌ 检查词库失败<br>\n";
}

echo "<h2>验证完成</h2>\n";
echo "<p>如果所有项都显示 ✅，则部署成功！</p>\n";
echo "<p><a href='index.html'>返回游戏首页</a></p>\n";
?>