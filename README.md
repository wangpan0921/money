# 公众号 icey66wang · 小应用集

> 一个人 + 一个 Agent，在这间小工坊里做的小东西。每个格子是一个能用的小应用。

这是一个纯静态（HTML/CSS/原生 JS）+ 少量 PHP 的小应用合集，部署在腾讯云函数 SCF 上，访问地址 <https://icey.wang/>。**没有构建步骤、没有包管理器、没有框架。**

## 应用列表

| 应用 | 路径 | 说明 |
| --- | --- | --- |
| 💰 今年挣了多少钱 | [`apps/income/`](apps/income/) | 中国个税计算器。支持累计预扣预缴、专项附加扣除、年终奖最优计税、RSU/期权/ESPP。纯前端，数据不上传。 |
| 🔐 极简密码管理器 | [`apps/ypwd/`](apps/ypwd/) | Android 端小密码管理器的 APK 下载页（APK 在七牛云 dl.icey.wang）。 |
| 🔁 Kiro Agent 自动重试脚本 | [`apps/kiro-retry/`](apps/kiro-retry/) | `kiro-cli chat` 的非交互式包装脚本，出错自动重试，可在线查看与下载。 |
| 🕐 极简悬浮时钟 | [`apps/floating-clock/`](apps/floating-clock/) | Android 带秒悬浮时钟，支持自由拖动、位置微调和贴顶显示。 |

主页 [`index.html`](index.html) 是这些应用的导航入口。

## 目录结构

```
.
├── index.html              # 主页:应用导航
├── js/tracker.js           # 共用埋点客户端
├── api/                    # 共用埋点后端 (PHP → 飞书多维表格)
│   ├── feishu.php          # 飞书多维表格读写
│   └── track.php           # 埋点写入入口(带事件白名单)
├── scf_bootstrap           # 云函数启动入口 (php -S)
├── router.php              # php -S 路由
├── apps/                   # 各小应用
└── .github/workflows/      # 推 main 自动部署到腾讯云函数
```

## 本地运行

纯静态部分，用任意静态服务器即可：

```bash
python3 -m http.server 8000
# 浏览器打开 http://localhost:8000/
```

需要测试埋点等 PHP 接口时：

```bash
export FEISHU_APP_ID=... FEISHU_APP_SECRET=...   # 飞书自建应用凭据，不要写进代码
php -S localhost:8000 router.php
```

## 部署

推送到 `main` 分支会触发 GitHub Actions（[`.github/workflows/deploy.yml`](.github/workflows/deploy.yml)），把代码打包后更新到腾讯云函数 `money`（ap-beijing）。文档等不会上线。部署密钥存放在仓库 Secrets（`TENCENTCLOUD_SECRET_ID` / `TENCENTCLOUD_SECRET_KEY`）。APK 大文件放在七牛云 `dl.icey.wang`。

## 给 Agent 的说明

如果你是来这里改代码的 AI Agent，请先读 [AGENT.md](AGENT.md)（Claude 用户见 [CLAUDE.md](CLAUDE.md)），里面有工程约定、红线和部署细节。

## 注意

- **不要提交真实凭据。** 飞书凭据只放在云函数环境变量里。
- 埋点只记录粗粒度统计（事件类型、城市/国家、浏览器名+主版本、来源页），外加一个随机匿名访客 ID（首次访问时在浏览器 localStorage `vid-v1` 中生成，不含设备信息），用来统计回访和单个访客的行为路径。不记录 IP。
