#!/bin/bash
# Charade2 Deployment Script
# Run this script to deploy to server 217.69.4.85

echo "=== Charade2 部署脚本 ==="
echo ""
echo "部署目标：217.69.4.85:/var/www/charade2/"
echo ""
echo "步骤："
echo "1. 运行数据库迁移"
echo "2. 同步代码文件"
echo ""

# 检查 SSH 连接
echo "检查 SSH 连接..."
if ! ssh -o BatchMode=yes -o ConnectTimeout=5 root@217.69.4.85 exit 2>/dev/null; then
    echo "❌ SSH 连接失败"
    echo ""
    echo "请确保："
    echo "1. 已配置 SSH 密钥（将公钥添加到服务器）"
    echo "2. 或使用 SSH 密码认证："
    echo "   ssh-copy-id root@217.69.4.85"
    echo ""
    echo "如果您有 SSH 访问权限，请手动运行："
    echo ""
    echo "# 1. 运行数据库迁移"
    echo "mysql -u charade -p'Charade@2026!' charade2 < migration_add_is_ai.sql"
    echo ""
    echo "# 2. 同步代码文件"
    echo "rsync -avz --exclude='.git' --exclude='node_modules' --exclude='dist' ./ root@217.69.4.85:/var/www/charade2/"
    echo ""
    exit 1
fi

echo "✅ SSH 连接成功"
echo ""

# 运行数据库迁移
echo "1. 运行数据库迁移..."
ssh root@217.69.4.85 "mysql -u charade -p'Charade@2026!' charade2 < /dev/stdin" < migration_add_is_ai.sql

if [ $? -eq 0 ]; then
    echo "✅ 数据库迁移成功"
else
    echo "❌ 数据库迁移失败"
    exit 1
fi

echo ""

# 同步代码文件
echo "2. 同步代码文件..."
rsync -avz --exclude='.git' --exclude='node_modules' --exclude='dist' ./ root@217.69.4.85:/var/www/charade2/

if [ $? -eq 0 ]; then
    echo "✅ 代码同步成功"
else
    echo "❌ 代码同步失败"
    exit 1
fi

echo ""
echo "=== 部署完成 ==="
echo ""
echo "访问地址：https://charade2.catten.cn (或相应域名)"
echo ""