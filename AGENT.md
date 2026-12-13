# AGENT.md

写给在本仓库里干活的编码 Agent。先读这份，再动手。

## 这是什么项目

「公众号 icey66wang」—— 一个人 + 一个 Agent 一起做的小应用合集，部署在腾讯云函数 SCF（Web 函数，PHP 8.0，地域 ap-beijing）上，主站域名 `icey.wang`。

- 站点根是 `index.html`，一个纯静态的应用导航页。
- 每个小应用在 `apps/<name>/` 下，彼此独立。
- `api/` 是共用的轻量埋点后端（PHP），数据写入飞书多维表格「6.1数据库」。
- APK 大文件放在七牛云 `https://dl.icey.wang/`（floating-clock 除外，见下）。
- 没有构建步骤、没有包管理器、没有框架。纯 HTML/CSS/原生 JS + 少量 PHP。

## 目录结构

```
.
├── index.html              # 主页:应用导航卡片 + 埋点
├── js/tracker.js           # 共用埋点客户端 (window.Tracker.track)
├── api/                    # 共用埋点后端 (PHP)
│   ├── feishu.php          # 飞书多维表格读写;凭据只读环境变量 FEISHU_APP_ID / FEISHU_APP_SECRET
│   └── track.php           # POST 埋点写入入口,带 event_type 白名单
├── scf_bootstrap           # 云函数启动入口:php -S 0.0.0.0:9000 (必须 LF + 755)
├── router.php              # php -S 路由:代替 .htaccess (404、目录补斜杠、.apk/.sh 的 MIME)
├── apps/
│   ├── income/             # 中国个税计算器(纯前端)
│   ├── ypwd/               # Android 密码管理器 APK 下载页 (APK 在七牛云)
│   ├── video-helper/       # 视频助手 APK 下载页 (APK 在七牛云)
│   ├── kiro-retry/         # kiro-cli 自动重试脚本的展示/下载页
│   └── floating-clock/     # Android 悬浮时钟 APK 下载页
└── .github/workflows/deploy.yml  # 推 main 自动部署到腾讯云函数 (调用 .github/scripts/deploy_scf.py)
```

## 各应用速览

- **income**(`apps/income/`):中国个税计算器。累计预扣预缴、专项附加扣除、年终奖最优计税、RSU/期权/ESPP。纯前端,数据不上传。逻辑在 `app.js` / `tax.js` / `stock.js`。
- **ypwd**(`apps/ypwd/`):Android 小密码管理器的 APK 下载页。APK 在 `https://dl.icey.wang/YPwd.apk`,点击下载打点 `ypwd_download`。`website/` 是辅助资料,不上线。
- **kiro-retry**(`apps/kiro-retry/`):`kiro-agent-retry.sh` 的在线查看 + 下载页。`router.php` 把 `.sh` 以 `text/plain` 内联返回(`.htaccess` 只对旧的 Apache 主机有效,不会打包上线)。
- **floating-clock**(`apps/floating-clock/`):Android 带秒悬浮时钟下载页。Android 14 小米浏览器会把 `.apk` 交给应用商店并可能卡住，因此主入口分发“外层 ZIP 内含完整 APK”的安装包，通过固定 commit 的 jsDelivr CDN 下载；用户解压后安装 APK。

## 约定与红线

- **不要把凭据写进代码**。飞书 App ID / Secret 只放在云函数的环境变量里;腾讯云部署密钥只放在 GitHub Secrets 里。
- **保持零依赖**。不要引入框架、打包器、npm。改前端就改原生 HTML/CSS/JS。
- **新增埋点事件**必须同步更新 `api/track.php` 里的 `$allowed` 白名单,否则后端会 400 拒收。
- **风格**:界面文案用简体中文;深色主题 CSS 变量定义在各页面 `:root`(参考 `index.html`)。代码注释也用中文,跟现有风格保持一致。
- 时间统一按北京时间(`scf_bootstrap` 里 `TZ=Asia/Shanghai`;写飞书日期列用毫秒时间戳)。
- floating-clock 的 APK 仍放在仓库里由云函数下发:icey-floating-clock 的发版脚本会改写 `index.html` 并检查 `.htaccess`/`.apk.zip`,这两样只为兼容该脚本保留。

## 本地预览

纯静态部分直接用任意静态服务器即可:

```bash
python3 -m http.server 8000
# 打开 http://localhost:8000/
```

要测 PHP 接口:设置环境变量 `FEISHU_APP_ID` / `FEISHU_APP_SECRET` 后运行 `php -S localhost:8000 router.php`(需要 curl 或 openssl 扩展)。测试写入的飞书记录记得删掉。

## 部署

推到 `main` 分支即触发 `.github/workflows/deploy.yml`:把入库文件打成 zip,调用 `UpdateFunctionCode` 整包替换云函数 `money` 的代码。

- `doc/**`、`**.md`、`apps/ypwd/website/**`、`.htaccess`、`*.apk.zip` **不会**打包上线。
- 改文档不会触发部署;改页面/JS/PHP 才会。
- 部署密钥放在 GitHub 仓库 Secrets:`TENCENTCLOUD_SECRET_ID` / `TENCENTCLOUD_SECRET_KEY`(只有该函数权限的 CAM 子账号)。
- 云函数的环境变量、内存、超时、自定义域名只在控制台改,部署脚本不会动。

## 改动检查清单

提交前确认:

1. 没有把任何真实凭据加进暂存区。
2. 新埋点事件已加进 `track.php` 的白名单。
3. 纯静态改动在浏览器里点过一遍,没有控制台报错。
4. 文案中文、深色主题风格与现有页面一致。
