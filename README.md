# 微信公众号文章转 PDF（PHP）

将公开的微信公众号文章整理并排版为 PDF，方便保存、阅读和转换。脚本使用 PHP 内置的 cURL、DOM 扩展获取和解析文章，再通过 Google Chrome/Chromium 的无头打印功能生成 PDF；无需 Composer，也无需安装 PHP 库。

### 适用于电子书阅读器

生成的 PDF 可用于阅星曈 X4 等系列电子书阅读器。将公众号文章制作为 PDF 后，再使用设备支持的转换方式转换或导入，即可在电子书上阅读。PDF 会尽量保留原文的页面样式和内容结构，包括标题、正文、章节、引用、代码、表格与图片，让阅读体验更接近公众号原文。

页面采用适合阅读的纵向排版：480 × 800 pt 页面、居中标题和原文链接，并保留章节标题、正文、引用块、代码块、表格及图片。命令行传入的标题会用作 PDF 页面标题和默认文件名。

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
