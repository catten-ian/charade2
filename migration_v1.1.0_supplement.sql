-- Migration v1.1.0 补充：添加词语选项列表字段
-- 执行日期: 2026-05-26

-- 添加词语选项列表字段（存储多个词语供选择）
ALTER TABLE rooms ADD COLUMN word_choices_list TEXT DEFAULT NULL COMMENT '词语选项列表（JSON格式）';

-- 添加放弃猜测玩家列表字段
ALTER TABLE rooms ADD COLUMN give_up_players TEXT DEFAULT NULL COMMENT '已放弃猜测的玩家ID列表（JSON格式）';
