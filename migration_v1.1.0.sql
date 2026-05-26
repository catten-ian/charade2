-- Charade 2 v1.1.0 数据库迁移
-- 新增功能：AI模式、玩家顺序、放弃猜测、多词选择

-- 1. 添加 AI 模式字段
ALTER TABLE rooms ADD COLUMN ai_mode VARCHAR(20) DEFAULT 'both' 
COMMENT 'AI行为模式: both(描述和猜测)/describe_only(只描述)/guess_only(只猜测)';

-- 2. 添加玩家顺序字段（JSON格式）
ALTER TABLE rooms ADD COLUMN player_order JSON DEFAULT NULL 
COMMENT '玩家顺序，JSON数组存储玩家ID';

-- 3. 添加放弃猜测计数字段
ALTER TABLE rooms ADD COLUMN give_up_count INT DEFAULT 0 
COMMENT '当前轮放弃猜测的玩家数量';

-- 4. 添加玩家放弃标记字段
ALTER TABLE players ADD COLUMN has_given_up TINYINT(1) DEFAULT 0 
COMMENT '当前轮是否已放弃猜测';

-- 5. 添加词语选择数量字段
ALTER TABLE rooms ADD COLUMN word_choices INT DEFAULT 1 
COMMENT '描述者可选词语数量（1-4）';

-- 6. 添加词语选项字段（JSON格式）
ALTER TABLE rooms ADD COLUMN word_options JSON DEFAULT NULL 
COMMENT '当前轮描述者可选的词语列表';

-- 7. 添加索引优化查询
ALTER TABLE rooms ADD INDEX idx_ai_mode (ai_mode);

-- 说明：
-- ai_mode 取值：
--   'both' - AI参与描述和猜测（默认）
--   'describe_only' - AI只描述，不猜测
--   'guess_only' - AI只猜测，不描述
--
-- player_order 格式示例：
--   ["player_id_1", "player_id_2", "player_id_3"]
--   按顺序轮流作为描述者
--
-- give_up_count 和 has_given_up 用于"猜不出来"功能：
--   当所有非描述者玩家都放弃时，描述者扣5分，进入下一轮
--
-- word_choices 和 word_options 用于多词选择功能：
--   描述者每轮看到多个词语，从中选择1个进行描述
