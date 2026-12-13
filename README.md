# MoFlow-Admin

[MoFlow 墨流](https://github.com/WoamHuman/MoFlow) 的**后台皮肤**独立仓库。与前台同一套纸墨配色，重做了撰写页、文章列表和仪表盘。内容就是 Typecho 站点根目录下的 `admin/`：整目录替换，没有别的文件。

- 前台主题、安装说明与完整改动记录：[WoamHuman/MoFlow](https://github.com/WoamHuman/MoFlow)
- 演示站：<https://demo.baicat.me>
- 后台演示：<https://demo.baicat.me/admin/>，账号 `guest` / `moflow-guest`（贡献者权限：仪表盘、文章列表、撰写页都能看，改不了别人的文章与站点设置）
- 版本：2.9.18（基于 BooAdmin 1.3.8 改写）

<p>
  <a href="docs/preview-light.md"><img src="docs/assets/btn-light.svg" alt="浅色展示"></a>
  <a href="docs/preview-dark.md"><img src="docs/assets/btn-dark.svg" alt="深色展示"></a>
</p>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/admin-editor-dark-desktop.jpg">
  <source media="(prefers-color-scheme: light)" srcset="docs/screenshots/admin-editor-desktop.jpg">
  <img alt="后台撰写页，随系统深浅色切换" src="docs/screenshots/admin-editor-desktop.jpg">
</picture>

## 特性

<details>
<summary>完整功能清单</summary>

- **zen 全屏写作**：`Ctrl+J` 或工具栏最右一格，`Esc` 逐层退出（先关弹层，再退全屏）。
- 正文随内容自动增高，也可拖右下角抓手；高度在切换预览、进出全屏后保留。
- 撰写 / 预览同页切换，操作条吸顶，窄屏无横向滚动。
- 仪表盘：统计卡片 + 趋势柱状图 + 分类分布环（ECharts），手机上同样可读。
- 文章 / 独立页列表：表格与卡片两种视图，行内「编辑 / 查看」走中性文字色，hover 才上强调；窄屏自动切卡片，不出现横向滚动。
- 评论页保留语义色：编辑绿、回复黄、删除中性、标为垃圾橙。

</details>

zen 全屏写作模式：

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/admin-zen-dark-desktop.jpg">
  <source media="(prefers-color-scheme: light)" srcset="docs/screenshots/admin-zen-desktop.jpg">
  <img alt="zen 全屏写作，随系统深浅色切换" src="docs/screenshots/admin-zen-desktop.jpg">
</picture>

## 安装

```bash
# 在站点根目录，先备份
mv admin admin.orig
# 再把本仓库的 admin/ 复制到站点根目录
```

只适用于 **Typecho 1.3.0**。皮肤是整目录替换，升级 Typecho 核心或安装依赖 `admin/` 的插件时，需要把改动重新合并到新的 `admin/`，不要直接覆盖。

## 上游与许可

- 基于 [little-gt/BooAdmin](https://github.com/little-gt/BooAdmin) 1.3.8（GPL-3.0）改写，视觉体系、移动端布局、编辑器交互与列表组件均做过调整，仍属衍生作品。
- 整体按 **GPL-3.0** 分发，全文见 [LICENSE](LICENSE)。
- `admin/common.php` 中：`BOOADMIN_VERSION` 保留上游 `1.3.8` 作为合并基线；`MOFLOW_ADMIN_VERSION` 为本项目版本，用于界面显示与静态资源 `?v=`。

## 外部资源

后台需要 `cdn.garfieldtom.cool`（Font Awesome 7.2.0、ECharts 5.5.0）、`cdn.jsdelivr.net`（KaTeX 0.16.38）与 `fonts.googleapis.com`。服务器访问不到时，把资源放本地并替换 `header.php`、`editor-js.php`、`preview.php` 里的地址前缀。

改动明细见主仓库的 [CHANGELOG](https://github.com/WoamHuman/MoFlow/blob/main/CHANGELOG.md)。
