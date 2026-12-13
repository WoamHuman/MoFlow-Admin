<?php if(!defined('__TYPECHO_ADMIN__')) exit; ?>
<?php $content = !empty($post) ? $post : $page; ?>
<script>
// ========================================
// 编辑器：正文文本域通用事件（Markdown 与非 Markdown 模式共用）
// ========================================
(function () {
    $('#text').on('change', function (e) {
        e.preventDefault();
        e.stopPropagation();
    }).on('input', function () {
        $(this).parents('form').trigger('write');
    });
})();
</script>
<script>
// ========================================
// 撰写/创建页：正文随内容长高（手机）、抓手触屏拖拽、专注全屏
// ========================================
(function () {
    function ready (fn) {
        if (document.readyState !== 'loading') {
            fn();
        } else {
            document.addEventListener('DOMContentLoaded', fn);
        }
    }

    ready(function () {
        var ta = document.getElementById('text');
        var shell = ta ? ta.closest('.moflow-editor-shell') : null;

        if (!ta || !shell) {
            return;
        }

        var root = document.documentElement;
        var narrow = window.matchMedia('(max-width: 767px)');
        var zen = false;
        var MIN_HEIGHT = 320;
        // 桌面沿用模板写在 textarea 内联样式里的 editorSize；模板没写时退回计算高度
        var DESKTOP_HEIGHT = parseInt(ta.style.height, 10)
            || Math.round(parseFloat(getComputedStyle(ta).height)) || 350;
        // 用户拖过抓手后记住那个高度：0 表示没手动定过，
        // 一旦定过就不再自动增高，进出全屏也回到这个高度
        var userHeight = 0;

        // ------------------------------------------------------------------
        // 主题变量在 CSS 里，文案在这里；提示文字统一走 aria-label + title
        // ------------------------------------------------------------------
        var TEXT_ZEN = '<?php _e('全屏编辑'); ?>';
        var TEXT_EXIT = '<?php _e('退出全屏'); ?>';

        // ------------------------------------------------------------------
        // 1. 正文框高度：窄屏铺满视口剩余空间，内容在框内滚动。
        //    2.9.19 之前是「随内容长高」（overflow-y 一并关掉），长文把整页
        //    拉成几屏，手指落在正文上滚的是页面、框内根本滚不动。现在高度
        //    固定，滚动只发生在框内；CSS 用 overscroll-behavior: contain
        //    挡掉滚到边界后传给页面的那一段。桌面仍用模板的 editorSize。
        // ------------------------------------------------------------------
        function fitHeight () {
            // 全屏（zen 或上游 fullscreen）的高度由 CSS 的 flex 链接管
            if (zen || document.body.classList.contains('fullscreen')) {
                return;
            }

            // 用户拖过抓手：尊重他定下的高度
            var height = 0;

            if (userHeight) {
                height = userHeight;
            } else if (!narrow.matches) {
                height = DESKTOP_HEIGHT;
            } else {
                // 文档坐标（rect.top + 页内滚动量），不随页面滚动变化：
                // 页面停在顶部时，框底正好贴视口底边
                var docTop = ta.getBoundingClientRect().top + window.pageYOffset;
                var vh = window.visualViewport ? window.visualViewport.height : window.innerHeight;

                height = Math.max(MIN_HEIGHT, Math.round(vh - docTop - 16));
            }

            ta.style.height = height + 'px';
            // 记一份在 dataset 里：切到预览后 textarea 已 display:none，
            // 内联高度可能被清掉，回退时还有值可用
            ta.dataset.fitHeight = String(height);

            // 预览区跟正文同高：预览长文在框内滚，而不是把页面拉成几千 px
            var prev = document.getElementById('wmd-preview');

            if (prev) {
                prev.style.height = height + 'px';
            }
        }

        // ------------------------------------------------------------------
        // 0. 滚动归属：未聚焦时框内不接管手势（overflow:hidden 让滚动链回到
        //    页面），点进正文、出现朱砂内框后才改成 auto，只在框内滚。
        //    WebView 里文档没焦点时 :focus 不一定匹配，所以用 JS 切而不是纯 CSS。
        // ------------------------------------------------------------------
        // activeElement 在 WebView 未获窗口焦点时仍会报 textarea，不能用来判断，
        // 自己维护一个聚焦状态
        var inputFocused = false;

        function syncScrollLock () {
            if (zen || document.body.classList.contains('fullscreen')) {
                // 全屏里由 CSS 的 flex 链管，正文要能直接点
                ta.classList.remove('is-idle');
                ta.style.overflowY = '';
                return;
            }
            // 未聚焦：不接管触摸（.is-idle 里 pointer-events:none）+ 不滚内容，
            // 手指落上去就是滚页面；点一下由容器代理聚焦
            ta.classList.toggle('is-idle', !inputFocused);
            ta.style.overflowY = inputFocused ? 'auto' : 'hidden';
        }

        ta.addEventListener('focus', function () {
            inputFocused = true;
            syncScrollLock();
        });
        ta.addEventListener('blur', function () {
            inputFocused = false;
            syncScrollLock();
        });

        // 未聚焦时 textarea 不接收触摸，点在正文区域由容器转成聚焦
        if (ta.parentElement) {
            ta.parentElement.addEventListener('click', function () {
                if (!inputFocused) {
                    ta.focus();
                }
            });
        }

        syncScrollLock();

        if (typeof narrow.addEventListener === 'function') {
            narrow.addEventListener('change', onViewportChange);
        } else if (typeof narrow.addListener === 'function') {
            narrow.addListener(onViewportChange);
        }
        window.addEventListener('resize', fitHeight);
        window.addEventListener('orientationchange', fitHeight);
        if (window.visualViewport) {
            // 手机软键盘弹出时 innerHeight 往往不变，visualViewport 才准
            window.visualViewport.addEventListener('resize', fitHeight);
        }

        // ------------------------------------------------------------------
        // 2. 抓手：Typecho 自带的 resizeable 只绑了 mousedown/mousemove，
        //    触屏拖不动（看起来像个摆设）。这里补 pointer 拖拽；
        //    拖过之后关掉自动增高，高度交回用户。
        // ------------------------------------------------------------------
        var handle = ta.parentElement ? ta.parentElement.querySelector('.resize') : null;

        if (handle) {
            var dragging = false;
            var armed = false;
            var holdTimer = null;
            var startX = 0;
            var startY = 0;
            var startH = 0;
            // 长按 360ms 才进入拖拽：手指一落下就改高度太容易误触，
            // 长按期间手指移动超过 8px 判为滑动/误触，直接取消。
            var HOLD_MS = 360;
            var MOVE_TOLERANCE = 8;

            function clearHold () {
                if (holdTimer) {
                    clearTimeout(holdTimer);
                    holdTimer = null;
                }
                handle.classList.remove('is-arming');
            }

            handle.addEventListener('pointerdown', function (e) {
                // 鼠标沿用 Typecho 原实现，避免两套逻辑同时改高度
                if (e.pointerType === 'mouse') {
                    return;
                }
                e.preventDefault();
                startX = e.clientX;
                startY = e.clientY;
                startH = ta.offsetHeight;
                armed = false;
                handle.classList.add('is-arming');

                holdTimer = setTimeout(function () {
                    holdTimer = null;
                    armed = true;
                    handle.classList.remove('is-arming');
                    handle.classList.add('is-armed');

                    // 轻微震动提示「可以拖了」，不支持的设备静默跳过
                    if (navigator.vibrate) {
                        try {
                            navigator.vibrate(12);
                        } catch (err) {}
                    }
                    if (handle.setPointerCapture && e.pointerId !== undefined) {
                        try {
                            handle.setPointerCapture(e.pointerId);
                        } catch (err) {}
                    }
                }, HOLD_MS);
            });

            handle.addEventListener('pointermove', function (e) {
                if (!armed) {
                    // 长按还没到时间手指先动了：当滑动处理，取消武装
                    if (holdTimer && (Math.abs(e.clientX - startX) > MOVE_TOLERANCE
                        || Math.abs(e.clientY - startY) > MOVE_TOLERANCE)) {
                        clearHold();
                    }
                    return;
                }

                dragging = true;
                var next = Math.max(100, startH + (e.clientY - startY));
                ta.style.height = next + 'px';
            });

            function endDrag (e) {
                clearHold();
                handle.classList.remove('is-armed');

                if (!armed && !dragging) {
                    return;
                }

                armed = false;
                dragging = false;

                if (handle.releasePointerCapture && e.pointerId !== undefined) {
                    try {
                        handle.releasePointerCapture(e.pointerId);
                    } catch (err) {}
                }
                // 手动定过高：记住这个高度，不再随内容重算，恢复内滚
                userHeight = ta.offsetHeight;
                root.classList.remove('moflow-autogrow');
                syncScrollLock();
            }

            handle.addEventListener('pointerup', endDrag);
            handle.addEventListener('pointercancel', endDrag);
        }

        // ------------------------------------------------------------------
        // 3. 专注全屏：只把「快捷工具 + 正文」铺满视口（标题与固定链接在全屏里隐藏）。
        //    开关挂在「撰写 / 预览」旁边，与其它工具同一行。
        // ------------------------------------------------------------------
        var btn = document.createElement('a');

        btn.href = '#';
        btn.setAttribute('role', 'button');
        btn.className = 'moflow-zen-toggle';
        btn.setAttribute('aria-label', TEXT_ZEN);
        btn.title = TEXT_ZEN;
        btn.innerHTML = '<i class="fas fa-expand" aria-hidden="true"></i>';

        // 工具栏按钮行由 pagedown 在 initMarkdown() 里创建，本脚本的 ready 回调
        // 先于它执行，所以先试一次、没有就轮询。按钮插在原「全屏」按钮那一格
        // （它的 li 已由 CSS 隐藏），7 列网格仍保持两行满格；找不到按钮行才退到外层。
        function mountBtn (tries) {
            if (document.querySelector('#wmd-button-bar .moflow-zen-toggle')) {
                return;
            }

            var row = document.querySelector('#wmd-button-bar .wmd-button-row');

            if (row) {
                var native = document.getElementById('wmd-fullscreen-button');

                if (native && native.parentElement === row) {
                    row.insertBefore(btn, native);
                } else {
                    row.appendChild(btn);
                }
                return;
            }

            if ((tries || 0) < 40) {
                setTimeout(function () { mountBtn((tries || 0) + 1); }, 50);
                return;
            }

            var bar = document.getElementById('wmd-button-bar');

            if (bar) {
                bar.appendChild(btn);
            }
        }

        function setZen (on) {
            if (zen === on) {
                return;
            }

            zen = on;
            document.body.classList.toggle('moflow-zen', on);
            // 全屏里 body 之外的滚动容器（html）也要锁住，否则页面仍能滚 \n            // 那 100 多 px 的溢出（手机上手势会把整个编辑区带走）
            root.classList.toggle('moflow-zen-lock', on);
            btn.innerHTML = '<i class="fas ' + (on ? 'fa-compress' : 'fa-expand') + '" aria-hidden="true"></i>';
            btn.title = on ? TEXT_EXIT : TEXT_ZEN;
            btn.setAttribute('aria-label', btn.title);

            if (on) {
                // 全屏里高度由 CSS 接管（min-height 铺满），先把内联高度清掉
                ta.style.height = '';
                ta.style.overflowY = '';
                var pv = document.getElementById('wmd-preview');

                if (pv) {
                    pv.style.height = '';
                }
                if (typeof ta.focus === 'function') {
                    ta.focus();
                }
            } else if (userHeight) {
                // 用户拖过抓手：回到他自己定的高度，不再按内容重算
                ta.style.height = userHeight + 'px';
                root.classList.remove('moflow-autogrow');
                syncScrollLock();
            } else {
                // 退出全屏：窄屏按内容重算，桌面回到 editorSize
                onViewportChange();
            }
        }

        btn.addEventListener('click', function (e) {
            e.preventDefault();
            setZen(!zen);
        });

        // pagedown 把 Ctrl+J 绑成上游 fullscreen，那套机制与 zen 并存会互相覆盖。
        // 全屏入口既然统一到 zen，快捷键也改接；document 捕获阶段先于 textarea 上的绑定。
        document.addEventListener('keydown', function (e) {
            if (!(e.ctrlKey || e.metaKey) || e.altKey || e.shiftKey) {
                return;
            }

            if (String(e.key || '').toLowerCase() !== 'j') {
                return;
            }

            if (!zen && !shell.contains(e.target)) {
                return;
            }

            e.preventDefault();
            e.stopPropagation();
            setZen(!zen);
        }, true);

        document.addEventListener('keydown', function (e) {
            if (e.defaultPrevented) {
                return;
            }

            if (e.key !== 'Escape' && e.key !== 'Esc') {
                return;
            }

            if (zen) {
                // 弹层（关于 / 确认框）开着时，Esc 归弹层，别把全屏一起退掉
                if (document.querySelector('.booadmin-copyright-popup.show, .wmd-prompt-dialog')) {
                    return;
                }

                e.preventDefault();
                setZen(false);
                return;
            }

            // 兜底：若还有路径进了上游 fullscreen，用它的退出按钮收场，
            // 否则会停在「有 .fullscreen 没有 zen」的残缺布局里
            if (document.body.classList.contains('fullscreen')) {
                var exitBtn = document.getElementById('wmd-exit-fullscreen-button');

                if (exitBtn) {
                    exitBtn.click();
                }
            }
        });

        mountBtn(0);

        // 初始高度：窄屏铺满视口剩余，桌面用模板给的 editorSize
        // （function 声明会提升，上面 addEventListener 里可以直接引用）
        function onViewportChange () {
            root.classList.remove('moflow-autogrow');
            syncScrollLock();
            fitHeight();
        }

        onViewportChange();
    });
})();
</script>
<?php if (!$options->markdown): ?>
<script>
// ========================================
// 编辑器：非 Markdown 模式，插入内容使用原生 HTML
// ========================================
(function () {
    const textarea = $('#text');

    // 输出编码统一委托内核安全层，本页不再自带一套实现
    const html = BooAdmin.html;

    /**
     * 插入图片 / 文件到正文。
     *
     * URL 先过协议白名单（杜绝 javascript:/data: 进入 src/href），
     * 再对属性与文本做编码。历史上这里只做属性转义、无协议校验。
     * 允许第三方插件通过钩子改写最终生成的 HTML 片段。
     */
    Typecho.insertFileToEditor = function (file, url, isImage) {
        const sel = textarea.getSelection();
        const safeLink = html.url(url, { fallback: '#' });
        let markup = isImage
            ? '<img src="' + html.attr(safeLink) + '" alt="' + html.attr(file) + '" />'
            : '<a href="' + html.attr(safeLink) + '">' + html.esc(file) + '</a>';

        markup = BooAdmin.hooks.filter('editor:insertMarkup', markup, { file, url, isImage });
        const offset = (sel ? sel.start : 0) + markup.length;

        textarea.replaceSelection(markup);
        textarea.setSelection(offset, offset);
    };
})();
</script>
<?php else: ?>
<?php
booadminScriptOnce('hyperdown.js');
booadminScriptOnce('pagedown.js');
?>
<?php booadminScriptOnce('purify.js'); ?>

<!-- KaTeX Resources -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.38/dist/katex.min.css">
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.38/dist/katex.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.38/dist/contrib/auto-render.min.js"></script>

<script>
$(document).ready(function () {
    const textarea = $('#text'),
        toolbar = $('<div class="editor" id="wmd-button-bar" />').insertBefore(textarea.parent()),
        preview = $('<div id="wmd-preview" class="wmd-hidetab" />').insertAfter('.editor');
    let isFullScreen = false;

    const options = {},
        defaultMarkdown = <?php echo booadminJson(!$content->have() || $content->isMarkdown); ?>,
        markdownInput = $('input[data-write-markdown="1"]'),
        isMarkdown = markdownInput.length > 0 ? markdownInput.val() === '1' : defaultMarkdown;

    options.strings = {
        bold: '<?php _e('加粗'); ?> <strong> Ctrl+B',
        boldexample: '<?php _e('加粗文字'); ?>',
        italic: '<?php _e('斜体'); ?> <em> Ctrl+I',
        italicexample: '<?php _e('斜体文字'); ?>',

        link: '<?php _e('链接'); ?> <a> Ctrl+L',
        linkdescription: '<?php _e('请输入链接描述'); ?>',

        quote:  '<?php _e('引用'); ?> <blockquote> Ctrl+Q',
        quoteexample: '<?php _e('引用文字'); ?>',

        code: '<?php _e('代码'); ?> <pre><code> Ctrl+K',
        codeexample: '<?php _e('请输入代码'); ?>',

        image: '<?php _e('图片'); ?> <img> Ctrl+G',
        imagedescription: '<?php _e('请输入图片描述'); ?>',

        olist: '<?php _e('数字列表'); ?> <ol> Ctrl+O',
        ulist: '<?php _e('普通列表'); ?> <ul> Ctrl+U',
        litem: '<?php _e('列表项目'); ?>',

        heading: '<?php _e('标题'); ?> <h1>/<h2> Ctrl+H',
        headingexample: '<?php _e('标题文字'); ?>',

        hr: '<?php _e('分割线'); ?> <hr> Ctrl+R',
        more: '<?php _e('摘要分割线'); ?> <!--more--> Ctrl+M',

        undo: '<?php _e('撤销'); ?> - Ctrl+Z',
        redo: '<?php _e('重做'); ?> - Ctrl+Y',
        redomac: '<?php _e('重做'); ?> - Ctrl+Shift+Z',

        fullscreen: '<?php _e('全屏'); ?> - Ctrl+J',
        exitFullscreen: '<?php _e('退出全屏'); ?> - Ctrl+E',
        fullscreenUnsupport: '<?php _e('此浏览器不支持全屏操作'); ?>',

        imagedialog: '<p><b><?php _e('插入图片'); ?></b></p><p><?php _e('请在下方的输入框内输入要插入的远程图片地址'); ?></p><p><?php _e('您也可以使用附件功能插入上传的本地图片'); ?></p>',
        linkdialog: '<p><b><?php _e('插入链接'); ?></b></p><p><?php _e('请在下方的输入框内输入要插入的链接地址'); ?></p>',

        ok: '<?php _e('确定'); ?>',
        cancel: '<?php _e('取消'); ?>',

        help: '<?php _e('Markdown语法帮助'); ?>'
    };

    const converter = new HyperDown(),
        editor = new Markdown.Editor(converter, '', options);

    // 预览自动跟随编辑区滚动
    converter.enableHtml(true);
    converter.enableLine(true);
    const reloadScroll = scrollableEditor(textarea, preview);

    // 渲染收尾：拆分摘要/正文、替换嵌入标签，并对结果做 HTML 净化
    converter.hook('makeHtml', function (html) {
        html = html.replace('<p><!--more--></p>', '<!--more-->');

        // 存在摘要分割线时，拆成 summary / details 两段
        if (html.indexOf('<!--more-->') > 0) {
            const parts = html.split(/\s*<\!\-\-more\-\->\s*/),
                summary = parts.shift(),
                details = parts.join('');

            html = '<div class="summary">' + summary + '</div>'
                + '<div class="details">' + details + '</div>';
        }

        // iframe / embed 转为占位块，避免外部内容撑破预览区
        html = html.replace(/<(iframe|embed)\s+([^>]*)>/ig, function (all, tag, src) {
            if (src[src.length - 1] === '/') {
                src = src.substring(0, src.length - 1);
            }

            return '<div class="embed"><strong>'
                + tag + '</strong> : ' + $.trim(src) + '</div>';
        });

        // 走内核净化：DOMPurify 缺失时自动降级为纯文本，不会中断预览渲染
        return BooAdmin.html.sanitize(html);
    });

    // ========================================
    // 预览区：公式渲染、溢出容器与滚动同步
    // ========================================
    // 等待布局稳定后再同步的防抖间隔（ms）
    const PREVIEW_SYNC_DELAY = 30;
    // 图片 load / error 迟迟不触发时的兜底超时（ms）
    const PREVIEW_SYNC_FALLBACK = 1200;

    const mathRenderOptions = {
        delimiters: [
            { left: "$$", right: "$$", display: true },
            { left: "$", right: "$", display: false },
            { left: "\\(", right: "\\)", display: false },
            { left: "\\[", right: "\\]", display: true }
        ],
        throwOnError: false
    };

    function ensurePreviewOverflowContainers() {
        preview.find('table, pre, .katex-display').each(function () {
            const target = $(this);

            if (target.parent('.wmd-overflow-wrap').length > 0) {
                return;
            }

            if (target.is('table') && target.parent('.table-wrap').length > 0) {
                return;
            }

            const wrapper = $('<div class="wmd-overflow-wrap" />');

            if (target.is('table')) {
                wrapper.addClass('is-table');
            } else if (target.is('pre')) {
                wrapper.addClass('is-code');
            } else {
                wrapper.addClass('is-math');
            }

            target.wrap(wrapper);
        });
    }

    let previewSyncTimer = null;
    function syncPreviewAfterLayout() {
        if (previewSyncTimer) {
            clearTimeout(previewSyncTimer);
        }

        // 等待布局稳定后再同步，降低图片尺寸变化造成的偏移
        previewSyncTimer = setTimeout(function () {
            previewSyncTimer = null;

            if (typeof renderMathInElement === 'function') {
                renderMathInElement(preview[0], mathRenderOptions);
            }

            ensurePreviewOverflowContainers();
            reloadScroll(true);
        }, PREVIEW_SYNC_DELAY);
    }

    editor.hooks.chain('onPreviewRefresh', function () {
        const images = $('img', preview);
        let pending = 0;
        let finished = false;
        let fallbackTimer = null;

        const finish = function () {
            if (finished) {
                return;
            }

            finished = true;

            if (fallbackTimer) {
                clearTimeout(fallbackTimer);
                fallbackTimer = null;
            }

            syncPreviewAfterLayout();
        };

        if (images.length === 0) {
            finish();
            return;
        }

        images.each(function () {
            const img = this;
            const loaded = img.complete && (typeof img.naturalWidth === 'undefined' || img.naturalWidth > 0);

            if (loaded) {
                return;
            }

            pending ++;

            $(img).one('load error', function () {
                pending --;

                if (pending <= 0) {
                    finish();
                }
            });
        });

        // 某些缓存/异常图片不会再触发 load/error，超时后兜底同步
        fallbackTimer = setTimeout(finish, PREVIEW_SYNC_FALLBACK);

        if (pending === 0) {
            finish();
        }
    });

    <?php \Typecho\Plugin::factory('admin/editor-js.php')->call('markdownEditor', $content); ?>

    let th = textarea.height();
    // 全屏模式下的附件侧边栏
    // 复用页面已有的上传面板（#tab-files），进入全屏时挂到 body 以免受右侧栏隐藏影响，
    // 退出全屏时放回原位。上传 / 插入逻辑（file-upload-js.php）保持不变。
    const uploadBtn = $('<button type="button" id="btn-fullscreen-upload" class="btn btn-link" '
            + 'title="<?php _e('附件'); ?>" aria-label="<?php _e('附件'); ?>">'
            + '<i class="i-upload"><?php _e('附件'); ?></i></button>')
            .appendTo('#wmd-button-bar')
            .click(function () {
                const $files = $('#tab-files');
                if ($files.length === 0) {
                    return false;
                }
                // 已展开则收起，否则展开为侧边栏
                if ($files.hasClass('fs-open')) {
                    closeFullscreenFiles();
                } else {
                    openFullscreenFiles();
                }
                return false;
            });

    function openFullscreenFiles () {
        $('#tab-files').addClass('fs-open');
        uploadBtn.find('i').addClass('i-upload-active');
    }

    function closeFullscreenFiles () {
        $('#tab-files').removeClass('fs-open');
        uploadBtn.find('i').removeClass('i-upload-active');
    }

    // 进入全屏：把附件面板移到 body 成为独立侧边栏，并补一个带关闭按钮的头部
    function attachFullscreenFiles () {
        const $files = $('#tab-files');
        if ($files.length === 0) {
            return;
        }
        // 仅首次记录原位，供退出全屏时还原
        if (!$files.data('fs-origin')) {
            $files.data('fs-origin', $files.parent());
        }
        if ($files.find('.fs-files-header').length === 0) {
            $('<div class="fs-files-header"></div>')
                .append($('<span><?php _e('附件'); ?></span>'))
                .append($('<button type="button" class="fs-files-close" aria-label="<?php _e('关闭'); ?>">'
                        + '<i class="fas fa-times"></i></button>')
                    .click(closeFullscreenFiles))
                .prependTo($files);
        }
        // 挂到 body，避免被右侧栏的隐藏状态影响
        $files.appendTo(document.body);
    }

    // 退出全屏：收起侧边栏并放回原位
    function detachFullscreenFiles () {
        const $files = $('#tab-files');
        if ($files.length === 0) {
            return;
        }
        $files.removeClass('fs-open');
        uploadBtn.find('i').removeClass('i-upload-active');
        const origin = $files.data('fs-origin');
        if (origin && origin.length > 0) {
            $files.appendTo(origin);
        }
    }

    // 进入全屏：可用高度由调用方决定，两个全屏钩子共用，避免重复实现
    function applyFullscreenHeight (getViewportHeight) {
        $(document.body).addClass('fullscreen');

        const height = getViewportHeight() - toolbar.outerHeight();

        textarea.css('height', height);
        preview.css('height', height);
        isFullScreen = true;
    }

    editor.hooks.chain('enterFakeFullScreen', function () {
        // 记录原始高度，供退出全屏时还原
        th = textarea.height();
        applyFullscreenHeight(function () {
            return $(window).height();
        });
        attachFullscreenFiles();
    });

    editor.hooks.chain('enterFullScreen', function () {
        applyFullscreenHeight(function () {
            return window.screen.height;
        });
        attachFullscreenFiles();
    });

    editor.hooks.chain('exitFullScreen', function () {
        $(document.body).removeClass('fullscreen');
        detachFullscreenFiles();
        textarea.height(th);
        // 清除内联高度，交回样式表控制
        preview.css('height', '');
        isFullScreen = false;
    });

    editor.hooks.chain('commandExecuted', function () {
        textarea.trigger('input');
    });

    editor.hooks.chain('save', function () {
        Typecho.savePost();
    });

    // 转义 markdown 链接文本中的方括号，避免被提前闭合
    function escapeMarkdownText (text) {
        return String(text === undefined || text === null ? '' : text).replace(/([\\\[\]])/g, '\\$1');
    }

    // 行首 0~3 个空格的引用式定义：  [N]: url
    const LINK_DEF_PATTERN = /^[ ]{0,3}\[(\d+)\]:[ \t]*(\S+)[ \t]*$/;

    /**
     * 收集正文中已有的引用式定义
     * @param {string} text 正文内容
     * @returns {{defs: Object, maxNum: number}} defs 为「编号 -> url」映射，maxNum 为当前最大编号
     */
    function collectLinkDefs (text) {
        const lines = String(text === undefined || text === null ? '' : text).split('\n');
        const defs = {};
        let maxNum = 0;

        for (const line of lines) {
            const matched = line.match(LINK_DEF_PATTERN);

            if (matched) {
                defs[matched[1]] = matched[2];
                maxNum = Math.max(maxNum, parseInt(matched[1], 10));
            }
        }

        return {defs: defs, maxNum: maxNum};
    }

    /**
     * 格式化定义中的 URL：空白转 %20，含尖括号时用 <> 包裹，避免解析错位
     * @param {string} url 原始地址
     * @returns {string}
     */
    function formatLinkDefUrl (url) {
        const safe = String(url === undefined || url === null ? '' : url).replace(/\s/g, '%20');

        return /[<>]/.test(safe) ? '<' + safe.replace(/</g, '%3C').replace(/>/g, '%3E') + '>' : safe;
    }

    /**
     * 以引用式（reference-style）插入图片/链接
     *
     * 正文写 ![alt][N] / [文本][N]，链接定义 "  [N]: url" 追加到文末，
     * 与 pagedown 默认行为保持一致（前置空行、两个空格缩进）；
     * 同一 URL 复用已有定义，避免重复堆积。
     *
     * @param {string} file 文件名/描述
     * @param {string} url 资源地址
     * @param {boolean} isImage 是否为图片
     */
    function insertReferenceLink (file, url, isImage) {
        const collected = collectLinkDefs(textarea.val()),
            defs = collected.defs;
        let num = null;

        // 同一 URL 已存在定义时直接复用
        for (const key in defs) {
            if (Object.prototype.hasOwnProperty.call(defs, key) && defs[key] === url) {
                num = parseInt(key, 10);
                break;
            }
        }

        // 否则分配下一个可用编号
        if (num === null) {
            num = collected.maxNum + 1;
        }

        const sel = textarea.getSelection(),
            snippet = (isImage ? '![' : '[') + escapeMarkdownText(file) + '][' + num + ']',
            offset = (sel ? sel.start : 0) + snippet.length,
            scrollTop = textarea.scrollTop();

        textarea.replaceSelection(snippet);

        // 新定义追加到文末（仅在确实新建编号时写入）
        if (num > collected.maxNum) {
            textarea.val(textarea.val() + '\n\n  [' + num + ']: ' + formatLinkDefUrl(url));
        }

        textarea.setSelection(offset, offset);
        textarea.trigger('input');

        // 恢复滚动位置
        textarea.scrollTop(scrollTop);
    }

    // ========================================
    // 粘贴 / 拖拽图片：先占位，再上传，最后替换成内联 Markdown 图片
    // ========================================
    // 上传链路完全复用后台原生接口（Typecho.uploadFile → /action/upload，
    // 带 CSRF 的 data-url 与登录态、权限都由服务端校验），不引入第三方图床。
    // 占位串形如 ![上传中…](moflow-upload-3)：成功后被整段替换成 ![文件名](url)，
    // 失败则整段删掉并从通知里说明原因，不留半截标记。
    const UPLOAD_PLACEHOLDER_TEXT = '<?php _e('上传中…'); ?>';
    const UPLOAD_TOKEN_PREFIX = 'moflow-upload-';
    let uploadTokenSeq = 0;

    /**
     * 生成占位串
     * @param {string} token
     * @returns {string}
     */
    function uploadPlaceholder (token) {
        return '![' + UPLOAD_PLACEHOLDER_TEXT + '](' + token + ')';
    }

    /**
     * 把光标放在正文末尾（未聚焦时 selectionStart 为 0，直接在开头插入很突兀）
     */
    function moveCaretToEndIfBlurred () {
        if (document.activeElement === textarea[0]) {
            return;
        }

        const end = textarea.val().length;
        textarea.setSelection(end, end);
    }

    /**
     * 通知编辑器内容已变化：派发原生 input 事件，
     * 字数统计（原生监听）、未保存标记与 pagedown 预览刷新都挂在原生事件上，
     * jQuery.trigger('input') 只会走 jQuery 自己的处理器，覆盖不到它们。
     */
    function notifyEditorChanged () {
        try {
            textarea[0].dispatchEvent(new Event('input', {bubbles: true}));
        } catch (err) {
            textarea.trigger('input');
        }
    }

    /**
     * 在光标处插入上传占位，返回占位 token
     * @param {File} file
     * @returns {string}
     */
    function insertUploadPlaceholder (file) {
        const token = UPLOAD_TOKEN_PREFIX + (uploadTokenSeq++),
            placeholder = uploadPlaceholder(token);

        // 没聚焦时 selectionStart 通常是 0，占位会插到正文最前面，很突兀
        moveCaretToEndIfBlurred();

        const sel = textarea.getSelection(),
            at = sel ? sel.start : textarea.val().length;

        textarea.replaceSelection(placeholder);
        textarea.setSelection(at, at);
        notifyEditorChanged();

        file.__moflowUploadToken = token;

        return token;
    }

    /**
     * 把正文里的占位整段换成新的片段（空串即删除）
     *
     * 走 pagedown 的 setSelection + replaceSelection，而不是直接改 .val()：
     * 直接赋值会让 pagedown 的文本快照与真实内容脱节，之后的撤销 / 命令操作
     * 可能把正文还原成旧快照（表现为内容凭空丢失）。
     *
     * @param {string} placeholder 占位串
     * @param {string} markup 新片段
     * @returns {boolean} 占位是否还在
     */
    function swapPlaceholder (placeholder, markup) {
        const value = textarea.val(),
            pos = value.indexOf(placeholder);

        if (pos < 0) {
            return false;
        }

        textarea.setSelection(pos, pos + placeholder.length);
        textarea.replaceSelection(markup);
        textarea.setSelection(pos + markup.length, pos + markup.length);
        notifyEditorChanged();

        return true;
    }

    /**
     * 用最终标记替换占位（占位已被用户删掉时安全返回 false）
     * @param {string} token
     * @param {string} markup
     * @returns {boolean}
     */
    function replaceUploadPlaceholder (token, markup) {
        return swapPlaceholder(uploadPlaceholder(token), markup);
    }

    /**
     * 删除占位（上传失败时调用）
     * @param {string} token
     * @returns {boolean}
     */
    function removeUploadPlaceholder (token) {
        return swapPlaceholder(uploadPlaceholder(token), '');
    }

    /**
     * 内部上传入口：占位 → 校验 → 交给后台原生上传队列
     * @param {File} file
     */
    function uploadInline (file) {
        if (!file || file.size === 0) {
            return;
        }

        // 无名文件（截图粘贴常见）按时间戳补一个文件名：
        // File.name 是只读属性，直接赋值会静默失效（旧写法即如此），
        // 这里包一层新 File 才能真正改名，否则会被客户端的扩展名校验拒掉
        if (!file.name) {
            const ext = (file.type.split('/')[1] || 'png').replace(/[^a-z0-9]/gi, '') || 'png',
                stamp = (new Date()).toISOString().replace(/\..+$/, '').replace(/[:T]/g, '-');

            try {
                file = new File([file], stamp + '.' + ext, {type: file.type || 'image/png'});
            } catch (err) {
                // 极老内核不支持 File 构造：退回原名，交给服务端判断
            }
        }

        insertUploadPlaceholder(file);
        Typecho.uploadFile(file);
    }

    /**
     * 从剪贴板 / dataTransfer 里挑出图片文件
     * @param {DataTransfer} transfer
     * @returns {File[]}
     */
    function pickImageFiles (transfer) {
        const files = [];

        if (!transfer) {
            return files;
        }

        if (transfer.items && transfer.items.length > 0) {
            for (const item of transfer.items) {
                if (item.kind !== 'file') {
                    continue;
                }

                const file = item.getAsFile();

                if (file && (/^image\//.test(file.type) || /\.(png|jpe?g|gif|webp|avif|svg|bmp)$/i.test(file.name || ''))) {
                    files.push(file);
                }
            }
        } else if (transfer.files) {
            for (const file of transfer.files) {
                if (file && /^image\//.test(file.type)) {
                    files.push(file);
                }
            }
        }

        return files;
    }

    function initMarkdown() {
        editor.run();

        const imageButton = $('#wmd-image-button'),
            linkButton = $('#wmd-link-button');

        Typecho.insertFileToEditor = function (file, url, isImage, skipDialog) {
            // skipDialog 为 true：跳过 pagedown 对话框（避免与文件预览弹窗重复弹出），
            // 但仍以引用式写入，保持「底部链接定义」的原有格式
            if (skipDialog) {
                insertReferenceLink(file, url, isImage);
                return;
            }

            // 否则使用原有逻辑（弹出对话框）
            const button = isImage ? imageButton : linkButton;

            options.strings[isImage ? 'imagename' : 'linkname'] = file;
            button.trigger('click');

            let checkDialog = setInterval(function () {
                if ($('.wmd-prompt-dialog').length > 0) {
                    $('.wmd-prompt-dialog input').val(url).select();
                    clearInterval(checkDialog);
                    checkDialog = null;
                }
            }, 10);
        };

        Typecho.uploadComplete = function (attachment, file) {
            // 粘贴 / 拖拽进来的图片带占位 token：直接写内联 Markdown 图片，
            // 不弹「插入图片」对话框（用户没有点按钮，弹窗会打断输入）
            const token = file && file.__moflowUploadToken;

            if (token) {
                const alt = escapeMarkdownText(attachment.title || ''),
                    markup = '![' + alt + '](' + formatLinkDefUrl(attachment.url) + ')';

                if (replaceUploadPlaceholder(token, markup)) {
                    if (window.TypechoNotification) {
                        TypechoNotification.success('<?php _e('图片已插入'); ?>');
                    }
                }
                return;
            }

            Typecho.insertFileToEditor(attachment.title, attachment.url, attachment.isImage);
        };

        // 上传失败：清掉占位并明确告知（附件面板里的那条错误在别的 tab，可能看不见）
        Typecho.uploadError = function (type, file) {
            const token = file && file.__moflowUploadToken;

            if (!token) {
                return;
            }

            removeUploadPlaceholder(token);

            let reason = '<?php _e('上传出现错误'); ?>';

            if (type === 'size') {
                reason = '<?php _e('文件大小超过限制'); ?>';
            } else if (type === 'type') {
                reason = '<?php _e('文件扩展名不被支持'); ?>';
            } else if (type === 'duplicate') {
                reason = '<?php _e('文件已经上传过'); ?>';
            }

            if (window.TypechoNotification) {
                TypechoNotification.error('<?php _e('图片上传失败'); ?>：' + reason);
            }
        };

        function adjustToolbarHeight() {
            const buttonRow = $('#wmd-button-row');
            if (buttonRow.length > 0) {
                // 总是设置为自动高度，确保按钮换行时能正确显示
                buttonRow.css('height', 'auto');
                buttonRow.css('flex-wrap', 'wrap');
                buttonRow.css('align-items', 'center');

                // 同时调整整个工具栏容器的高度
                const buttonBar = $('#wmd-button-bar');
                if (buttonBar.length > 0) {
                    buttonBar.css('height', 'auto');
                    buttonBar.css('flex-wrap', 'wrap');
                    buttonBar.css('align-items', 'center');
                }

                // 移除编辑/预览标签的内联样式，保持默认设计
                const editTab = $('.wmd-edittab');
                if (editTab.length > 0) {
                    editTab.css('margin-top', '');
                    editTab.css('width', '');
                    editTab.css('text-align', '');
                }
            }
        }

        adjustToolbarHeight();
        $(window).on('resize', function () {
            adjustToolbarHeight();
            syncPreviewAfterLayout();
        });

        // 编辑 / 预览切换
        $('#wmd-button-bar').append('<div class="wmd-edittab"><a href="#wmd-editarea" class="active"><?php _e('撰写'); ?></a><a href="#wmd-preview"><?php _e('预览'); ?></a></div>');
        textarea.parent().attr('id', 'wmd-editarea');

        $('.wmd-edittab a').click(function () {
            const $link = $(this),
                target = $link.attr('href'),
                isPreview = target === '#wmd-preview';

            $('.wmd-edittab a').removeClass('active');
            $link.addClass('active');
            $('#wmd-editarea, #wmd-preview').addClass('wmd-hidetab');
            $(target).removeClass('wmd-hidetab');

            // 预览时隐藏工具栏按钮
            $('#wmd-button-row').toggleClass('wmd-visualhide', isPreview);

            // 工具栏换行后高度会变化，切换后需重新计算
            adjustToolbarHeight();

            if (isPreview) {
                // 预览区跟正文同高（长文在预览里滚）；全屏与 zen 里由 CSS flex 接管
                if (!isFullScreen && !document.body.classList.contains('moflow-zen')) {
                    // 切到预览时正文已被隐藏，offsetHeight 是 0；内联高度还在，优先用它
                    var h = parseFloat(textarea[0].style.height)
                        || parseFloat(textarea[0].dataset.fitHeight)
                        || textarea[0].offsetHeight;

                    if (h > 0) {
                        preview[0].style.height = h + 'px';
                    }
                }

                // 渲染 LaTeX 公式并同步滚动
                syncPreviewAfterLayout();
            }

            return false;
        });

        // 粘贴图片时自动上传（只处理图片，占位 → 上传 → 内联插入）
        textarea.bind('paste', function (e) {
            const clipboard = e.originalEvent && e.originalEvent.clipboardData
                ? e.originalEvent.clipboardData
                : e.clipboardData;

            // 部分浏览器或场景下取不到剪贴板数据，直接跳过避免报错
            if (!clipboard) {
                return;
            }

            const images = pickImageFiles(clipboard);

            if (images.length === 0) {
                return;
            }

            // 图片不走浏览器的「粘贴富文本」路径，否则会在正文里留下一串 base64/HTML
            e.preventDefault();

            for (const file of images) {
                uploadInline(file);
            }
        });

        // 拖拽图片到正文：整块编辑区作为投放目标，拖入时给虚线高亮
        const dropZone = textarea.parent();

        if (dropZone && dropZone.length > 0) {
            let dragDepth = 0;

            const hasFiles = function (e) {
                const dt = e.originalEvent ? e.originalEvent.dataTransfer : e.dataTransfer;

                return !!dt && Array.prototype.indexOf.call(dt.types || [], 'Files') >= 0;
            };

            dropZone.on('dragenter', function (e) {
                if (!hasFiles(e)) {
                    return;
                }

                e.preventDefault();
                e.stopPropagation();
                dragDepth ++;
                dropZone.addClass('is-drop-target');
            });

            dropZone.on('dragover', function (e) {
                if (!hasFiles(e)) {
                    return;
                }

                // 必须阻止默认行为，否则浏览器会直接打开这张图片 / 触发下载
                e.preventDefault();
                e.stopPropagation();
                if (e.originalEvent) {
                    e.originalEvent.dataTransfer.dropEffect = 'copy';
                }
                dropZone.addClass('is-drop-target');
            });

            dropZone.on('dragleave', function (e) {
                if (!hasFiles(e)) {
                    return;
                }

                dragDepth = Math.max(0, dragDepth - 1);

                if (dragDepth === 0) {
                    dropZone.removeClass('is-drop-target');
                }
            });

            dropZone.on('drop', function (e) {
                if (!hasFiles(e)) {
                    return;
                }

                e.preventDefault();
                e.stopPropagation();
                dragDepth = 0;
                dropZone.removeClass('is-drop-target');

                const dt = e.originalEvent ? e.originalEvent.dataTransfer : e.dataTransfer,
                    images = pickImageFiles(dt);

                if (images.length === 0) {
                    if (window.TypechoNotification) {
                        TypechoNotification.notice('<?php _e('这里只接受图片文件，其它文件请用右侧附件面板上传'); ?>');
                    }
                    return;
                }

                for (const file of images) {
                    uploadInline(file);
                }
            });
        }
    }

    if (isMarkdown) {
        initMarkdown();
    } else {
        const notice = $('<div class="message notice"><?php _e('这篇文章不是由Markdown语法创建的, 继续使用Markdown编辑它吗?'); ?> '
            + '<button class="btn btn-xs primary yes"><?php _e('是'); ?></button> '
            + '<button class="btn btn-xs no"><?php _e('否'); ?></button></div>')
            .hide().insertBefore(textarea).slideDown();

        $('.yes', notice).click(function () {
            notice.remove();
            if (markdownInput.length > 0) {
                markdownInput.val('1');
                $('#use-markdown').prop('checked', true);
            } else {
                $('<input type="hidden" name="markdown" value="1" data-write-markdown="1" />').appendTo(textarea.closest('form'));
            }
            initMarkdown();
        });

        $('.no', notice).click(function () {
            notice.remove();
        });
    }
});
</script>
<?php endif; ?>

