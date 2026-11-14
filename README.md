# 微信公众号文章转 PDF（PHP）

使用 PHP 内置扩展（cURL、DOM）抓取并解析公开的微信公众号文章，再调用已安装的 Google Chrome/Chromium headless 打印为 PDF。不需要 Composer，也不需要安装 PHP 库。

页面沿用 Python 版的手机阅读排版：480 × 800 pt 页面、25 pt 居中标题、原文链接、21 pt 章节标题及浅灰分隔线、17 pt 正文、引用块、代码块、表格、图片和页脚。命令行传入的标题用作 PDF 页面标题和默认文件名。

## 使用

```sh
php wechat-to-pdf.php 'https://mp.weixin.qq.com/s/文章路径' '文章标题'
```

默认在当前目录生成 `文章标题.pdf`。也可以指定输出文件：

```sh
php wechat-to-pdf.php 'https://mp.weixin.qq.com/s/文章路径' '文章标题' './output.pdf'
```

输出路径中的非法文件名字符会替换成空格。仅支持公开的 `mp.weixin.qq.com` 文章链接。若 Chrome 不在常见路径，可设置：

```sh
CHROME_BIN='/浏览器/可执行文件路径' php wechat-to-pdf.php 'https://mp.weixin.qq.com/s/文章路径' '文章标题'
```

## 运行要求

- PHP CLI，启用 cURL 和 DOM 扩展
- Google Chrome 或 Chromium（支持 headless 与 `--print-to-pdf`）
- 中文字体（例如 macOS 的 Arial Unicode、PingFang SC）

原 Python 脚本 `wechat-to-pdf.py` 保留，可继续单独使用。
