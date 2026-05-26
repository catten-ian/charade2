-- Charade 2 数据库结构
-- 创建数据库
CREATE DATABASE IF NOT EXISTS charade2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 创建用户
CREATE USER IF NOT EXISTS 'charade'@'localhost' IDENTIFIED BY 'Charade@2026!';
GRANT ALL PRIVILEGES ON charade2.* TO 'charade'@'localhost';
FLUSH PRIVILEGES;

USE charade2;

-- 房间表
CREATE TABLE IF NOT EXISTS rooms (
    id VARCHAR(32) PRIMARY KEY,
    room_code VARCHAR(6) NOT NULL UNIQUE,
    host_id VARCHAR(32) NOT NULL,
    status ENUM('waiting', 'playing', 'finished') DEFAULT 'waiting',
    current_round INT DEFAULT 0,
    max_rounds INT DEFAULT 5,
    current_word VARCHAR(100),
    describer_id VARCHAR(32),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_room_code (room_code),
    INDEX idx_status (status),
    INDEX idx_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 玩家表
CREATE TABLE IF NOT EXISTS players (
    id VARCHAR(32) PRIMARY KEY,
    room_id VARCHAR(32) NOT NULL,
    nickname VARCHAR(50) NOT NULL,
    is_host TINYINT(1) DEFAULT 0,
    is_ai TINYINT(1) DEFAULT 0,
    score INT DEFAULT 0,
    status ENUM('online', 'offline', 'playing') DEFAULT 'online',
    last_heartbeat DATETIME DEFAULT CURRENT_TIMESTAMP,
    joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    INDEX idx_room (room_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 词库表
CREATE TABLE IF NOT EXISTS words (
    id INT AUTO_INCREMENT PRIMARY KEY,
    word VARCHAR(100) NOT NULL,
    category VARCHAR(50),
    difficulty ENUM('easy', 'medium', 'hard') DEFAULT 'medium',
    used_count INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_word (word),
    INDEX idx_category (category),
    INDEX idx_difficulty (difficulty)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 游戏记录表
CREATE TABLE IF NOT EXISTS game_rounds (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id VARCHAR(32) NOT NULL,
    round_number INT NOT NULL,
    word VARCHAR(100) NOT NULL,
    describer_id VARCHAR(32) NOT NULL,
    description TEXT,
    guessers JSON,
    correct_guessers JSON,
    started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    ended_at DATETIME,
    FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    INDEX idx_room (room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 聊天消息表
CREATE TABLE IF NOT EXISTS chat_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id VARCHAR(32) NOT NULL,
    player_id VARCHAR(32) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('chat', 'system', 'guess') DEFAULT 'chat',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    INDEX idx_room_time (room_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 插入默认词库
INSERT IGNORE INTO words (word, category, difficulty) VALUES
-- 动物
('大象', '动物', 'easy'),
('猫咪', '动物', 'easy'),
('小狗', '动物', 'easy'),
('老虎', '动物', 'medium'),
('长颈鹿', '动物', 'medium'),
('企鹅', '动物', 'medium'),
('蝴蝶', '动物', 'easy'),
('鲨鱼', '动物', 'medium'),
('熊猫', '动物', 'easy'),
('兔子', '动物', 'easy'),

-- 食物
('苹果', '食物', 'easy'),
('香蕉', '食物', 'easy'),
('汉堡', '食物', 'easy'),
('火锅', '食物', 'medium'),
('冰淇淋', '食物', 'easy'),
('饺子', '食物', 'easy'),
('蛋糕', '食物', 'easy'),
('西瓜', '食物', 'easy'),
('奶茶', '食物', 'medium'),
('烤鸭', '食物', 'medium'),

-- 运动
('足球', '运动', 'easy'),
('篮球', '运动', 'easy'),
('游泳', '运动', 'easy'),
('滑雪', '运动', 'medium'),
('乒乓球', '运动', 'easy'),
('羽毛球', '运动', 'easy'),
('跑步', '运动', 'easy'),
('跳绳', '运动', 'easy'),
('瑜伽', '运动', 'medium'),
('攀岩', '运动', 'hard'),

-- 职业
('医生', '职业', 'easy'),
('老师', '职业', 'easy'),
('警察', '职业', 'easy'),
('厨师', '职业', 'easy'),
('程序员', '职业', 'medium'),
('消防员', '职业', 'easy'),
('飞行员', '职业', 'medium'),
('画家', '职业', 'easy'),
('歌手', '职业', 'easy'),
('科学家', '职业', 'medium'),

-- 动作
('跑步', '动作', 'easy'),
('跳舞', '动作', 'easy'),
('睡觉', '动作', 'easy'),
('游泳', '动作', 'easy'),
('打字', '动作', 'medium'),
('做饭', '动作', 'medium'),
('开车', '动作', 'medium'),
('拍照', '动作', 'easy'),
('画画', '动作', 'easy'),
('唱歌', '动作', 'easy'),

-- 物品
('手机', '物品', 'easy'),
('电脑', '物品', 'easy'),
('眼镜', '物品', 'easy'),
('雨伞', '物品', 'easy'),
('书包', '物品', 'easy'),
('钥匙', '物品', 'easy'),
('手表', '物品', 'easy'),
('镜子', '物品', 'easy'),
('枕头', '物品', 'easy'),
('剪刀', '物品', 'medium'),

-- 成语
('画蛇添足', '成语', 'hard'),
('守株待兔', '成语', 'hard'),
('掩耳盗铃', '成语', 'hard'),
('亡羊补牢', '成语', 'hard'),
('刻舟求剑', '成语', 'hard'),
('对牛弹琴', '成语', 'medium'),
('井底之蛙', '成语', 'medium'),
('狐假虎威', '成语', 'medium'),
('杯弓蛇影', '成语', 'hard'),
('画龙点睛', '成语', 'medium');
