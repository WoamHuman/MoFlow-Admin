<?php if(!defined('__TYPECHO_ADMIN__')) exit; ?>
<?php
/**
 * 所有后台脚本统一经 booadminScriptOnce() 输出：
 * 版本号集中附加、同页重复 include 自动去重。
 */
booadminScriptOnce('jquery.js');
booadminScriptOnce('jquery-ui.js');
booadminScriptOnce('typecho.js');
booadminScriptOnce('purify.js');
// 内核必须在所有业务模块之前：模块系统、安全层、钩子总线都由它提供
booadminScriptOnce('booadmin.js');
booadminScriptOnce('nprogress.js');
if ($booadminCompatNeo) {
    // neo 兼容层仅扩展页加载，且需 defer 等 DOM 就绪
    booadminScriptOnce('neo-theme.js', true);
}
?>
<script>
    /**
     * 依赖契约自检
     *
     * admin/js/typecho.js 是 Typecho 核心脚本副本（源见 resources/js/typecho.js）；
     * admin/js/booadmin.js 是主题内核。任一错配都会让页面以「按钮无反应」
     * 这类难以定位的方式失效，这里把错配变成一条明确的控制台诊断。
     * 自检只报告，不抛错、不阻断后续脚本。
     */
    (function () {
        var missing = [];
        var required = [
            ['$.fn.tableSelectable', function () { return window.jQuery && $.fn.tableSelectable; }],
            ['$.fn.dropdownMenu',    function () { return window.jQuery && $.fn.dropdownMenu; }],
            ['$.fn.resizeable',      function () { return window.jQuery && $.fn.resizeable; }],
            ['$.cookie',             function () { return window.jQuery && $.cookie; }],
            ['window.Typecho',       function () { return window.Typecho; }],
            ['BooAdmin.html',        function () { return window.BooAdmin && BooAdmin.html && BooAdmin.html.sanitize; }],
            ['BooAdmin.module',      function () { return window.BooAdmin && BooAdmin.module && BooAdmin.module.define; }],
            ['BooAdmin.hooks',       function () { return window.BooAdmin && BooAdmin.hooks && BooAdmin.hooks.emit; }],
            ['BooAdmin.services',    function () { return window.BooAdmin && BooAdmin.services && BooAdmin.services.register; }],
            ['BooAdmin.ui',          function () { return window.BooAdmin && BooAdmin.ui && BooAdmin.ui.Modal; }]
        ];

        for (var i = 0; i < required.length; i++) {
            try {
                if (!required[i][1]()) {
                    missing.push(required[i][0]);
                }
            } catch (e) {
                missing.push(required[i][0]);
            }
        }

        if (missing.length && window.console && typeof console.error === 'function') {
            console.error(
                '[BooAdmin] 脚本依赖契约不满足，缺失 API: ' + missing.join(', ') +
                '。请确认 admin/js/booadmin.js 已加载，或用 resources/js/ 源文件重新生成 admin/js/ 产物，详见 resources/README.md。'
            );
        }
    })();
</script>
<script>
    (function () {
        'use strict';

        /**
         * 所有模块统一经内核 BooAdmin.module.define 注册：
         * 依赖顺序、异常边界、生命周期与命名空间事件由内核统一管理，
         * 单个模块抛错不会影响其它模块。内核在 DOM ready 时统一 boot。
         */
        var define = function (name, init) {
            return BooAdmin.module.define(name, init);
        };

        // ========================================
        // 页面加载进度条
        // ========================================
        define('nprogress', function () {
            if (typeof window.NProgress === 'undefined') {
                return;
            }

            /**
             * DOM 完全交给 NProgress 自己管理。
             *
             * 历史写法在 header.php 里静态输出 #nprogress，再靠
             * ensureNProgressStructure() 补偿 NProgress.remove() 删掉整个元素；
             * 这是脆弱耦合：render() 检测到已存在 #nprogress 会跳过 template，
             * remove() 又会销毁静态 DOM，只能不断打补丁。
             *
             * 现改为把自定义 spinner 结构放进 template，由库按生命周期创建/销毁。
             * 一次配置即可，不需要任何重建逻辑，也不再有静态 DOM。
             */
            NProgress.configure({
                minimum: 0.1,
                trickleSpeed: 200,
                showSpinner: true,
                speed: 300,
                easing: 'ease',
                parent: 'body',
                template:
                    '<div class="bar" role="bar"><div class="peg"></div></div>' +
                    '<div class="spinner" role="spinner"><div class="spinner-icon"></div>' +
                    '<span class="spinner-text">' + BooAdmin.html.esc(BooAdmin.i18n.t('loading')) + '</span></div>'
            });

            /** 取当前生命周期内的 spinner（每次重新查询，避免缓存失效节点） */
            function spinner() {
                return $('#nprogress .spinner');
            }

            NProgress.start();

            // 页面完全加载后收起进度条
            $(window).on('load', function () {
                setTimeout(function () {
                    spinner().addClass('hide');
                    NProgress.done();
                }, 100);
            });

            /**
             * 只对「确实会导致页面跳转」的同域链接显示进度条。
             * 被 preventDefault 的 AJAX / 确认弹窗链接不应启动，否则没有配对的
             * done() 会让进度条永久卡住；这里用 setTimeout 0 检查 defaultPrevented。
             */
            $(document).on('click',
                'a[href]:not([href^="#"]):not([href^="javascript:"]):not([target="_blank"]):not([href^="mailto:"])',
                function (e) {
                    var href = $(this).attr('href');
                    if (!href || (href.indexOf('http') === 0 && href.indexOf(window.location.hostname) === -1)) {
                        return;
                    }
                    setTimeout(function () {
                        if (e.isDefaultPrevented()) {
                            return;
                        }
                        spinner().removeClass('hide');
                        NProgress.start();
                    }, 0);
                });
            });

            // ========================================
            // 现代化通知系统
            // ========================================
            define('notification', function () {
                var html = BooAdmin.html;
                var cfg = BooAdmin.config;

                // Cookie 参数统一由注入入口写入 config，模块内不再重复注入 PHP 值
                var prefix = cfg.get('cookiePrefix', ''),
                    cookies = {
                        notice      :   $.cookie(prefix + '__typecho_notice'),
                        noticeType  :   $.cookie(prefix + '__typecho_notice_type'),
                        highlight   :   $.cookie(prefix + '__typecho_notice_highlight')
                    },
                    path = cfg.get('cookiePath', '/'),
                    domain = cfg.get('cookieDomain', ''),
                    secure = cfg.get('cookieSecure', false);

                // 创建通知容器（如果不存在）
                if ($('#typecho-notification-container').length === 0) {
                    $('body').append('<div id="typecho-notification-container"></div>');
                }

                /**
                 * 通知正文统一走内核 html.sanitize：
                 * DOMPurify 可用时去除脚本、保留链接等合法富文本；
                 * 库缺失时 fail-closed 降级为纯文本，绝不原样输出 HTML。
                 */
                var allowedTypes = ['success', 'notice', 'error', 'info', 'warning'];

                // 显示通知函数
                function showNotification(messages, type) {
                    // type 会进入 class 属性，必须精确白名单，防止属性注入
                    type = allowedTypes.indexOf(type) >= 0 ? type : 'info';

                    // 图标映射
                    var icons = {
                        'success': '<i class="fas fa-check-circle"></i>',
                        'error': '<i class="fas fa-times-circle"></i>',
                        'notice': '<i class="fas fa-exclamation-triangle"></i>',
                        'info': '<i class="fas fa-info-circle"></i>',
                        'warning': '<i class="fas fa-exclamation-triangle"></i>'
                    };
                    
                    // 标题映射：翻译文案经 booadminJson 注入，语言包含引号/尖括号也不破环 JS
                    var titles = {
                        'success': <?php echo booadminJson(_t('操作成功')); ?>,
                        'error': <?php echo booadminJson(_t('出错了')); ?>,
                        'notice': <?php echo booadminJson(_t('注意')); ?>,
                        'info': <?php echo booadminJson(_t('提示')); ?>,
                        'warning': <?php echo booadminJson(_t('警告')); ?>
                    };
                    
                    // 构建消息列表
                    var messageHTML = '';
                    if (Array.isArray(messages)) {
                        if (messages.length === 1) {
                            messageHTML = '<div class="typecho-notification-messages">' + html.sanitize(messages[0]) + '</div>';
                        } else {
                            messageHTML = '<ul class="typecho-notification-messages">';
                            messages.forEach(function(msg) {
                                messageHTML += '<li>' + html.sanitize(msg) + '</li>';
                            });
                            messageHTML += '</ul>';
                        }
                    } else {
                        messageHTML = '<div class="typecho-notification-messages">' + html.sanitize(messages) + '</div>';
                    }
                    
                    // 创建通知元素
                    var notification = $('<div class="typecho-notification ' + type + '">' +
                        '<div class="typecho-notification-icon">' + icons[type] + '</div>' +
                        '<div class="typecho-notification-content">' +
                            '<div class="typecho-notification-title">' + html.esc(titles[type]) + '</div>' +
                            messageHTML +
                        '</div>' +
                        '<button class="typecho-notification-close" aria-label="关闭">' +
                            '<i class="fas fa-times"></i>' +
                        '</button>' +
                    '</div>');
                    
                    // 添加到容器
                    $('#typecho-notification-container').append(notification);
                    
                    // 显示动画
                    setTimeout(function() {
                        notification.addClass('show');
                    }, 10);
                    
                    // 关闭按钮事件
                    notification.find('.typecho-notification-close').on('click', function() {
                        closeNotification(notification);
                    });
                    
                    // 5秒后自动关闭
                    setTimeout(function() {
                        closeNotification(notification);
                    }, 5000);
                }
                
                // 关闭通知函数
                function closeNotification(notification) {
                    notification.addClass('hide');
                    setTimeout(function() {
                        notification.remove();
                    }, 300);
                }
                
                // 检查并显示Cookie中的通知（精确白名单，避免 indexOf 子串误判）
                if (!!cookies.notice && allowedTypes.indexOf(cookies.noticeType) >= 0) {
                    try {
                        var messages = $.parseJSON(cookies.notice);
                        showNotification(messages, cookies.noticeType);
                    } catch(e) {
                        console.error('通知消息解析失败:', e);
                    }
                    
                    // 清除Cookie
                    $.cookie(prefix + '__typecho_notice', null, {path : path, domain: domain, secure: secure});
                    $.cookie(prefix + '__typecho_notice_type', null, {path : path, domain: domain, secure: secure});
                }

                // 高亮元素：cookie 值不拼进选择器，避免特殊字符导致语法异常
                if (cookies.highlight) {
                    var highlightNode = document.getElementById(String(cookies.highlight));
                    var $highlightEl = $(highlightNode || []);
                    if ($highlightEl.length > 0) {
                        // 使用CSS动画进行高亮
                        $highlightEl.css({
                            'animation': 'highlight-flash 1s ease-in-out',
                            'animation-iteration-count': '2'
                        });
                        
                        // 添加临时样式
                        if (!$('#highlight-animation-style').length) {
                            $('<style id="highlight-animation-style">' +
                                '@keyframes highlight-flash {' +
                                    '0%, 100% { background-color: transparent; }' +
                                    '50% { background-color: rgba(var(--booadmin-accent-rgb), 0.2); }' +
                                '}' +
                            '</style>').appendTo('head');
                        }
                    }
                    $.cookie(prefix + '__typecho_notice_highlight', null, {path : path, domain: domain, secure: secure});
                }
                
                // 注册到内核服务门面（BooAdmin.notify 由此解析）。
                // 同时保留 window.TypechoNotification 别名，兼容历史调用点与第三方插件。
                var notificationService = {
                    show: showNotification,
                    success: function(messages) { showNotification(messages, 'success'); },
                    error: function(messages) { showNotification(messages, 'error'); },
                    notice: function(messages) { showNotification(messages, 'notice'); },
                    info: function(messages) { showNotification(messages, 'info'); },
                    warning: function(messages) { showNotification(messages, 'warning'); }
                };
                BooAdmin.services.register('notify', notificationService);
                window.TypechoNotification = notificationService;

                return notificationService;
            });

            // ========================================
            // 分页样式优化 + 外链处理
            // 登录/注册页是独立全屏布局（body.body-100），不参与这些改写
            // ========================================
            define('pagination', function () {
                if ($('body').hasClass('body-100')) {
                    return;
                }
                // 查找所有可能的类型，包括直接的 .typecho-pager，或者是包含分页链接的 div/nav
                var $pagers = $('.typecho-pager');
                
                // 如果找不到标准的，尝试寻找包含 li.prev/next 的容器
                if ($pagers.length === 0) {
                     // 尝试找到包含分页链接的容器
                    $pagers = $('li.prev, li.next, li.current').parent();
                    // 模板没给容器挂 .typecho-pager 时补上，皮肤按它给分页形态
                    $pagers.addClass('typecho-pager');
                }

                if ($pagers.length > 0) {
                    $pagers.each(function() {
                        var $pager = $(this);
                        
                        // 1. 容器样式优化
                        // 移除默认的 list-style，增加 flex 布局
                        $pager.addClass('flex flex-wrap justify-center items-center gap-2 mt-8 mb-6 pl-0 list-none');
                        // 强制移除原有样式干扰
                        $pager.css('list-style', 'none');

                        // 2. 列表项 li 样式优化
                        var $items = $pager.find('li');
                        $items.each(function() {
                            var $li = $(this);
                            
                            // 移除 li 的默认圆点
                            $li.addClass('list-none m-0 p-0 inline-flex');
                            $li.css('list-style', 'none'); 

                            // 3. 链接/文字内容样式优化
                            var $child = $li.children('a, span');
                            
                            // 基础形状和排版
                            // min-w-[2rem] h-8: 确保它是至少 32x32 的方块
                            // px-3: 给文字留出水平空间
                            $child.addClass('flex items-center justify-center min-w-[2rem] h-8 px-3 text-sm font-medium transition-all duration-200 no-underline leading-none');
                            
                            // 针对不同状态的样式：形态（圆角块、当前页只换色）统一交给皮肤
                            // css/moflow-admin.css 的 .typecho-pager 规则，这里不再上实底色
                            if ($li.hasClass('current')) {
                                // 当前页
                                $child.addClass('cursor-default');
                            } else {
                                // 普通页/前后页
                                $child.addClass('border border-transparent');
                            }
                        });
                    });
                }
                
                /**
                 * 用字符串前缀判断代替原先由 PHP 拼出的正则。
                 * 旧写法 substr(preg_quote(...), 0, -1) 会截掉末字符，
                 * 当 URL 以 / 结尾时留下孤立的反斜杠，导致 action 链接误判为外链。
                 */
                var adminBase = BooAdmin.config.get('adminBase', '');
                var actionBase = BooAdmin.config.get('actionBase', '');

                $('a').each(function () {
                    var t = $(this), href = t.attr('href');

                    if (!href || href.charAt(0) === '#'
                        || href.indexOf('javascript:') === 0
                        || href.indexOf('mailto:') === 0
                        || href.indexOf(adminBase) === 0
                        || href.indexOf(actionBase) === 0
                        || href.indexOf('/action/') !== -1) {
                        return;
                    }

                    t.attr('target', '_blank')
                        .attr('rel', 'noopener noreferrer');
                });
            });

            // ========================================
            // 头像加载失败降级（替代 getAvatar() 历史上的内联 onerror）
            // ========================================
            define('avatar', function () {
                function handleFail(img) {
                    var $img = $(img);
                    var key = $img.attr('data-avatar-fail-key');
                    var age = parseInt($img.attr('data-avatar-fail-age'), 10) || 0;

                    if ($img.data('avatar-failed')) {
                        return;
                    }
                    $img.data('avatar-failed', true);

                    $img.addClass('booadmin-avatar-image-hidden');
                    $img.next('.booadmin-avatar-fallback').addClass('is-visible');

                    // 记录失败，避免反复请求；键名是 md5 派生值，此处再兜一层白名单
                    if (key && /^[A-Za-z0-9_]+$/.test(key) && age > 0) {
                        document.cookie = key + '=1; path=/; max-age=' + age + '; SameSite=Lax';
                    }
                }

                /**
                 * img 的 error 事件不冒泡，jQuery 的委托 (.on('error', selector, fn))
                 * 无法捕获，必须用原生捕获阶段监听；同时也覆盖后续 AJAX 动态插入的头像。
                 */
                function onErrorCapture(e) {
                    var target = e.target;
                    if (target && target.tagName === 'IMG'
                        && $(target).hasClass('booadmin-avatar-image')) {
                        handleFail(target);
                    }
                }
                document.addEventListener('error', onErrorCapture, true);

                // 图片可能在模块启动前就已失败，先补检查一次
                $('.booadmin-avatar-image').each(function () {
                    if (this.complete && this.naturalWidth === 0) {
                        handleFail(this);
                    }
                });

                // 生命周期：模块被卸载时移除监听器
                return {
                    destroy: function () {
                        document.removeEventListener('error', onErrorCapture, true);
                    }
                };
            });

            // ========================================
            // 表格滚动指示
            // ========================================
            define('table-scroll', function () {
            function updateTableScrollIndicator() {
                $('.table-wrapper[data-table-scroll]').each(function() {
                    var $wrapper = $(this);
                    var scrollLeft = $wrapper.scrollLeft();
                    var scrollWidth = $wrapper[0].scrollWidth;
                    var clientWidth = $wrapper[0].clientWidth;
                    
                    // 已滚动到最左边
                    if (scrollLeft <= 1) {
                        $wrapper.removeClass('scrolled-start');
                    } else {
                        $wrapper.addClass('scrolled-start');
                    }
                    
                    // 已滚动到最右边
                    if (scrollLeft + clientWidth >= scrollWidth - 1) {
                        $wrapper.removeClass('scrolled-end');
                        $wrapper.addClass('scrolled-end');
                    } else {
                        $wrapper.removeClass('scrolled-end');
                    }
                });
            }
            
            // 初始化并绑定事件
            $('.table-wrapper[data-table-scroll]').on('scroll', updateTableScrollIndicator);
            $(window).on('resize', updateTableScrollIndicator);
            updateTableScrollIndicator(); // 初始检查
            });

            // ========================================
            // 下拉菜单增强（独立插件，不覆写 Typecho 核心 API）
            // ========================================
            define('dropdown', function() {
                /**
                 * 历史上这里直接覆写 $.fn.dropdownMenu（Typecho 核心 typecho.js 提供）。
                 * 替换式架构下，核心升级后主题副本与核心行为可能错配，且第三方插件
                 * 调用 dropdownMenu 时会意外拿到被改写的行为。
                 * 现改为独立命名空间 $.fn.booadminDropdown，核心 API 保持原样，
                 * 仅 BooAdmin 自己的页面显式使用增强版。
                 */
                var $doc = $(document);
                var activeDropdown = null;

                function resolveDropdownParts($el, options) {
                    var $container = $el.closest('.relative, .group');
                    var $menu;
                    var $btn;

                    if ($container.length === 0) {
                        return null;
                    }

                    $menu = options && options.menuEl
                        ? $container.find(options.menuEl)
                        : $container.find('.dropdown-menu');

                    if ($menu.length === 0) {
                        return null;
                    }

                    if (options && options.btnEl) {
                        $btn = $el.is(options.btnEl) ? $el : $container.find(options.btnEl).first();
                    } else {
                        $btn = $el;
                    }

                    if ($btn.length === 0) {
                        return null;
                    }

                    return { container : $container, btn : $btn, menu : $menu };
                }

                // 独立插件：遇到非 BooAdmin 结构时静默跳过，不再回退到核心实现
                $.fn.booadminDropdown = function(options) {
                    return this.each(function() {
                        var parts = resolveDropdownParts($(this), options);
                        if (!parts) {
                            return;
                        }
                        var $container = parts.container;
                        var $btn = parts.btn;
                        var $menu = parts.menu;

                        function setDropdownState(isOpen) {
                            $menu.toggleClass('is-open', isOpen)
                                .toggleClass('hidden', !isOpen)
                                .attr('aria-hidden', isOpen ? 'false' : 'true');
                            $btn.toggleClass('active', isOpen)
                                .attr('aria-expanded', isOpen ? 'true' : 'false');
                        }

                        function closeOtherDropdowns() {
                            $('.btn-dropdown-toggle').not($btn).each(function() {
                                var $otherBtn = $(this);
                                var $otherContainer = $otherBtn.closest('.relative, .group');
                                var $otherMenu = $otherContainer.find('.dropdown-menu');
                                $otherMenu.removeClass('is-open').addClass('hidden').attr('aria-hidden', 'true');
                                $otherBtn.removeClass('active').attr('aria-expanded', 'false');
                            });
                        }
                        
                        $btn.off('click.dropdown').on('click.dropdown', function(e) {
                            e.preventDefault();
                            e.stopPropagation();
                            
                            var isVisible = $menu.hasClass('is-open');
                            
                            // 先关闭其它下拉菜单
                            closeOtherDropdowns();
                            
                            if (isVisible) {
                                setDropdownState(false);
                                activeDropdown = null;
                            } else {
                                setDropdownState(true);
                                activeDropdown = $container;
                            }
                            
                            return false;
                        });
                    });
                };

                // 点击外部时关闭下拉菜单
                $doc.on('click.dropdown', function(e) {
                    if (activeDropdown && !$(e.target).closest(activeDropdown).length) {
                        $('.dropdown-menu').removeClass('is-open').addClass('hidden').attr('aria-hidden', 'true');
                        $('.btn-dropdown-toggle').removeClass('active').attr('aria-expanded', 'false');
                        activeDropdown = null;
                    }
                });

                // 点击菜单项时关闭下拉菜单
                $doc.on('click.dropdown', '.dropdown-menu a', function() {
                    $('.dropdown-menu').removeClass('is-open').addClass('hidden').attr('aria-hidden', 'true');
                    $('.btn-dropdown-toggle').removeClass('active').attr('aria-expanded', 'false');
                    activeDropdown = null;
                });

                // 初始化菜单可见性的语义状态（已在 ready 内，无需再嵌套 ready）
                $('.btn-dropdown-toggle').each(function() {
                    var $btn = $(this);
                    var $container = $btn.closest('.relative, .group');
                    var $menu = $container.find('.dropdown-menu');

                    $menu.removeClass('is-open').addClass('hidden').attr('aria-hidden', 'true');
                    $btn.attr('aria-expanded', 'false');
                });
            });

            // ========================================
            // 列表密度（舒适 / 紧凑）
            // 与「表格/卡片」视图模式互不影响：密度只管行高留白，视图管结构。
            // 记忆存在 localStorage 的 moflow_list_density，header.php 里的早期脚本
            // 会在首帧前把 data-density 写到 <html> 上，避免刷新时行高跳一下。
            // ========================================
            define('list-density', function() {
                var KEY = 'moflow_list_density';
                var root = document.documentElement;

                function read() {
                    try {
                        return localStorage.getItem(KEY);
                    } catch (e) {
                        return null;
                    }
                }

                function write(value) {
                    try {
                        localStorage.setItem(KEY, value);
                    } catch (e) {
                        // 忽略 localStorage 错误
                    }
                }

                function normalize(value) {
                    return value === 'compact' ? 'compact' : 'comfortable';
                }

                function apply(mode) {
                    var isCompact = mode === 'compact';

                    root.setAttribute('data-density', mode);
                    $('.density-toggle .btn-density-comfortable')
                        .toggleClass('active', !isCompact)
                        .attr('aria-pressed', isCompact ? 'false' : 'true');
                    $('.density-toggle .btn-density-compact')
                        .toggleClass('active', isCompact)
                        .attr('aria-pressed', isCompact ? 'true' : 'false');
                }

                $('.density-toggle').on('click', 'button', function(e) {
                    e.preventDefault();
                    var mode = $(this).hasClass('btn-density-compact') ? 'compact' : 'comfortable';

                    write(mode);
                    apply(mode);

                    return false;
                });

                apply(normalize(read()));
            });

            // ========================================
            // 视图模式切换（表格/卡片）
            // ========================================
            define('view-mode', function() {
                if ($('.view-toggle').length === 0) {
                    return;
                }
                // 视图记忆按设备分开存：手机和桌面各有各的选择，互不覆盖
                var VIEW_MODE_KEY = 'typecho_list_view_mode';
                var VIEW_MODE_USER_SET_KEY = 'typecho_list_view_user_set'; // 旧版的标记，迁移后删除

                function isMobileViewport() {
                    return window.matchMedia('(max-width: 767px)').matches;
                }

                function read(key) {
                    try {
                        return localStorage.getItem(key);
                    } catch(e) {
                        return null;
                    }
                }

                function write(key, value) {
                    try {
                        localStorage.setItem(key, value);
                    } catch(e) {
                        // 忽略 localStorage 错误
                    }
                }

                function deviceKey() {
                    return VIEW_MODE_KEY + (isMobileViewport() ? '_mobile' : '_desktop');
                }

                // 旧版只有一份记忆、不分设备。第一次运行时把它认作桌面端的选择
                //（多是在桌面上点的），然后清掉旧键
                function migrateLegacyPreference() {
                    if (read(VIEW_MODE_USER_SET_KEY) !== 'true') return;
                    var legacyMode = read(VIEW_MODE_KEY);
                    if ((legacyMode === 'card' || legacyMode === 'table') && !isMobileViewport()
                        && read(VIEW_MODE_KEY + '_desktop') === null) {
                        write(VIEW_MODE_KEY + '_desktop', legacyMode);
                    }
                    try {
                        localStorage.removeItem(VIEW_MODE_USER_SET_KEY);
                        localStorage.removeItem(VIEW_MODE_KEY);
                    } catch(e) {
                        // 忽略 localStorage 错误
                    }
                }

                function getSavedViewMode() {
                    var mode = read(deviceKey());
                    return (mode === 'card' || mode === 'table') ? mode : null;
                }

                function getDefaultViewMode() {
                    return isMobileViewport() ? 'card' : 'table';
                }

                function applyViewMode(mode) {
                    var $container = $('.operate-form').closest('.bg-white');
                    var $tableBtn = $('.view-toggle .btn-table-view');
                    var $cardBtn = $('.view-toggle .btn-card-view');

                    if (mode === 'card') {
                        $container.addClass('view-mode-card').removeClass('view-mode-table').attr('data-view-mode', 'card');
                        $tableBtn.removeClass('active').attr('aria-pressed', 'false');
                        $cardBtn.addClass('active').attr('aria-pressed', 'true');
                    } else {
                        $container.removeClass('view-mode-card').addClass('view-mode-table').attr('data-view-mode', 'table');
                        $tableBtn.addClass('active').attr('aria-pressed', 'true');
                        $cardBtn.removeClass('active').attr('aria-pressed', 'false');
                    }
                }

                function initializeViewMode() {
                    applyViewMode(getSavedViewMode() || getDefaultViewMode());
                }

                $('.view-toggle button').on('click', function(e) {
                    e.preventDefault();
                    var $btn = $(this);
                    var newMode = $btn.hasClass('btn-table-view') ? 'table' : 'card';

                    write(deviceKey(), newMode);
                    applyViewMode(newMode);

                    return false;
                });

                migrateLegacyPreference();
                initializeViewMode();

                // 跨越 768 断点时，换用另一类设备的记忆（没有记忆就用它的默认值）：
                // 手机默认卡片，桌面默认表格，各自的选择在刷新后也还在
                var wasMobile = isMobileViewport();
                var resizeTimer = null;
                $(window).on('resize.viewMode', function() {
                    if (resizeTimer) {
                        clearTimeout(resizeTimer);
                    }

                    resizeTimer = setTimeout(function() {
                        var isMobile = isMobileViewport();
                        if (isMobile === wasMobile) return;
                        wasMobile = isMobile;
                        initializeViewMode();
                    }, 150);
                });

                $(document).on('change', '.content-card .card-checkbox', function() {
                    var $checkbox = $(this);
                    var cid = $checkbox.val();
                    var isChecked = $checkbox.prop('checked');

                    $('.typecho-list-table input[type="checkbox"][value="' + cid + '"]').prop('checked', isChecked);
                    updateSelectAllState();
                });

                $(document).on('change', '.typecho-list-table input[type="checkbox"]:not(.typecho-table-select-all)', function() {
                    var $checkbox = $(this);
                    var cid = $checkbox.val();
                    var isChecked = $checkbox.prop('checked');

                    $('.content-card .card-checkbox[value="' + cid + '"]').prop('checked', isChecked);
                    updateSelectAllState();
                });

                function updateSelectAllState() {
                    var $allCheckboxes = $('.typecho-list-table input[type="checkbox"]:not(.typecho-table-select-all)');
                    var $checkedCheckboxes = $allCheckboxes.filter(':checked');
                    var $selectAll = $('.typecho-table-select-all');

                    if ($checkedCheckboxes.length === 0) {
                        $selectAll.prop('checked', false).prop('indeterminate', false);
                    } else if ($checkedCheckboxes.length === $allCheckboxes.length) {
                        $selectAll.prop('checked', true).prop('indeterminate', false);
                    } else {
                        $selectAll.prop('checked', false).prop('indeterminate', true);
                    }
                }

                $(document).on('change', '.typecho-table-select-all', function() {
                    var isChecked = $(this).prop('checked');
                    var isIndeterminate = $(this).prop('indeterminate');

                    if (isIndeterminate) {
                        return;
                    }

                    $('.content-card .card-checkbox').prop('checked', isChecked);
                });
            });
    })();
</script>
<script>
    /**
     * 服务端 → 前端的唯一注入入口。
     *
     * 所有值经 booadminJson() 编码（JSON_HEX_*），翻译文案用 _t() 取值，
     * 不再有裸 echo / _e() 拼进 JS 字符串的情况。
     * BooAdmin.notify 的 getter 已由内核 booadmin.js 定义并指向 services，
     * 这里不再重复 defineProperty（重复定义会覆盖内核的服务门面解析逻辑）。
     */
    (function () {
        if (!window.BooAdmin) {
            return;
        }
        BooAdmin.i18n.set(<?php echo booadminJson([
            'confirmTitle' => _t('操作确认'),
            'alertTitle'   => _t('提示'),
            'confirm'      => _t('确认'),
            'cancel'       => _t('取消'),
            'ok'           => _t('我知道了'),
            'loading'      => _t('正在加载'),
        ]); ?>);
        BooAdmin.config.set(<?php echo booadminJson([
            'version'     => MOFLOW_ADMIN_VERSION,
            'cookiePrefix'=> \Typecho\Cookie::getPrefix(),
            'cookiePath'  => \Typecho\Cookie::getPath(),
            'cookieDomain'=> \Typecho\Cookie::getDomain(),
            'cookieSecure'=> \Typecho\Cookie::getSecure(),
            'adminBase'   => $options->adminUrl,
            'actionBase'  => \Typecho\Common::url('action', $options->index),
        ]); ?>);
        BooAdmin.setVersion(<?php echo booadminJson(MOFLOW_ADMIN_VERSION); ?>);
    })();
</script>
