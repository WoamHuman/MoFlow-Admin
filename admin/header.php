<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

/**
 * 样式层叠顺序是确定性的，不要调整：
 *   reset(preflight) → 组件层(style/light/dark) → utilities(tailwind.css)
 * preflight 必须在组件层之前，否则会覆盖 body/a/h1-h6 等基础规则；
 * utilities 必须最后，以保证工具类稳定覆盖组件类。
 * 两个 Tailwind 产物由 resources/v3/input-base.css 与 input.css 分别构建。
 */
$assetVersion = '?v=' . MOFLOW_ADMIN_VERSION;
// 皮肤单独用文件修改时间做缓存串：改 CSS 后浏览器立即拿到新版本
$moflowSkinVersion = '?v=' . MOFLOW_ADMIN_VERSION . '-m' . (int) @filemtime(__DIR__ . '/css/moflow-admin.css');

$header = '
<!--
  主题早期脚本：必须在 <body> 渲染前定下 data-theme。
  皮肤（moflow-admin.css）的深浅色完全由 <html data-theme> 决定，不再依赖
  BooAdmin dark.css 的 prefers-color-scheme 媒体查询（那里面有 29 条硬编码
  !important 色，CSS 变量覆盖管不到）。
  深浅色只有一份偏好：前台用 moflow-scheme，后台也读写这个键（moflow_admin_theme
  只是上一版的旧键，读一次做迁移）。默认值也必须和前台一致 —— 前台 header.php
  在没存过偏好时就是深色，后台若退回「跟随系统」，浅色系统上会出现
  「前台深色、进后台变浅色」的断裂。
-->
<script>
(function () {
    var KEY = "moflow_admin_theme"; // 旧键，只为迁移
    var FRONT = "moflow-scheme";    // 前后台共用
    function read(k) {
        try { return window.localStorage.getItem(k); } catch (e) { return null; }
    }
    var saved = read(FRONT);
    if (saved !== "light" && saved !== "dark") saved = read(KEY);
    var theme = (saved === "light" || saved === "dark") ? saved : "dark";
    document.documentElement.setAttribute("data-theme", theme);
    // 列表密度：同样在首帧前定下来，否则刷新时列表行高会跳一下
    var density = read("moflow_list_density");
    document.documentElement.setAttribute("data-density", density === "compact" ? "compact" : "comfortable");
    // 主题切换按钮：统一注入各页顶栏，避免逐页改模板
    document.addEventListener("DOMContentLoaded", function () {
        var header = document.querySelector("header.h-16");
        if (!header || document.querySelector(".moflow-theme-toggle")) return;
        var slot = header.querySelector(".space-x-4") || header.lastElementChild || header;
        var btn = document.createElement("button");
        btn.type = "button";
        btn.className = "moflow-theme-toggle";
        btn.title = "切换深色 / 浅色";
        btn.setAttribute("aria-label", "切换深色 / 浅色");
        btn.innerHTML = \'<i class="far fa-moon"></i><i class="far fa-sun"></i>\';
        // 深浅色切换 = 前台同款「墨染」圆形扩散（View Transition + clip-path）。
        // 不支持 / 减少动态偏好 / 动画进行中：退化成直接换色，切换期间冻结过渡，
        // 避免 WebKit 把 background-color: var(--x) 的过渡起点解析成白色闪一下。
        var vtSeq = 0;
        var vtActive = false;
        var reduceMotion = window.matchMedia ? window.matchMedia("(prefers-reduced-motion: reduce)") : null;
        function applyTheme(next) {
            document.documentElement.setAttribute("data-theme", next);
            // 前后台共用一份偏好：这里切换，前台也跟着变，避免两边各记一套
            try { window.localStorage.setItem(FRONT, next); } catch (e) {}
            try { window.localStorage.setItem(KEY, next); } catch (e) {}
            // 通知页内脚本（控制台图表）换色。在改完 data-theme 后同步派发，
            // 让 View Transition 拍新快照时已经是新配色。
            try {
                document.dispatchEvent(new CustomEvent("moflow:themechange", { detail: { theme: next } }));
            } catch (e) {}
        }
        function toggleTheme() {
            var root = document.documentElement;
            var cur = root.getAttribute("data-theme") === "dark" ? "dark" : "light";
            var next = cur === "dark" ? "light" : "dark";
            var seq = ++vtSeq;
            try { btn.blur(); } catch (e) {}
            if (reduceMotion && reduceMotion.matches) { applyTheme(next); return; }
            if (!document.startViewTransition || vtActive) {
                root.classList.add("is-theming");
                applyTheme(next);
                setTimeout(function () { root.classList.remove("is-theming"); }, 320);
                return;
            }
            var x = window.innerWidth / 2, y = window.innerHeight / 2;
            if (btn.getBoundingClientRect) {
                var rect = btn.getBoundingClientRect();
                if (rect.width > 0 && rect.height > 0) {
                    x = rect.left + rect.width / 2;
                    y = rect.top + rect.height / 2;
                }
            }
            var maxR = Math.hypot(
                Math.max(x, window.innerWidth - x),
                Math.max(y, window.innerHeight - y)
            );
            // 先把兜底裁剪推到 0 圈：伪元素创建到 vt.ready 挂动画之间有一帧，
            // 没裁掉的新快照会让整屏闪一下新主题。
            root.style.setProperty("--vt-theme-clip", "circle(0px at " + x + "px " + y + "px)");
            root.setAttribute("data-vt", "theme");
            vtActive = true;
            var vt;
            try {
                vt = document.startViewTransition(function () {
                    if (seq === vtSeq) applyTheme(next);
                });
            } catch (e) {
                vtActive = false;
                root.removeAttribute("data-vt");
                applyTheme(next);
                return;
            }
            vt.ready.then(function () {
                if (seq !== vtSeq) return;
                root.animate({
                    clipPath: [
                        "circle(0px at " + x + "px " + y + "px)",
                        "circle(" + maxR + "px at " + x + "px " + y + "px)"
                    ]
                }, {
                    duration: 420,
                    easing: "cubic-bezier(.22, 1, .36, 1)",
                    // 停住满圈：默认 fill:none 会在结束时弹回 CSS 的 0 圈，露出旧画面一闪
                    fill: "forwards",
                    pseudoElement: "::view-transition-new(root)"
                });
            }).catch(function () {});
            vt.finished.then(function () {
                if (seq !== vtSeq) return;
                // 伪元素销毁前会撤掉动画，兜底值先按满圈留好
                root.style.setProperty("--vt-theme-clip", "circle(" + maxR + "px at " + x + "px " + y + "px)");
            }).catch(function () {}).finally(function () {
                vtActive = false;
                if (seq !== vtSeq) return;
                var cleanup = function () {
                    if (root.getAttribute("data-vt") === "theme") root.removeAttribute("data-vt");
                };
                // 双 rAF：finished 可能早于伪元素从渲染树移除
                if (window.requestAnimationFrame) {
                    requestAnimationFrame(function () { requestAnimationFrame(cleanup); });
                } else {
                    setTimeout(cleanup, 32);
                }
            });
        }
        btn.addEventListener("click", toggleTheme);
        slot.insertBefore(btn, slot.firstChild);
    });
    // 隐私字段（评论页邮箱 / IP）：默认模糊，hover 或点击后显示。
    // 触屏没有 hover，所以点击要能固定展开；已展开时保留 mailto 原有行为。
    //
    // 用捕获阶段监听：管理评论页的行事件委托会在冒泡途中 stopPropagation()，
    // 实测冒泡阶段根本到不了 document（capture 收到 1 次、bubble 收到 0 次）。
    document.addEventListener("click", function (e) {
        var el = e.target && e.target.closest ? e.target.closest(".moflow-privacy") : null;
        if (!el) return;
        if (el.tagName === "A" && el.classList.contains("is-revealed")) return;
        e.preventDefault();
        el.classList.toggle("is-revealed");
    }, true);
})();
</script>
<!-- Web Fonts: preconnect + 非阻塞加载，失败时自动回退到系统字体栈 -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cascadia+Code:ital,wght@0,200..700;1,200..700&family=Noto+Sans+SC:wght@100..900&display=swap" media="print" onload="this.media=\'all\'" crossorigin="anonymous" referrerpolicy="no-referrer">
<!-- CSS Reset & Grid -->
<link rel="stylesheet" href="' . $options->adminUrl('css/normalize.css' . $assetVersion, true) . '">
<!-- Tailwind preflight (base only, must precede component styles) -->
<link rel="stylesheet" href="' . $options->adminUrl('css/tailwind-base.css' . $assetVersion, true) . '">
<link rel="stylesheet" href="' . $options->adminUrl('css/grid.css' . $assetVersion, true) . '">
<!-- Theme Variables & Components -->
<link rel="stylesheet" href="' . $options->adminUrl('css/style.css' . $assetVersion, true) . '">
<link rel="stylesheet" href="' . $options->adminUrl('css/light.css' . $assetVersion, true) . '">
<link rel="stylesheet" href="' . $options->adminUrl('css/dark.css' . $assetVersion, true) . '">
<!-- Tailwind utilities (must load last; palette is fully variable-driven) -->
<link rel="stylesheet" href="' . $options->adminUrl('css/tailwind.css' . $assetVersion, true) . '">';

/**
 * neo 兼容层：仅扩展页加载。
 * 部分扩展插件沿用 Typecho 原生后台 DOM（.typecho-* / .btn / .primary / .neo-*），
 * 与 BooAdmin 组件层不兼容；neo.css 为这类页面兜底。
 * 放在 utilities 之后以保证其组件规则能覆盖通用工具类，
 * 但绝不加载到普通后台页，避免全局规则污染。
 */
if ($booadminCompatNeo) {
    $header .= '<link rel="stylesheet" href="' . $options->adminUrl('css/neo.css' . $assetVersion, true) . '">';
}

$header .= '
<link rel="stylesheet" href="' . $options->adminUrl('css/nprogress.css' . $assetVersion, true) . '">
<!-- Font Awesome -->
<link href="https://cdn.garfieldtom.cool/resource/libs/fontawesome/7.2.0/css/all.min.css" rel="stylesheet">
<!-- ECharts -->
<script defer src="https://cdn.garfieldtom.cool/resource/libs/echarts/5.5.0/echarts.min.js"></script>
<!-- MoFlow Admin 皮肤（覆盖 BooAdmin 变量与组件） -->
<link rel="stylesheet" href="' . $options->adminUrl('css/moflow-admin.css' . $moflowSkinVersion, true) . '">
';

/** 注册一个初始化插件 */
$header = \Typecho\Plugin::factory('admin/header.php')->filter('header', $header);

// <html lang>：Typecho 存的是 zh_CN 这种下划线写法，转成 BCP 47 的 zh-CN
$htmlLang = str_replace('_', '-', (string) $options->lang);
if ($htmlLang === '') {
    $htmlLang = 'zh-CN';
}

?><!DOCTYPE HTML>
<html lang="<?php echo htmlspecialchars($htmlLang, ENT_QUOTES, 'UTF-8'); ?>">
    <head>
        <meta charset="<?php $options->charset(); ?>">
        <meta name="renderer" content="webkit">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?php _e('%s - %s', $menu->title, $options->title); ?></title>
        <meta name="robots" content="noindex, nofollow">
        <?php echo $header; ?>
    </head>
    <body class="<?php echo trim((isset($bodyClass) ? $bodyClass : '') . ($booadminCompatNeo ? ' neo-admin' : '') . ((defined('MOFLOW_READONLY') && MOFLOW_READONLY) ? ' moflow-readonly' : '')); ?>">
        <script>
        /**
         * 操作类链接守卫
         *
         * 在捕获阶段拦截「脚本尚未接管」的操作链接，避免直接跳到 /action/ 裸接口。
         * 各页面脚本绑定完事件后调用 window.booadminArmLinks() 解除保护。
         *
         * 选择器只在这里定义一次，并导出为 window.booadminGuardSelector；
         * 各页不要再硬编码选择器字符串，避免命名漂移与死选择器堆积。
         *
         * 说明：.edit-draft-notice a 由 Typecho 核心的撰写 Widget 动态输出
         * （静态模板里搜不到，CSS 见 style.css / dark.css），故予以保留。
         */
        (function () {
            var GUARD_SELECTORS = [
                'a.operate-delete',
                'a.operate-approved',
                'a.operate-spam',
                'a.js-tag-action',
                'a.js-category-action',
                '.dropdown-menu a',
                '.edit-draft-notice a'
            ];
            var GUARD_SELECTOR = GUARD_SELECTORS.join(', ');
            var ARMED_ATTR = 'data-booadmin-armed';

            /** @param {string|Element|NodeList|jQuery} [target] 省略时解除全部守卫链接 */
            function armLinks(target) {
                var list;

                if (target === undefined || target === null || target === '') {
                    list = document.querySelectorAll(GUARD_SELECTOR);
                } else if (typeof target === 'string') {
                    list = document.querySelectorAll(target);
                } else if (target.nodeType === 1) {
                    list = [target];
                } else if (target.jquery) {
                    list = target.toArray();
                } else if (typeof target.length === 'number') {
                    list = target;
                } else {
                    return;
                }

                for (var i = 0; i < list.length; i++) {
                    if (list[i] && list[i].setAttribute) {
                        list[i].setAttribute(ARMED_ATTR, '1');
                    }
                }
            }

            window.booadminArmLinks = armLinks;
            window.booadminGuardSelector = GUARD_SELECTOR;

            document.addEventListener('click', function (e) {
                var el = e.target;
                var link;

                if (!el || el.nodeType !== 1 || !el.closest) {
                    return;
                }

                link = el.closest('a');

                if (!link || link.getAttribute(ARMED_ATTR) === '1' || !link.matches(GUARD_SELECTOR)) {
                    return;
                }

                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                // 不调用 NProgress.start()：此时页面不会跳转，start 后没有配对的
                // done()，会让进度条/spinner 永久卡住。仅静默吞掉这次过早的点击。
            }, true);

            // 安全网：页面完全加载后仍未接管的链接一律放行，避免脚本异常时操作永久失效
            window.addEventListener('load', function () {
                armLinks();
            });
        })();
        </script>