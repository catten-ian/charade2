import { useState, useRef, useEffect } from 'react'
import './App.css'

// ─── API ─────────────────────────────────────────────────────────
const CHATBOT_API = 'http://217.69.4.85/charade/chatbot_api.php'

interface ChatMessage {
  id: string
  role: 'me' | 'ai' | 'system'
  text: string
  time: string
}

async function apiLogin(username: string, password: string) {
  const fd = new FormData()
  fd.append('username', username)
  fd.append('password', password)
  const r = await fetch(`${CHATBOT_API}?action=login`, { method: 'POST', body: fd })
  return r.json()
}

async function apiRegister(username: string, password: string) {
  const fd = new FormData()
  fd.append('username', username)
  fd.append('password', password)
  const r = await fetch(`${CHATBOT_API}?action=register`, { method: 'POST', body: fd })
  return r.json()
}

async function apiGetAiGuess(description: string, username: string): Promise<string> {
  const fd = new FormData()
  fd.append('description', description)
  fd.append('username', username)
  const r = await fetch(CHATBOT_API, { method: 'POST', body: fd })
  const data = await r.json()
  return (data.guess || data.response || data.answer || data.text || '') as string
}

// ─── Word list ───────────────────────────────────────────────────
const WORDS = [
  '猫', '狗', '苹果', '书', '电脑', '星星', '月亮', '太阳', '雨伞', '汽车',
  '飞机', '火车', '蛋糕', '冰淇淋', '音乐', '跳舞', '跑步', '游泳', '足球', '篮球',
  '医生', '老师', '警察', '消防员', '厨师', '护士', '歌手', '画家', '宇航员', '科学家',
  '长城', '故宫', '西湖', '黄山', '长江', '黄河', '天安门', '王府井', '东方明珠', '兵马俑',
  '春节', '中秋', '端午', '清明', '元宵', '国庆', '儿童节', '劳动节', '教师节', '万圣节',
  '自行车', '地铁', '公交', '轮船', '巴士', '飞机场', '火车站', '摩托车', '出租车', '码头',
]

function pick4(): string[] {
  const shuffled = [...WORDS].sort(() => Math.random() - 0.5)
  return shuffled.slice(0, 4)
}

function uid() {
  return Math.random().toString(36).slice(2)
}

function now() {
  return new Date().toLocaleTimeString('zh-CN', { hour: '2-digit', minute: '2-digit' })
}

// ─── Phase types ─────────────────────────────────────────────────
type Phase =
  | 'login'       // 登录/注册
  | 'roleSelect'  // 选择角色
  | 'wordSelect'  // 描述者选词
  | 'chatting'    // 聊天游戏
  | 'result'      // 结果

type Role = 'describer' | 'guesser'
type GameStep = 'waiting-word' | 'waiting-desc' | 'desc-sent' | 'guess-sent' | 'done'

// ─── App ─────────────────────────────────────────────────────────
export default function App() {
  const [phase, setPhase] = useState<Phase>('login')
  const [username, setUsername] = useState('')
  const [password, setPassword] = useState('')
  const [isRegister, setIsRegister] = useState(false)
  const [loginError, setLoginError] = useState('')
  const [loginLoading, setLoginLoading] = useState(false)

  const [role, setRole] = useState<Role>('describer')
  const [words, setWords] = useState<string[]>([])
  const [chosenWord, setChosenWord] = useState('')
  const [targetWord, setTargetWord] = useState('') // guesser's target word (same as chosen)
  const [messages, setMessages] = useState<ChatMessage[]>([])
  const [inputText, setInputText] = useState('')
  const [guessText, setGuessText] = useState('')
  const [step, setStep] = useState<GameStep>('waiting-word')
  const [aiThinking, setAiThinking] = useState(false)
  const [correct, setCorrect] = useState(false)
  const [round, setRound] = useState(1)
  const [myScore, setMyScore] = useState(0)
  const [aiScore, setAiScore] = useState(0)
  const [gameResult, setGameResult] = useState<'win' | 'lose' | 'draw' | null>(null)

  const chatEndRef = useRef<HTMLDivElement>(null)
  const inputRef = useRef<HTMLInputElement>(null)

  useEffect(() => {
    chatEndRef.current?.scrollIntoView({ behavior: 'smooth' })
  }, [messages])

  // ─── Login ────────────────────────────────────────────────────
  async function handleAuth() {
    if (!username.trim() || !password.trim()) {
      setLoginError('请输入用户名和密码')
      return
    }
    setLoginLoading(true)
    setLoginError('')
    try {
      const res = isRegister
        ? await apiRegister(username.trim(), password)
        : await apiLogin(username.trim(), password)
      if (res.ok !== false) {
        localStorage.setItem('charade_username', username.trim())
        setPhase('roleSelect')
      } else {
        setLoginError(res.err || '操作失败，请重试')
      }
    } catch {
      setLoginError('网络错误，请检查网络后重试')
    }
    setLoginLoading(false)
  }

  // ─── Start round ──────────────────────────────────────────────
  function startRound(selectedRole: Role) {
    setRole(selectedRole)
    setWords(pick4())
    setChosenWord('')
    setTargetWord('')
    setMessages([])
    setInputText('')
    setGuessText('')
    setCorrect(false)
    
    setAiThinking(false)
    setGameResult(null)
    if (selectedRole === 'describer') {
      setStep('waiting-word')
      setPhase('wordSelect')
    } else {
      setStep('waiting-desc')
      setPhase('chatting')
      // AI will send the description after a short delay
      startAiDescription()
    }
  }

  // ─── AI starts describing ──────────────────────────────────────
  function startAiDescription() {
    // pick a random word for AI to describe
    const word = words[Math.floor(Math.random() * words.length)] || WORDS[0]
    setTargetWord(word)

    // system message showing the word
    const sysMsg: ChatMessage = {
      id: uid(),
      role: 'system',
      text: `本轮要猜的词是：**${word}**`,
      time: now(),
    }
    setMessages(prev => [...prev, sysMsg])
    setStep('waiting-desc')

    // simulate AI thinking then sending a description
    setTimeout(() => {
      const descriptions = getDescriptions(word)
      const desc = descriptions[Math.floor(Math.random() * descriptions.length)]
      const aiMsg: ChatMessage = {
        id: uid(),
        role: 'ai',
        text: desc,
        time: now(),
      }
      setMessages(prev => [...prev, aiMsg])
      setStep('desc-sent')

      // auto-call AI guess API
      handleAiGuess(desc)
    }, 1500)
  }

  function getDescriptions(word: string): string[] {
    const map: Record<string, string[]> = {
      '猫': ['四条腿，喜欢抓老鼠，会喵喵叫，喜欢晒太阳和睡觉。', '毛茸茸的，爪子很软，爱抓沙发，爱吃鱼。'],
      '狗': ['人类最忠诚的朋友，会看家，会摇尾巴，喜欢啃骨头。', '忠诚的动物，会汪汪叫，爱舔人脸，喜欢户外跑。'],
      '苹果': ['红红的圆圆的，咬一口脆脆甜甜的，长在树上。', '水果的一种，可以直接吃，也可以做苹果酱。'],
      '书': ['有很多页，上面有文字和图片，可以学到很多知识。', '用来阅读的，里面有很多字，可以捧在手里看。'],
      '月亮': ['晚上出来，有时候圆有时候弯，会发光，照亮夜晚。', '天上挂着的那一个，每晚形状都不一样。'],
      '太阳': ['白天出来，暖洋洋的，给我们阳光，让植物生长。', '天上那个发光发热的圆球，很亮很亮。'],
      '飞机': ['在天上飞，能带我们去很远的地方，有翅膀但不用扇。', '一种交通工具，飞得非常高，噪音很大。'],
      '医生': ['穿白大褂，给人看病，会让你张开嘴说"啊"。', '在医院工作，帮助病人恢复健康的人。'],
      '老师': ['在教室里教我们知识，批改作业，有时很温柔有时很严厉。', '传授知识的人，在黑板上写字的人。'],
      '春节': ['中国最重要的传统节日，要放鞭炮、贴春联、吃年夜饭。', '每年一次，大人给小孩发红包的那天。'],
    }
    return map[word] || [`这是一个关于"${word}"的词，请你根据这个词描述一下它的特征。`]
  }

  // ─── Submit description (describer) ──────────────────────────
  async function handleSendDescription() {
    const text = inputText.trim()
    if (!text) return

    const msg: ChatMessage = { id: uid(), role: 'me', text, time: now() }
    setMessages(prev => [...prev, msg])
    setInputText('')
    setStep('desc-sent')

    // tell guesser the word (system message, only shown to describer side)
    if (!chosenWord) return
    const sysMsg: ChatMessage = {
      id: uid(), role: 'system',
      text: `你描述的词是：**${chosenWord}**（这个词只有你知道哦 🎉）`,
      time: now(),
    }
    setMessages(prev => [...prev, sysMsg])

    // auto-call AI guess API
    setAiThinking(true)
    try {
      const guess = await apiGetAiGuess(text, username)
      setAiThinking(false)
      if (guess) {
        const aiMsg: ChatMessage = { id: uid(), role: 'ai', text: guess, time: now() }
        setMessages(prev => [...prev, aiMsg])

        // judge
        const isCorrect = guess.includes(chosenWord) || chosenWord.includes(guess)
        if (isCorrect) {
          setCorrect(true)
          setAiScore(s => s + 10)
          setStep('done')
          setTimeout(() => {
            const resultMsg: ChatMessage = {
              id: uid(), role: 'system',
              text: '🎉 AI 猜对了！+10分',
              time: now(),
            }
            setMessages(prev => [...prev, resultMsg])
          }, 600)
        } else {
          const resultMsg: ChatMessage = {
            id: uid(), role: 'system',
            text: `🤖 AI 猜测是：${guess} —— 不对哦，继续描述！`,
            time: now(),
          }
          setMessages(prev => [...prev, resultMsg])
          
        }
      }
    } catch {
      setAiThinking(false)
    }
  }

  // ─── Submit guess (guesser) ───────────────────────────────────
  async function handleSendGuess() {
    const text = guessText.trim()
    if (!text) return

    const msg: ChatMessage = { id: uid(), role: 'me', text, time: now() }
    setMessages(prev => [...prev, msg])
    setGuessText('')
    setStep('guess-sent')

    const isCorrect = text === targetWord || targetWord.includes(text) || text.includes(targetWord)
    if (isCorrect) {
      setCorrect(true)
      setMyScore(s => s + 10)
      setStep('done')
      const sysMsg: ChatMessage = {
        id: uid(), role: 'system',
        text: `🎉 回答正确！答案就是 **${targetWord}**！+10分`,
        time: now(),
      }
      setTimeout(() => {
        setMessages(prev => [...prev, sysMsg])
      }, 400)
    } else {
      
      const sysMsg: ChatMessage = {
        id: uid(), role: 'system',
        text: `❌ 不对哦，再想想！提示：这个词跟"${text}"不太一样哦～`,
        time: now(),
      }
      setMessages(prev => [...prev, sysMsg])
      // allow another guess
      setTimeout(() => {
        setStep('desc-sent')
        
      }, 500)
    }
  }

  // ─── AI guesses (describer watches AI guess) ──────────────────
  async function handleAiGuess(description: string) {
    setAiThinking(true)
    try {
      const guess = await apiGetAiGuess(description, username)
      setAiThinking(false)
      if (!guess) return

      const aiMsg: ChatMessage = { id: uid(), role: 'ai', text: guess, time: now() }
      setMessages(prev => [...prev, aiMsg])

      const isCorrect = guess.includes(chosenWord) || chosenWord.includes(guess)
      if (isCorrect) {
        setCorrect(true)
        setAiScore(s => s + 10)
        setStep('done')
        setTimeout(() => {
          const sysMsg: ChatMessage = {
            id: uid(), role: 'system',
            text: `🎉 AI 猜对了！答案是 **${chosenWord}**！AI +10分`,
            time: now(),
          }
          setMessages(prev => [...prev, sysMsg])
        }, 600)
      } else {
        const sysMsg: ChatMessage = {
          id: uid(), role: 'system',
          text: `🤖 AI 猜测是：${guess} —— 不对，继续描述！`,
          time: now(),
        }
        setMessages(prev => [...prev, sysMsg])
        
        setStep('desc-sent')
        setTimeout(() => inputRef.current?.focus(), 100)
      }
    } catch {
      setAiThinking(false)
    }
  }

  // ─── End round → result ────────────────────────────────────────
  function handleShowResult() {
    if (myScore > aiScore) setGameResult('win')
    else if (myScore < aiScore) setGameResult('lose')
    else setGameResult('draw')
    setPhase('result')
  }

  function handleNextRound() {
    setRound(r => r + 1)
    setCorrect(false)
    
    setGameResult(null)
    setMessages([])
    setInputText('')
    setGuessText('')
    setAiThinking(false)
    const nextRole: Role = role === 'describer' ? 'guesser' : 'describer'
    setRole(nextRole)
    setWords(pick4())
    setChosenWord('')
    setTargetWord('')
    if (nextRole === 'describer') {
      setStep('waiting-word')
      setPhase('wordSelect')
    } else {
      setStep('waiting-desc')
      setPhase('chatting')
      startAiDescription()
    }
  }

  function handleLogout() {
    localStorage.removeItem('charade_username')
    setUsername('')
    setPassword('')
    setPhase('login')
    setMyScore(0)
    setAiScore(0)
    setRound(1)
  }

  // ─── Render ───────────────────────────────────────────────────
  return (
    <div className="app-root">

      {/* ── LOGIN ──────────────────────────────────────────────── */}
      {phase === 'login' && (
        <div className="screen-center">
          <div className="card">
            <div className="card-icon">🎯</div>
            <h1 className="card-title">我猜</h1>
            <p className="card-subtitle">和 AI 来一局聊天式猜词</p>

            <div className="tab-row">
              <button
                className={`tab ${!isRegister ? 'tab-active' : ''}`}
                onClick={() => { setIsRegister(false); setLoginError('') }}
              >
                登录
              </button>
              <button
                className={`tab ${isRegister ? 'tab-active' : ''}`}
                onClick={() => { setIsRegister(true); setLoginError('') }}
              >
                注册
              </button>
            </div>

            <input
              className="input"
              type="text"
              placeholder="用户名"
              value={username}
              onChange={e => setUsername(e.target.value)}
              onKeyDown={e => e.key === 'Enter' && handleAuth()}
              autoComplete="username"
            />
            <input
              className="input"
              type="password"
              placeholder="密码"
              value={password}
              onChange={e => setPassword(e.target.value)}
              onKeyDown={e => e.key === 'Enter' && handleAuth()}
              autoComplete={isRegister ? 'new-password' : 'current-password'}
            />

            {loginError && <p className="error-msg">{loginError}</p>}

            <button className="btn-primary" onClick={handleAuth} disabled={loginLoading}>
              {loginLoading ? '处理中…' : isRegister ? '注册并开始' : '登录'}
            </button>

            <button className="btn-ghost" onClick={() => {
              localStorage.setItem('charade_username', '游客' + Math.floor(Math.random() * 900 + 100))
              setPhase('roleSelect')
            }}>
              游客模式（不保存记录）
            </button>
          </div>
        </div>
      )}

      {/* ── ROLE SELECT ────────────────────────────────────────── */}
      {phase === 'roleSelect' && (
        <div className="screen-center">
          <div className="card">
            <div className="card-icon">👋</div>
            <h1 className="card-title">欢迎，{username || '玩家'}！</h1>
            <p className="card-subtitle">选择你的角色开始游戏</p>

            <div className="role-cards">
              <button className="role-card" onClick={() => startRound('describer')}>
                <span className="role-emoji">🖊️</span>
                <span className="role-name">描述者</span>
                <span className="role-desc">看到词，打字描述<br/>让 AI 猜到</span>
              </button>
              <button className="role-card" onClick={() => startRound('guesser')}>
                <span className="role-emoji">🧠</span>
                <span className="role-name">猜测者</span>
                <span className="role-desc">看 AI 的描述<br/>输入你猜的词</span>
              </button>
            </div>

            <div className="score-row">
              <span className="score-badge">我的分数：<b>{myScore}</b></span>
              <span className="score-badge ai">AI 分数：<b>{aiScore}</b></span>
              <span className="score-badge">回合：<b>{round}</b></span>
            </div>

            <button className="btn-ghost" onClick={handleLogout}>退出登录</button>
          </div>
        </div>
      )}

      {/* ── WORD SELECT (describer) ────────────────────────────── */}
      {phase === 'wordSelect' && (
        <div className="screen-center">
          <div className="card words-card">
            <div className="words-header">
              <div className="round-tag">第 {round} 回合</div>
              <div className="role-badge">
                {role === 'describer' ? '🖊️ 描述者' : '🧠 猜测者'}
              </div>
            </div>
            <h2 className="card-title">选一个词来描述</h2>
            <p className="card-subtitle">选好后，在聊天里打字描述这个词</p>

            <div className="words-grid">
              {words.map((w, i) => (
                <button
                  key={i}
                  className={`word-btn ${chosenWord === w ? 'word-btn-active' : ''}`}
                  onClick={() => {
                    setChosenWord(w)
                    const sysMsg: ChatMessage = {
                      id: uid(), role: 'system',
                      text: `你选择描述的词是：**${w}**（这个词只有你知道哦 🎉）`,
                      time: now(),
                    }
                    setMessages([sysMsg])
                    setStep('desc-sent')
                    setPhase('chatting')
                    setTimeout(() => inputRef.current?.focus(), 100)
                  }}
                >
                  {w}
                </button>
              ))}
            </div>

            <button className="btn-ghost" onClick={() => setPhase('roleSelect')}>
              ← 返回选角色
            </button>
          </div>
        </div>
      )}

      {/* ── CHATTING ───────────────────────────────────────────── */}
      {phase === 'chatting' && (
        <div className="chat-root">
          {/* Header */}
          <div className="chat-header">
            <div className="chat-header-left">
              <button className="back-btn" onClick={() => setPhase('roleSelect')}>←</button>
              <div>
                <div className="chat-header-title">
                  {role === 'describer'
                    ? `描述词：${chosenWord}`
                    : `本轮词：${targetWord ? '?' : '等待中...'}`}
                </div>
                <div className="chat-header-sub">
                  {role === 'describer' ? '🖊️ 你描述，AI 来猜' : '🧠 看描述，猜出词语'}
                </div>
              </div>
            </div>
            <div className="chat-scores">
              <span className="score-mini">{myScore}分</span>
              <span className="score-sep">|</span>
              <span className="score-mini ai">AI {aiScore}分</span>
            </div>
          </div>

          {/* Messages */}
          <div className="chat-messages">
            {messages.map(msg => (
              <div key={msg.id} className={`msg-row msg-${msg.role}`}>
                {msg.role === 'ai' && <span className="msg-avatar">🤖</span>}
                {msg.role === 'me' && <span className="msg-avatar">😀</span>}
                <div className={`msg-bubble msg-bubble-${msg.role}`}>
                  <span dangerouslySetInnerHTML={{
                    __html: msg.text.replace(/\*\*(.+?)\*\*/g, '<b>$1</b>')
                  }} />
                </div>
              </div>
            ))}

            {aiThinking && (
              <div className="msg-row msg-ai">
                <span className="msg-avatar">🤖</span>
                <div className="msg-bubble msg-bubble-ai thinking">
                  <span className="thinking-dot" />
                  <span className="thinking-dot" />
                  <span className="thinking-dot" />
                </div>
              </div>
            )}

            {correct && !aiThinking && messages.length > 0 && (
              <div className="correct-banner">
                🎉 正确！
              </div>
            )}

            <div ref={chatEndRef} />
          </div>

          {/* Input area (describer) */}
          {role === 'describer' && step !== 'done' && (
            <div className="chat-input-area">
              <input
                ref={inputRef}
                className="chat-input"
                placeholder="输入你对这个词的描述…"
                value={inputText}
                onChange={e => setInputText(e.target.value)}
                onKeyDown={e => e.key === 'Enter' && handleSendDescription()}
              />
              <button
                className="send-btn"
                onClick={handleSendDescription}
                disabled={!inputText.trim() || aiThinking}
              >
                发送
              </button>
            </div>
          )}

          {/* Input area (guesser) */}
          {role === 'guesser' && step !== 'done' && (
            <div className="chat-input-area">
              <input
                ref={inputRef}
                className="chat-input"
                placeholder="输入你猜的词…"
                value={guessText}
                onChange={e => setGuessText(e.target.value)}
                onKeyDown={e => e.key === 'Enter' && handleSendGuess()}
              />
              <button
                className="send-btn guess"
                onClick={handleSendGuess}
                disabled={!guessText.trim()}
              >
                猜！
              </button>
            </div>
          )}

          {/* Done state */}
          {step === 'done' && (
            <div className="chat-input-area done-area">
              <button className="btn-primary done-btn" onClick={handleShowResult}>
                查看结果 →
              </button>
            </div>
          )}
        </div>
      )}

      {/* ── RESULT ─────────────────────────────────────────────── */}
      {phase === 'result' && (
        <div className="screen-center">
          <div className="card result-card">
            <div className="result-emoji">
              {gameResult === 'win' ? '🏆' : gameResult === 'lose' ? '😅' : '🤝'}
            </div>
            <h2 className="result-title">
              {gameResult === 'win' ? '你赢了！' : gameResult === 'lose' ? 'AI 获胜' : '平局'}
            </h2>
            <p className="result-sub">第 {round} 回合结束</p>

            <div className="result-scores">
              <div className="result-score">
                <span className="result-score-label">{username || '我'}</span>
                <span className="result-score-num">{myScore} 分</span>
              </div>
              <div className="result-score-sep">vs</div>
              <div className="result-score">
                <span className="result-score-label">AI</span>
                <span className="result-score-num ai">{aiScore} 分</span>
              </div>
            </div>

            <div className="result-detail">
              {gameResult === 'win'
                ? '干得漂亮！你的描述让AI成功猜到了！'
                : gameResult === 'lose'
                ? 'AI 技高一筹！下一轮加油！'
                : '势均力敌！'}
            </div>

            <button className="btn-primary" onClick={handleNextRound}>
              下一回合 ↻
            </button>
            <button className="btn-ghost" onClick={() => setPhase('roleSelect')}>
              重新选角色
            </button>
          </div>
        </div>
      )}
    </div>
  )
}
