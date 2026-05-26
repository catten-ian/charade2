-- Charade 2 v1.1.0 回滚脚本
-- 删除所有新增字段

ALTER TABLE rooms DROP COLUMN IF EXISTS ai_mode;
ALTER TABLE rooms DROP COLUMN IF EXISTS player_order;
ALTER TABLE rooms DROP COLUMN IF EXISTS give_up_count;
ALTER TABLE rooms DROP COLUMN IF EXISTS word_choices;
ALTER TABLE rooms DROP COLUMN IF EXISTS word_options;
ALTER TABLE players DROP COLUMN IF EXISTS has_given_up;

-- 验证
SELECT 'Rollback completed' AS message;
SHOW COLUMNS FROM rooms;
SHOW COLUMNS FROM players;