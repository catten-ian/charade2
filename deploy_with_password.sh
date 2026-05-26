#!/bin/bash
# Charade2 AI功能部署脚本

SERVER="217.69.4.85"
USER="root"
REMOTE_DIR="/var/www/charade2"
LOCAL_DIR="/home/fame/.openclaw/workspace/charade2"

echo "🚀 开始部署 Charade2 AI功能..."
echo ""

# 1. 上传API文件
echo "📦 上传API文件..."
scp api/ai_action.php api/add_ai_player.php api/start_game.php api/send_description.php api/submit_guess.php api/get_room_status.php ${USER}@${SERVER}:${REMOTE_DIR}/api/

# 2. 上传前端文件
echo "📦 上传前端文件..."
scp room.html ${USER}@${SERVER}:${REMOTE_DIR}/

# 3. 上传数据库迁移
echo "📦 上传数据库迁移脚本..."
scp migration_add_is_ai.sql ${USER}@${SERVER}:${REMOTE_DIR}/

# 4. 上传验证脚本
echo "📦 上传验证脚本..."
scp verify_deployment.php ${USER}@${SERVER}:${REMOTE_DIR}/

# 5. 执行数据库迁移
echo "💾 执行数据库迁移..."
ssh ${USER}@${SERVER} "cd ${REMOTE_DIR} && mysql -u charade -p'Charade@2026!' charade2 < migration_add_is_ai.sql"

# 6. 验证部署
echo "✅ 验证部署..."
ssh ${USER}@${SERVER} "cd ${REMOTE_DIR} && php verify_deployment.php"

echo ""
echo "🎉 部署完成！"
echo "请访问 https://www.catten.cyou/charade2/ 测试AI功能"