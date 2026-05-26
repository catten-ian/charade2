# Charade2 - AI 玩家功能

## 功能概述

为 Charade2 游戏添加了 AI 玩家功能，AI 玩家可以自动进行描述和猜测。

## 修改的文件

### 1. 数据库修改

**`database.sql`**
- 在 `players` 表中添加 `is_ai` 字段（TINYINT(1)），用于标记 AI 玩家

**`migration_add_is_ai.sql`**
- 数据库迁移脚本，用于为已存在的数据库添加 `is_ai` 字段

### 2. 后端 API 修改

**新增文件：**

**`api/ai_action.php`**
- AI 自动行动处理
- 调用 v3cm API（glm-4-flash 模型）生成描述和猜测
- 处理 AI 猜对后的轮次切换

**`api/add_ai_player.php`**
- 添加 AI 玩家接口
- 只有房主可以添加 AI 玩家
- AI 玩家昵称格式：小爱(AI)、小冰(AI) 等

**修改文件：**

**`api/start_game.php`**
- 返回 `need_ai_action` 标志，提示前端是否需要触发 AI 行动
- 如果第一个描述者是 AI，前端应立即触发 AI 行动

**`api/send_description.php`**
- 返回 `need_ai_guess` 标志，提示前端是否有 AI 玩家需要猜测
- 如果有 AI 玩家，前端应在描述发送后触发 AI 猜测

**`api/submit_guess.php`**
- 返回 `need_ai_action` 标志，提示前端下一个描述者是否是 AI
- 如果猜对了且下一个描述者是 AI，前端应触发 AI 描述

**`api/get_room_status.php`**
- 在玩家列表中包含 `is_ai` 字段
- 返回 `need_ai_action` 标志，提示前端是否需要触发 AI 行动
- 自动检测：如果当前描述者是 AI 且需要行动，设置标志

### 3. 前端修改

**`room.html`**

**新增功能：**
- 添加 "🤖 添加 AI 玩家" 按钮（仅房主可见）
- AI 玩家显示绿色 "AI" 徽章
- `triggerAIAction()` 函数：调用 `api/ai_action.php` 触发 AI 行动
- 自动检测并触发 AI 行动（通过轮询 `get_room_status.php`）

**修改的逻辑：**
- `startGame()`: 游戏开始后检查是否需要触发 AI 行动
- `sendDescription()`: 描述发送后检查是否需要触发 AI 猜测
- `submitGuess()`: 猜对后检查是否需要触发下一个 AI 描述
- `pollRoomStatus()`: 轮询时检查 `need_ai_action` 标志并触发 AI 行动

## AI 功能工作流程

### 场景 1: AI 作为第一个描述者

1. 游戏开始，系统随机选择描述者
2. 如果描述者是 AI，`start_game.php` 返回 `need_ai_action: true`
3. 前端收到响应后调用 `triggerAIAction()`
4. `ai_action.php` 检测到没有描述，调用 AI API 生成描述
5. 描述保存到数据库并发送到聊天

### 场景 2: 人类描述后，AI 猜测

1. 人类玩家发送描述
2. `send_description.php` 返回 `need_ai_guess: true`（如果有 AI 玩家）
3. 前端调用 `triggerAIAction()`
4. `ai_action.php` 检测到有描述，调用 AI API 生成猜测
5. 猜测发送到聊天，如果正确则处理得分和轮次切换

### 场景 3: 人类猜对后，下一个是 AI

1. 人类玩家猜对
2. `submit_guess.php` 切换到下一轮，返回 `need_ai_action: true`
3. 前端调用 `triggerAIAction()`
4. `ai_action.php` 检测到新的描述者（AI）且没有描述，生成描述

### 场景 4: 轮询检测

1. 前端每 2 秒轮询 `get_room_status.php`
2. 如果检测到 `need_ai_action: true`，前端调用 `triggerAIAction()`
3. 这确保即使错过了之前的触发，AI 也能正常行动

## AI API 集成

**API 提供商**: v3.cm API
**模型**: glm-4-flash
**API Key**: `sk-TMNZIXGjpnjiW9fX52Dd9e1272444eDd87105bD9B677037b`
**端点**: `https://api.v3.cm/v1/chat/completions`

**描述生成提示词**:
```
你正在玩一个猜词游戏。你需要描述词语「{word}」，但不能直接说出这个词或包含这个词的字。请用简洁的语言描述，不超过50字。
```

**猜测生成提示词**:
```
你正在玩一个猜词游戏。描述者说：「{description}」。请直接猜一个词语，只回答词语本身，不要解释。
```

## 部署步骤

### 选项 1: 使用部署脚本（推荐）

```bash
cd /home/fame/.openclaw/workspace/charade2
./deploy.sh
```

**注意**: 需要先配置 SSH 密钥访问服务器

### 选项 2: 手动部署

1. **运行数据库迁移**:
   ```bash
   mysql -u charade -p'Charade@2026!' charade2 < migration_add_is_ai.sql
   ```

2. **同步代码文件**:
   ```bash
   rsync -avz --exclude='.git' --exclude='node_modules' --exclude='dist' ./ root@217.69.4.85:/var/www/charade2/
   ```

   或使用 SCP:
   ```bash
   scp -r api/*.php root@217.69.4.85:/var/www/charade2/api/
   scp room.html root@217.69.4.85:/var/www/charade2/
   scp database.sql root@217.69.4.85:/var/www/charade2/
   scp migration_add_is_ai.sql root@217.69.4.85:/var/www/charade2/
   ```

## 测试步骤

1. 访问游戏首页，创建房间
2. 点击 "🤖 添加 AI 玩家" 按钮
3. 观察玩家列表中显示的 AI 徽章
4. 点击 "开始游戏"
5. 观察 AI 自动进行描述或猜测
6. 测试各种场景：
   - AI 作为第一个描述者
   - 人类描述后，AI 猜测
   - 人类猜对后，AI 作为下一个描述者

## 故障排查

**问题**: AI 不自动行动
**解决**: 
1. 检查浏览器控制台是否有错误
2. 检查 `get_room_status.php` 返回的 `need_ai_action` 标志
3. 检查 `api/ai_action.php` 的响应
4. 确认 AI API 调用成功（检查网络请求）

**问题**: 数据库字段不存在
**解决**: 
1. 确认已运行数据库迁移脚本
2. 手动检查数据库：
   ```sql
   SHOW COLUMNS FROM players LIKE 'is_ai';
   ```

**问题**: AI 描述包含词语本身
**解决**: 
1. 代码已实现自动替换（用 `***` 替换词语）
2. 如果仍然出现，可能需要改进提示词

## 未来改进

1. **AI 难度等级**: 根据房间设置调整 AI 的智能程度
2. **AI 个性**: 为不同 AI 玩家设置不同的性格和描述风格
3. **AI 学习**: 让 AI 从历史游戏中学习更好的描述策略
4. **多语言支持**: 支持其他语言的词语和描述
5. **AI 配置**: 允许玩家自定义 AI 的行为参数