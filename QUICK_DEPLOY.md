# 快速部署指南

由于我无法直接 SSH 到服务器（缺少 SSH 密钥），请手动完成部署：

## 步骤 1: SSH 到服务器

```bash
ssh root@217.69.4.85
```

（使用您的 SSH 密钥或密码）

## 步骤 2: 运行数据库迁移

在服务器上执行：

```bash
cd /var/www/charade2
mysql -u charade -p'Charade@2026!' charade2 < migration_add_is_ai.sql
```

这会为 `players` 表添加 `is_ai` 字段。

## 步骤 3: 更新代码文件

**方法 A: 使用 SCP（从本地上传）**

在您的本地机器上运行：

```bash
cd /home/fame/.openclaw/workspace/charade2

# 上传新的 API 文件
scp api/ai_action.php root@217.69.4.85:/var/www/charade2/api/
scp api/add_ai_player.php root@217.69.4.85:/var/www/charade2/api/

# 上传修改的 API 文件
scp api/start_game.php root@217.69.4.85:/var/www/charade2/api/
scp api/send_description.php root@217.69.4.85:/var/www/charade2/api/
scp api/submit_guess.php root@217.69.4.85:/var/www/charade2/api/
scp api/get_room_status.php root@217.69.4.85:/var/www/charade2/api/

# 上传前端文件
scp room.html root@217.69.4.85:/var/www/charade2/

# 上传数据库文件
scp database.sql root@217.69.4.85:/var/www/charade2/
scp migration_add_is_ai.sql root@217.69.4.85:/var/www/charade2/
```

**方法 B: 直接编辑（在服务器上）**

如果您想直接在服务器上编辑，可以参考 `AI_FEATURE_README.md` 中的详细说明。

## 步骤 4: 测试

1. 访问游戏网站
2. 创建房间
3. 点击 "🤖 添加 AI 玩家" 按钮
4. 开始游戏，观察 AI 自动行动

## 完整文件列表

新增文件：
- `api/ai_action.php` - AI 自动行动处理
- `api/add_ai_player.php` - 添加 AI 玩家
- `migration_add_is_ai.sql` - 数据库迁移
- `AI_FEATURE_README.md` - 功能文档

修改文件：
- `api/start_game.php` - 添加 AI 初始化检查
- `api/send_description.php` - 添加 AI 猜测触发
- `api/submit_guess.php` - 添加轮次切换检查
- `api/get_room_status.php` - 添加 AI 状态检测
- `room.html` - 添加 AI 玩家按钮和自动触发逻辑
- `database.sql` - 添加 is_ai 字段定义

## 如果遇到问题

请查看 `AI_FEATURE_README.md` 中的故障排查部分。